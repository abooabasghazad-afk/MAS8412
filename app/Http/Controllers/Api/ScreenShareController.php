<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LiveKitService;
use App\Services\RateLimiter;
use App\Services\RoomService;
use App\Services\SecurityService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScreenShareController extends Controller
{
    public function owner(Request $request, int $roomId, RoomService $rooms, LiveKitService $livekit): JsonResponse
    {
        $room = $rooms->getRoomForUser($roomId, $request->attributes->get('mas_user'));

        return $this->response($livekit->credentials($room, true));
    }

    public function viewer(Request $request, string $token, RoomService $rooms, LiveKitService $livekit, Settings $settings, SecurityService $security): JsonResponse
    {
        $room = $rooms->getRoomByPublicToken($token);
        RateLimiter::checkAndIncrement(
            "public:room:{$room->id}:screen:ip:".$security->extractClientIp($request),
            'public_screen',
            (int) $settings->get('public_max_per_ip'),
            (int) $settings->get('public_window_seconds'),
        );

        return $this->response($livekit->credentials($room, false));
    }

    public function speaker(Request $request, string $token, LiveKitService $livekit, Settings $settings, SecurityService $security): JsonResponse
    {
        $room = $request->attributes->get('mas_room');
        RateLimiter::checkAndIncrement(
            "public:room:{$room->id}:screen:ip:".$security->extractClientIp($request),
            'public_screen',
            (int) $settings->get('public_max_per_ip'),
            (int) $settings->get('public_window_seconds'),
        );

        return $this->response($livekit->credentials($room, true));
    }

    private function response(array $credentials): JsonResponse
    {
        return response()->json(['ok' => true, ...$credentials], 200, ['Cache-Control' => 'no-store, private']);
    }
}
