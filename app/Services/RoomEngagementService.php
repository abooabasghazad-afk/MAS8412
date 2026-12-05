<?php

namespace App\Services;

use App\Exceptions\ForbiddenError;
use App\Exceptions\NotFoundError;
use App\Exceptions\ValidationAppError;
use App\Models\HandRaiseRequest;
use App\Models\Room;
use App\Models\RoomNote;
use App\Models\Speaker;
use App\Models\SpeakerTimerState;
use App\Models\User;
use App\Support\Mas;
use Illuminate\Support\Facades\DB;

/**
 * قابلیت‌های تعاملی حالت‌های کلاس، هم‌اندیشی، ارائه و انتخابات:
 * بالا بردن دست (سخنران و تماشاگر)، صف نوبت و تأیید مدیر، و یادداشت‌های جمعی.
 */
class RoomEngagementService
{
    public function __construct(
        private readonly SecurityService $security,
        private readonly TimerService $timerService,
        private readonly RealtimeService $realtime,
    ) {
    }

    private function assertHandRaisingEnabled(Room $room, bool $publicGuest = false): void
    {
        if (! RoomModeService::setting($room, 'hand_raising_enabled', false)) {
            throw new ForbiddenError('بالا بردن دست در این اتاق فعال نیست.');
        }
        if ($publicGuest && ! RoomModeService::setting($room, 'public_hand_raising_enabled', false)) {
            throw new ForbiddenError('ارسال درخواست صحبت برای تماشاگران در این اتاق فعال نیست.');
        }
    }

    public function setSpeakerHand(Room $room, Speaker $speakerParam, bool $raised, string $note = ''): array
    {
        $this->assertHandRaisingEnabled($room);
        $locale = Mas::normalizeLocale((string) ($room->locale ?: 'fa'));

        $request = DB::transaction(function () use ($room, $speakerParam, $raised, $note, $locale) {
            $speaker = Speaker::query()->where('id', $speakerParam->id)->where('room_id', $room->id)->lockForUpdate()->firstOrFail();
            $now = Mas::nowMs();
            $speaker->hand_raised_at_ms = $raised ? $now : 0;
            $speaker->hand_note = $raised ? mb_substr(Mas::normalizeText($note, $locale), 0, 500) : '';
            $speaker->updated_at_ms = $now;
            $speaker->save();

            $existing = HandRaiseRequest::query()
                ->where('room_id', $room->id)
                ->where('speaker_id', $speaker->id)
                ->where('status', 'pending')
                ->first();

            if (! $raised) {
                if ($existing) {
                    $existing->status = 'cancelled';
                    $existing->resolved_at_ms = $now;
                    $existing->save();
                }

                return null;
            }
            if ($existing) {
                $existing->note = $speaker->hand_note;
                $existing->created_at_ms = $now;
                $existing->save();

                return $existing;
            }

            return HandRaiseRequest::create([
                'room_id' => $room->id,
                'speaker_id' => $speaker->id,
                'requester_name' => $speaker->name !== '' ? $speaker->name : 'Speaker #'.$speaker->order_index + 1,
                'note' => $speaker->hand_note,
                'status' => 'pending',
                'created_at_ms' => $now,
                'resolved_at_ms' => 0,
            ]);
        });

        $this->notify($room->id, 'hand_raise.changed');

        return [
            'raised' => $raised,
            'request' => $request ? $this->presentHand($request) : null,
        ];
    }

    /** درخواست تماشاگر مهمان (با کلید مرورگر برای امکان لغو درخواست خودش). */
    public function raiseGuestHand(Room $room, string $name, string $note = '', string $clientKey = ''): array
    {
        $this->assertHandRaisingEnabled($room, publicGuest: true);
        $locale = Mas::normalizeLocale((string) ($room->locale ?: 'fa'));
        $cleanName = mb_substr(Mas::normalizeText($name, $locale), 0, 120);
        if ($cleanName === '') {
            throw new ValidationAppError('برای بالا بردن دست، نام خود را وارد کنید.');
        }
        $cleanNote = mb_substr(Mas::normalizeText($note, $locale), 0, 500);
        $keyHash = $clientKey !== '' && strlen($clientKey) <= 128
            ? $this->security->hashToken('hand-client:'.$clientKey)
            : null;
        $now = Mas::nowMs();

        $request = DB::transaction(function () use ($room, $cleanName, $cleanNote, $keyHash, $now) {
            if ($keyHash) {
                $existing = HandRaiseRequest::query()
                    ->where('room_id', $room->id)
                    ->where('client_key_hash', $keyHash)
                    ->where('status', 'pending')
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    $existing->requester_name = $cleanName;
                    $existing->note = $cleanNote;
                    $existing->created_at_ms = $now;
                    $existing->save();

                    return $existing;
                }
            }

            return HandRaiseRequest::create([
                'room_id' => $room->id,
                'speaker_id' => null,
                'requester_name' => $cleanName,
                'note' => $cleanNote,
                'client_key_hash' => $keyHash,
                'status' => 'pending',
                'created_at_ms' => $now,
                'resolved_at_ms' => 0,
            ]);
        });

        $this->notify($room->id, 'hand_raise.changed');

        return $this->presentHand($request);
    }

    public function cancelGuestHand(Room $room, int $requestId, string $clientKey): void
    {
        if ($clientKey === '') {
            throw new ForbiddenError('امکان لغو این درخواست بدون کلید مرورگر وجود ندارد.');
        }
        $keyHash = $this->security->hashToken('hand-client:'.$clientKey);
        DB::transaction(function () use ($room, $requestId, $keyHash) {
            $request = HandRaiseRequest::query()
                ->where('id', $requestId)->where('room_id', $room->id)
                ->where('status', 'pending')
                ->lockForUpdate()->first();
            if (! $request || ! $request->client_key_hash || ! hash_equals($request->client_key_hash, $keyHash)) {
                throw new NotFoundError('درخواست در حال انتظار یافت نشد.');
            }
            $request->status = 'cancelled';
            $request->resolved_at_ms = Mas::nowMs();
            $request->save();
        });
        $this->notify($room->id, 'hand_raise.changed');
    }

    /**
     * تأیید نوبت (رفتن به سخنران یا ساخت اسلات برای مهمان) یا رد درخواست.
     */
    public function resolveHand(Room $room, int $requestId, string $decision, ?int $targetSpeakerId = null): array
    {
        if (! in_array($decision, ['approve', 'dismiss'], true)) {
            throw new ValidationAppError('اقدام روی درخواست نوبت نامعتبر است.');
        }

        $speakerId = DB::transaction(function () use ($room, $requestId, $decision, $targetSpeakerId) {
            $request = HandRaiseRequest::query()
                ->where('id', $requestId)->where('room_id', $room->id)
                ->lockForUpdate()->first();
            if (! $request || $request->status !== 'pending') {
                throw new NotFoundError('درخواست در حال انتظار یافت نشد.');
            }
            $now = Mas::nowMs();

            if ($decision === 'dismiss') {
                $request->status = 'dismissed';
                $request->resolved_at_ms = $now;
                $request->save();
                if ($request->speaker_id) {
                    Speaker::query()->where('id', $request->speaker_id)->update([
                        'hand_raised_at_ms' => 0, 'updated_at_ms' => $now,
                    ]);
                }

                return null;
            }

            $speaker = null;
            if ($targetSpeakerId) {
                $speaker = Speaker::query()->where('id', $targetSpeakerId)->where('room_id', $room->id)->first();
            } elseif ($request->speaker_id) {
                $speaker = Speaker::query()->where('id', $request->speaker_id)->where('room_id', $room->id)->first();
            } else {
                $speaker = Speaker::query()
                    ->where('room_id', $room->id)
                    ->where('name', '')
                    ->orderBy('order_index')
                    ->first();
                if (! $speaker) {
                    $count = Speaker::query()->where('room_id', $room->id)->count();
                    $lockedRoom = Room::query()->where('id', $room->id)->lockForUpdate()->firstOrFail();
                    if ($count < $lockedRoom->capacity) {
                        $speaker = Speaker::create([
                            'room_id' => $room->id,
                            'order_index' => $count,
                            'name' => '',
                            'gender' => '',
                            'description' => '',
                            'speaking_seconds' => $room->global_seconds,
                            'is_finished' => false,
                            'finished_at_ms' => 0,
                            'created_at_ms' => $now,
                            'updated_at_ms' => $now,
                        ]);
                        SpeakerTimerState::create([
                            'room_id' => $room->id,
                            'speaker_id' => $speaker->id,
                            'elapsed_ms' => 0,
                            'overtime_ms' => 0,
                            'started_at_ms' => 0,
                            'updated_at_ms' => $now,
                            'version' => 1,
                        ]);
                    }
                }
                if ($speaker) {
                    $speaker->name = $request->requester_name;
                    if ($request->note !== '') {
                        $speaker->description = $request->note;
                    }
                    $speaker->is_finished = false;
                    $speaker->updated_at_ms = $now;
                    $speaker->save();
                }
            }

            if (! $speaker) {
                throw new ValidationAppError('اسلات خالی برای دادن نوبت به این شرکت‌کننده وجود ندارد؛ ظرفیت اتاق را افزایش دهید.');
            }

            $request->speaker_id = $speaker->id;
            $request->status = 'approved';
            $request->resolved_at_ms = $now;
            $request->save();
            Speaker::query()->where('id', $speaker->id)->update(['hand_raised_at_ms' => 0]);

            return (int) $speaker->id;
        });

        if ($speakerId !== null) {
            $this->timerService->handleAction($room, 'goto', $speakerId);
        }
        $this->notify($room->id, 'hand_raise.changed');

        return ['speaker_id' => $speakerId, 'decision' => $decision];
    }

    /** @return list<array<string, mixed>> */
    public function pendingHands(Room $room): array
    {
        if (! RoomModeService::setting($room, 'hand_raising_enabled', false)) {
            return [];
        }

        return HandRaiseRequest::query()
            ->where('room_id', $room->id)
            ->where('status', 'pending')
            ->orderBy('created_at_ms')
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->map(fn (HandRaiseRequest $r) => $this->presentHand($r))
            ->all();
    }

    public function presentHand(HandRaiseRequest $r): array
    {
        return [
            'id' => $r->id,
            'speaker_id' => $r->speaker_id,
            'requester_name' => $r->requester_name,
            'note' => $r->note,
            'status' => $r->status,
            'created_at_ms' => $r->created_at_ms,
        ];
    }

    // ── یادداشت‌های جلسه / هم‌اندیشی ──────────────────────────────
    private function assertNotesEnabled(Room $room): void
    {
        if (! RoomModeService::setting($room, 'notes_enabled', false)) {
            throw new ForbiddenError('یادداشت‌های جلسه در این اتاق فعال نیست.');
        }
    }

    public function listNotes(Room $room, bool $public = false): array
    {
        if (! RoomModeService::setting($room, 'notes_enabled', false)) {
            return [];
        }
        if ($public && ! RoomModeService::setting($room, 'notes_public', false)) {
            return [];
        }

        return $room->notes()->limit(300)->get()->map(fn (RoomNote $n) => $this->presentNote($n))->all();
    }

    public function createNote(
        Room $room,
        string $body,
        ?User $author = null,
        ?Speaker $speaker = null,
        ?int $speakerId = null,
        bool $isPinned = false,
    ): array {
        $this->assertNotesEnabled($room);
        $locale = Mas::normalizeLocale((string) ($room->locale ?: 'fa'));
        $clean = Mas::normalizeText($body, $locale);
        if ($clean === '') {
            throw new ValidationAppError('متن یادداشت نمی‌تواند خالی باشد.');
        }
        if (mb_strlen($clean) > 4000) {
            throw new ValidationAppError('یادداشت نمی‌تواند بیش از ۴۰۰۰ نویسه باشد.');
        }

        $linkedSpeakerId = $speaker?->id ?? $speakerId;
        if ($linkedSpeakerId !== null && ! Speaker::query()->where('id', $linkedSpeakerId)->where('room_id', $room->id)->exists()) {
            throw new NotFoundError('سخنران انتخاب‌شده برای یادداشت متعلق به این اتاق نیست.');
        }
        $authorName = $speaker?->name
            ?: ($author?->account_name !== '' && $author?->account_name !== null ? $author->account_name : ($author?->username ?? ''));
        $now = Mas::nowMs();

        $note = RoomNote::create([
            'room_id' => $room->id,
            'speaker_id' => $linkedSpeakerId,
            'author_user_id' => $author?->id,
            'author_name' => $authorName,
            'body' => $clean,
            'is_pinned' => $author ? $isPinned : false,
            'created_at_ms' => $now,
            'updated_at_ms' => $now,
        ]);

        $this->notify($room->id, 'notes.changed');

        return $this->presentNote($note);
    }

    public function updateNote(Room $room, int $noteId, ?string $body = null, ?bool $isPinned = null): array
    {
        $this->assertNotesEnabled($room);
        $note = RoomNote::query()->where('id', $noteId)->where('room_id', $room->id)->first()
            ?? throw new NotFoundError('یادداشت یافت نشد.');
        if ($body !== null) {
            $clean = Mas::normalizeText($body, Mas::normalizeLocale((string) ($room->locale ?: 'fa')));
            if ($clean === '' || mb_strlen($clean) > 4000) {
                throw new ValidationAppError('متن یادداشت باید بین ۱ تا ۴۰۰۰ نویسه باشد.');
            }
            $note->body = $clean;
        }
        if ($isPinned !== null) {
            $note->is_pinned = $isPinned;
        }
        $note->updated_at_ms = Mas::nowMs();
        $note->save();
        $this->notify($room->id, 'notes.changed');

        return $this->presentNote($note);
    }

    public function deleteNote(Room $room, int $noteId): void
    {
        $note = RoomNote::query()->where('id', $noteId)->where('room_id', $room->id)->first()
            ?? throw new NotFoundError('یادداشت یافت نشد.');
        $note->delete();
        $this->notify($room->id, 'notes.changed');
    }

    public function presentNote(RoomNote $n): array
    {
        return [
            'id' => $n->id,
            'speaker_id' => $n->speaker_id,
            'author_name' => $n->author_name,
            'body' => $n->body,
            'is_pinned' => (bool) $n->is_pinned,
            'created_at_ms' => $n->created_at_ms,
            'updated_at_ms' => $n->updated_at_ms,
        ];
    }

    private function notify(int $roomId, string $event): void
    {
        $this->realtime->publish("room:{$roomId}", $event, ['room_id' => $roomId]);
    }
}
