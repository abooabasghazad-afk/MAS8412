<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ForbiddenError;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\Speaker;
use App\Models\User;
use App\Services\RateLimiter;
use App\Services\RealtimeService;
use App\Services\RoomService;
use App\Services\ScreenShareService;
use App\Services\SecurityService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * صدور بلیت اتصال به سرور WebSocket اختصاصی و تأیید زندهٔ مجوز پخش صفحه
 * برای سرور سیگنالینگ (فقط با امضای HMAC داخلی).
 */
class RealtimeController extends Controller
{
    public function __construct(
        private readonly RealtimeService $realtime,
        private readonly RoomService $roomService,
        private readonly ScreenShareService $screenShare,
        private readonly SecurityService $security,
        private readonly Settings $settings,
    ) {
    }

    public function iceServers(): JsonResponse
    {
        return response()->json(['ok' => true, 'ice_servers' => $this->realtime->iceServers()]);
    }

    public function userTicket(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mas_user');
        $roomIds = Room::query()->where('owner_id', $user->id)->orderByDesc('id')->limit(200)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $ticket = $this->realtime->issueTicket([
            'typ' => 'user',
            'user_id' => (int) $user->id,
            'role' => $user->role,
            'is_admin' => $user->role === 'admin',
            'rooms' => $roomIds,
        ]);

        return response()->json([
            'ok' => true,
            'ticket' => $ticket,
            'ws_url' => $this->realtime->publicWsUrl(),
            'ice_servers' => $this->realtime->iceServers(),
            'expires_in' => (int) $this->settings->get('realtime_ticket_ttl_seconds', 120),
        ]);
    }

    public function publicTicket(Request $request, string $token): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);
        RateLimiter::checkAndIncrement(
            "realtime-ticket:room:{$room->id}:ip:".$this->security->extractClientIp($request),
            'realtime_ticket',
            (int) $this->settings->get('public_max_per_ip', 3000),
            (int) $this->settings->get('public_window_seconds', 60),
        );
        $ticket = $this->realtime->issueTicket([
            'typ' => 'viewer',
            'room_id' => (int) $room->id,
            'public_token' => $room->public_token,
        ]);

        return response()->json([
            'ok' => true,
            'ticket' => $ticket,
            'ws_url' => $this->realtime->publicWsUrl(),
            'ice_servers' => $this->realtime->iceServers(),
            'expires_in' => (int) $this->settings->get('realtime_ticket_ttl_seconds', 120),
        ]);
    }

    public function speakerTicket(Request $request, string $token): JsonResponse
    {
        $room = $request->attributes->get('mas_room');
        $speaker = $request->attributes->get('speaker_device');
        if (! $room instanceof Room || ! $speaker instanceof Speaker) {
            throw new ForbiddenError('نشست سخنران معتبر نیست.');
        }
        $ticket = $this->realtime->issueTicket([
            'typ' => 'speaker',
            'room_id' => (int) $room->id,
            'speaker_id' => (int) $speaker->id,
            'public_token' => $room->public_token,
            'can_share' => (bool) ($room->screen_share_enabled && $room->speaker_screen_share_enabled),
        ]);

        return response()->json([
            'ok' => true,
            'ticket' => $ticket,
            'ws_url' => $this->realtime->publicWsUrl(),
            'ice_servers' => $this->realtime->iceServers(),
            'expires_in' => (int) $this->settings->get('realtime_ticket_ttl_seconds', 120),
        ]);
    }

    /**
     * وب‌هوک داخلی سرور WebSocket برای بررسی اینکه بلیت پخش هنوز در دیتابیس معتبر است.
     * بدون امضای HMAC معتبر (X-MAS-Signature) رد می‌شود.
     */
    private function requireInternalSignature(Request $request): array
    {
        $raw = $request->getContent();
        $signature = (string) $request->headers->get('X-MAS-Signature', '');
        $expected = $this->realtime->signInternalBody($raw);
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            throw new ForbiddenError('امضای درخواست داخلی نامعتبر است.');
        }
        $body = json_decode($raw, true);

        return is_array($body) ? $body : [];
    }

    public function internalVerifyShare(Request $request): JsonResponse
    {
        $body = $this->requireInternalSignature($request);
        $ticket = (string) ($body['share_ticket'] ?? '');
        $claims = $ticket !== '' ? $this->realtime->verifyTicket($ticket) : null;
        $authorized = $claims !== null && $this->screenShare->verifyShareClaims($claims);

        return response()->json([
            'ok' => true,
            'authorized' => $authorized,
            'room_id' => $authorized ? (int) $claims['room_id'] : null,
            'session' => $authorized ? (int) $claims['session'] : null,
        ]);
    }

    public function internalPublisherDisconnected(Request $request): JsonResponse
    {
        $body = $this->requireInternalSignature($request);
        $roomId = (int) ($body['room_id'] ?? 0);
        $session = (int) ($body['session'] ?? 0);
        $stopped = $roomId > 0 && $session > 0
            ? $this->screenShare->stopIfSessionMatches($roomId, $session)
            : false;

        return response()->json(['ok' => true, 'stopped' => $stopped]);
    }
}
