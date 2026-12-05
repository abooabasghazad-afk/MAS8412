<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\UnauthorizedError;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\Speaker;
use App\Services\RealtimeService;
use App\Services\RoomService;
use App\Services\ScreenShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** کنترل شروع/توقف اشتراک صفحه‌نمایش برای مدیر اتاق و دستگاه سخنران. */
class ScreenShareController extends Controller
{
    public function __construct(
        private readonly RoomService $roomService,
        private readonly ScreenShareService $screenShare,
        private readonly RealtimeService $realtime,
    ) {
    }

    private function withAudio(Request $request): bool
    {
        return filter_var($request->input('with_audio', false), FILTER_VALIDATE_BOOL);
    }

    public function ownerStatus(Request $request, int $roomId): JsonResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));

        return response()->json(['ok' => true, 'screen_share' => $this->screenShare->status($room)]);
    }

    public function ownerStart(Request $request, int $roomId): JsonResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $result = $this->screenShare->startForOwner($room, $request->attributes->get('mas_user'), $this->withAudio($request));

        return response()->json([
            'ok' => true,
            'screen_share' => $result['status'],
            'share_ticket' => $result['share_ticket'],
            'ws_url' => $this->realtime->publicWsUrl(),
            'ice_servers' => $this->realtime->iceServers(),
        ]);
    }

    public function ownerStop(Request $request, int $roomId): JsonResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $status = $this->screenShare->stop($room, actor: $request->attributes->get('mas_user'));

        return response()->json(['ok' => true, 'screen_share' => $status]);
    }

    public function speakerStatus(Request $request, string $token): JsonResponse
    {
        $room = $request->attributes->get('mas_room');

        return response()->json(['ok' => true, 'screen_share' => $this->screenShare->status($room)]);
    }

    public function speakerStart(Request $request, string $token): JsonResponse
    {
        $room = $request->attributes->get('mas_room');
        $speaker = $request->attributes->get('speaker_device');
        if (! $room instanceof Room || ! $speaker instanceof Speaker) {
            throw new UnauthorizedError('نشست سخنران معتبر نیست.');
        }
        $result = $this->screenShare->startForSpeaker($room, $speaker, $this->withAudio($request));

        return response()->json([
            'ok' => true,
            'screen_share' => $result['status'],
            'share_ticket' => $result['share_ticket'],
            'ws_url' => $this->realtime->publicWsUrl(),
            'ice_servers' => $this->realtime->iceServers(),
        ]);
    }

    public function speakerStop(Request $request, string $token): JsonResponse
    {
        $room = $request->attributes->get('mas_room');
        $speaker = $request->attributes->get('speaker_device');
        if (! $room instanceof Room || ! $speaker instanceof Speaker) {
            throw new UnauthorizedError('نشست سخنران معتبر نیست.');
        }
        $status = $this->screenShare->stop($room, speaker: $speaker);

        return response()->json(['ok' => true, 'screen_share' => $status]);
    }
}
