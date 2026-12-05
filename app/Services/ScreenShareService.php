<?php

namespace App\Services;

use App\Exceptions\ConflictError;
use App\Exceptions\ForbiddenError;
use App\Exceptions\NotFoundError;
use App\Models\Room;
use App\Models\Speaker;
use App\Models\User;
use App\Support\Mas;
use Illuminate\Support\Facades\DB;

/**
 * ماشین وضعیت اشتراک صفحه‌نمایش (فقط مدیر اتاق و سخنران دارای نشست معتبر).
 * ویدیو مستقیماً P2P با WebRTC بین دستگاه پخش‌کننده و تماشاگران جابه‌جا می‌شود؛
 * این سرویس فقط مجوز، مالکیت نشست پخش و بلیت سیگنالینگ را مدیریت می‌کند.
 */
class ScreenShareService
{
    public function __construct(
        private readonly RealtimeService $realtime,
        private readonly \App\Support\Settings $settings,
    ) {
    }

    /** @return array{room: Room, share_ticket: string, status: array<string, mixed>} */
    public function startForOwner(Room $roomParam, User $actor, bool $withAudio = false): array
    {
        [$room, $ticket] = DB::transaction(function () use ($roomParam, $actor, $withAudio) {
            $room = Room::query()->where('id', $roomParam->id)->lockForUpdate()->firstOrFail();
            if (! $room->screen_share_enabled) {
                throw new ForbiddenError('اشتراک صفحه‌نمایش در این اتاق غیرفعال است.');
            }
            $wasDifferentPublisher = $room->screen_share_active
                && ($room->screen_share_owner_type !== 'owner');
            $now = Mas::nowMs();
            if (! $room->screen_share_active || $wasDifferentPublisher) {
                $room->screen_share_started_at_ms = $now;
            }
            $room->screen_share_active = true;
            $room->screen_share_owner_type = 'owner';
            $room->screen_share_speaker_id = null;
            $room->screen_share_with_audio = $withAudio;
            $room->save();

            $ticket = $this->issueShareTicket($room);

            AuditLogger::log(
                'screen_share_started',
                actorUserId: $actor->id,
                actorUsername: $actor->username,
                targetType: 'room',
                targetId: (string) $room->id,
                detail: ['publisher' => 'owner', 'with_audio' => $withAudio],
            );

            return [$room, $ticket];
        });

        $this->realtime->publish("room:{$room->id}", 'screen_share.state', $this->status($room));

        return ['room' => $room, 'share_ticket' => $ticket, 'status' => $this->status($room)];
    }

    /** @return array{room: Room, share_ticket: string, status: array<string, mixed>} */
    public function startForSpeaker(Room $roomParam, Speaker $speaker, bool $withAudio = false): array
    {
        [$room, $ticket] = DB::transaction(function () use ($roomParam, $speaker, $withAudio) {
            $room = Room::query()->where('id', $roomParam->id)->lockForUpdate()->firstOrFail();
            if (! $room->screen_share_enabled || ! $room->speaker_mode_enabled || ! $room->speaker_screen_share_enabled) {
                throw new ForbiddenError('اشتراک صفحه‌نمایش برای سخنران در این اتاق فعال نیست.');
            }
            if ($room->screen_share_active && $room->screen_share_owner_type === 'owner') {
                throw new ConflictError(
                    'در حال حاضر مدیر اتاق در حال اشتراک صفحه است.',
                    code: 'SCREEN_SHARE_BUSY',
                );
            }
            $wasDifferentPublisher = $room->screen_share_active
                && ($room->screen_share_owner_type !== 'speaker' || $room->screen_share_speaker_id !== $speaker->id);
            if (! $room->screen_share_active || $wasDifferentPublisher) {
                $room->screen_share_started_at_ms = Mas::nowMs();
            }
            $room->screen_share_active = true;
            $room->screen_share_owner_type = 'speaker';
            $room->screen_share_speaker_id = $speaker->id;
            $room->screen_share_with_audio = $withAudio;
            $room->save();

            return [$room, $this->issueShareTicket($room)];
        });

        $this->realtime->publish("room:{$room->id}", 'screen_share.state', $this->status($room));

        return ['room' => $room, 'share_ticket' => $ticket, 'status' => $this->status($room)];
    }

    public function stop(Room $roomParam, ?User $actor = null, ?Speaker $speaker = null): array
    {
        $room = DB::transaction(function () use ($roomParam, $actor, $speaker) {
            $room = Room::query()->where('id', $roomParam->id)->lockForUpdate()->firstOrFail();
            if ($speaker !== null && $actor === null) {
                if ($room->screen_share_active
                    && ($room->screen_share_owner_type !== 'speaker' || $room->screen_share_speaker_id !== $speaker->id)) {
                    throw new ForbiddenError('این نشست اشتراک صفحه متعلق به دستگاه شما نیست.');
                }
            }
            $wasActive = $room->screen_share_active;
            $room->screen_share_active = false;
            $room->screen_share_owner_type = '';
            $room->screen_share_speaker_id = null;
            $room->screen_share_with_audio = false;
            $room->screen_share_started_at_ms = 0;
            $room->save();

            if ($wasActive && ($actor || $speaker)) {
                AuditLogger::log(
                    'screen_share_stopped',
                    actorUserId: $actor?->id,
                    actorUsername: $actor?->username ?? ('speaker#'.$speaker?->id),
                    targetType: 'room',
                    targetId: (string) $room->id,
                );
            }

            return $room;
        });

        $status = $this->status($room);
        $this->realtime->publish("room:{$room->id}", 'screen_share.state', $status);

        return $status;
    }

    /** @return array<string, mixed> */
    public function status(Room $room): array
    {
        $speakerName = '';
        if ($room->screen_share_active && $room->screen_share_speaker_id) {
            $speakerName = (string) (Speaker::query()->where('id', $room->screen_share_speaker_id)->value('name') ?? '');
        }

        return [
            'enabled' => (bool) $room->screen_share_enabled,
            'speaker_enabled' => (bool) ($room->speaker_mode_enabled && $room->speaker_screen_share_enabled),
            'active' => (bool) $room->screen_share_active,
            'owner_type' => $room->screen_share_active ? (string) $room->screen_share_owner_type : '',
            'speaker_id' => $room->screen_share_active ? $room->screen_share_speaker_id : null,
            'speaker_name' => $room->screen_share_active ? $speakerName : '',
            'with_audio' => (bool) ($room->screen_share_active && $room->screen_share_with_audio),
            'started_at_ms' => $room->screen_share_active ? (int) $room->screen_share_started_at_ms : 0,
        ];
    }

    private function issueShareTicket(Room $room): string
    {
        $claims = [
            'typ' => 'share',
            'room_id' => (int) $room->id,
            'public_token' => (string) $room->public_token,
            'publisher_role' => (string) $room->screen_share_owner_type,
            'speaker_id' => $room->screen_share_speaker_id,
            'session' => (int) $room->screen_share_started_at_ms,
        ];

        return $this->realtime->issueTicket(
            $claims,
            max(300, (int) $this->settings->get('realtime_share_ticket_ttl_seconds', 7200)),
        );
    }

    /** بررسی زندهٔ بلیت پخش از سمت سرور WebSocket (جلوگیری از پخش پس از توقف/تعویض نوبت). */
    public function verifyShareClaims(array $claims): bool
    {
        if (($claims['typ'] ?? '') !== 'share') {
            return false;
        }
        $room = Room::query()->find((int) ($claims['room_id'] ?? 0));
        if (! $room || ! $room->screen_share_enabled || ! $room->screen_share_active) {
            return false;
        }
        if ((int) $room->screen_share_started_at_ms !== (int) ($claims['session'] ?? 0)) {
            return false;
        }
        if ($room->screen_share_owner_type !== ($claims['publisher_role'] ?? '')) {
            return false;
        }
        if ($room->screen_share_owner_type === 'speaker') {
            return $room->speaker_mode_enabled
                && $room->speaker_screen_share_enabled
                && (int) $room->screen_share_speaker_id === (int) ($claims['speaker_id'] ?? 0);
        }

        return $room->screen_share_owner_type === 'owner';
    }

    public function roomFromClaims(array $claims): ?Room
    {
        if (! $this->verifyShareClaims($claims)) {
            return null;
        }

        return Room::query()->find((int) $claims['room_id']);
    }

    /**
     * آزادسازی وضعیت پخش فقط در صورتی که هنوز همان نشست (session timestamp) فعال باشد.
     * اگر کاربر بلافاصله پخش تازه‌ای شروع کرده باشد، قطع شدن سوکت قدیمی پخش جدید را نمی‌بندد.
     */
    public function stopIfSessionMatches(int $roomId, int $sessionMs): bool
    {
        $stopped = DB::transaction(function () use ($roomId, $sessionMs) {
            $room = Room::query()->where('id', $roomId)->lockForUpdate()->first();
            if (! $room || ! $room->screen_share_active) {
                return false;
            }
            if ((int) $room->screen_share_started_at_ms !== $sessionMs) {
                return false;
            }
            $room->screen_share_active = false;
            $room->screen_share_owner_type = '';
            $room->screen_share_speaker_id = null;
            $room->screen_share_with_audio = false;
            $room->screen_share_started_at_ms = 0;
            $room->save();

            return true;
        });

        if ($stopped) {
            $room = Room::query()->find($roomId);
            if ($room) {
                $this->realtime->publish("room:{$roomId}", 'screen_share.state', $this->status($room));
            }
        }

        return $stopped;
    }

    public function requireRoom(int $roomId): Room
    {
        return Room::query()->find($roomId) ?? throw new NotFoundError('اتاق یافت نشد.');
    }
}
