<?php

namespace App\Services;

use App\Exceptions\AppError;
use App\Exceptions\ValidationAppError;
use App\Models\Room;

class LiveKitService
{
    /** @return array{url: string, token: string} */
    public function credentials(Room $room, bool $publisher): array
    {
        if (! $room->public_enabled || ! $room->public_token) {
            throw new ValidationAppError('برای اشتراک صفحه ابتدا دسترسی عمومی اتاق را فعال کنید.');
        }
        $url = (string) config('services.livekit.url');
        $key = (string) config('services.livekit.key');
        $secret = (string) config('services.livekit.secret');
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'wss' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || $key === '' || $secret === '') {
            throw new AppError('سرویس اشتراک صفحه هنوز توسط مدیر سایت پیکربندی نشده است.', code: 'SCREEN_SHARE_NOT_CONFIGURED', statusCode: 503);
        }
        // Rotating the public token produces a different LiveKit room name.
        $roomName = 'mas-'.$room->id.'-'.substr(hash('sha256', $room->public_token), 0, 24);
        $now = time();
        $claims = [
            'iss' => $key,
            'sub' => ($publisher ? 'publisher-' : 'viewer-').bin2hex(random_bytes(16)),
            'nbf' => $now - 5,
            'exp' => $now + 600,
            'video' => [
                'roomJoin' => true,
                'room' => $roomName,
                'canSubscribe' => true,
                'canPublish' => $publisher,
                'canPublishData' => false,
                'canPublishSources' => $publisher ? ['screen_share'] : [],
            ],
        ];
        $encode = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $head = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payload = $encode(json_encode($claims, JSON_THROW_ON_ERROR));
        $signature = $encode(hash_hmac('sha256', $head.'.'.$payload, $secret, true));

        return ['url' => $url, 'token' => $head.'.'.$payload.'.'.$signature];
    }
}
