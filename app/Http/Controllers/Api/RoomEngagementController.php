<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\UnauthorizedError;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\Speaker;
use App\Services\RateLimiter;
use App\Services\RoomEngagementService;
use App\Services\RoomService;
use App\Services\SecurityService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** بالا بردن دست، صف نوبت صحبت و یادداشت‌های جلسه. */
class RoomEngagementController extends Controller
{
    public function __construct(
        private readonly RoomService $roomService,
        private readonly RoomEngagementService $engagement,
        private readonly SecurityService $security,
        private readonly Settings $settings,
    ) {
    }

    // ── مالک اتاق ─────────────────────────────────────────────
    public function hands(Request $request, int $roomId): JsonResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));

        return response()->json(['ok' => true, 'hands' => $this->engagement->pendingHands($room)]);
    }

    public function resolveHand(Request $request, int $roomId, int $handId): JsonResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $data = $request->validate([
            'decision' => ['required', 'in:approve,dismiss'],
            'speaker_id' => ['nullable', 'integer'],
        ]);
        $result = $this->engagement->resolveHand(
            $room,
            $handId,
            $data['decision'],
            isset($data['speaker_id']) ? (int) $data['speaker_id'] : null,
        );

        return response()->json(['ok' => true, ...$result]);
    }

    public function notes(Request $request, int $roomId): JsonResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));

        return response()->json(['ok' => true, 'notes' => $this->engagement->listNotes($room)]);
    }

    public function createNote(Request $request, int $roomId): JsonResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $data = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
            'speaker_id' => ['nullable', 'integer'],
            'is_pinned' => ['nullable', 'boolean'],
        ]);
        $note = $this->engagement->createNote(
            $room,
            $data['body'],
            author: $request->attributes->get('mas_user'),
            speakerId: isset($data['speaker_id']) ? (int) $data['speaker_id'] : null,
            isPinned: (bool) ($data['is_pinned'] ?? false),
        );

        return response()->json(['ok' => true, 'note' => $note], 201);
    }

    public function updateNote(Request $request, int $roomId, int $noteId): JsonResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:4000'],
            'is_pinned' => ['nullable', 'boolean'],
        ]);
        $note = $this->engagement->updateNote(
            $room,
            $noteId,
            $data['body'] ?? null,
            array_key_exists('is_pinned', $data) ? (bool) $data['is_pinned'] : null,
        );

        return response()->json(['ok' => true, 'note' => $note]);
    }

    public function deleteNote(Request $request, int $roomId, int $noteId): JsonResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $this->engagement->deleteNote($room, $noteId);

        return response()->json(['ok' => true]);
    }

    // ── تماشاگر عمومی ─────────────────────────────────────────
    public function publicHands(string $token): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);

        return response()->json(['ok' => true, 'hands' => $this->engagement->pendingHands($room)]);
    }

    public function raiseGuestHand(Request $request, string $token): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);
        RateLimiter::checkAndIncrement(
            "hand-raise:room:{$room->id}:ip:".$this->security->extractClientIp($request),
            'hand_raise',
            10,
            60,
        );
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'client_key' => ['nullable', 'string', 'max:128'],
        ]);
        $hand = $this->engagement->raiseGuestHand(
            $room,
            $data['name'],
            $data['note'] ?? '',
            $data['client_key'] ?? '',
        );

        return response()->json(['ok' => true, 'hand' => $hand], 201);
    }

    public function cancelGuestHand(Request $request, string $token, int $handId): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);
        $this->engagement->cancelGuestHand($room, $handId, (string) $request->input('client_key', ''));

        return response()->json(['ok' => true]);
    }

    // ── دستگاه سخنران ─────────────────────────────────────────
    private function speakerContext(Request $request): array
    {
        $room = $request->attributes->get('mas_room');
        $speaker = $request->attributes->get('speaker_device');
        if (! $room instanceof Room || ! $speaker instanceof Speaker) {
            throw new UnauthorizedError('نشست سخنران معتبر نیست.');
        }

        return [$room, $speaker];
    }

    public function setSpeakerHand(Request $request, string $token): JsonResponse
    {
        [$room, $speaker] = $this->speakerContext($request);
        $data = $request->validate([
            'raised' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $result = $this->engagement->setSpeakerHand(
            $room,
            $speaker,
            (bool) $data['raised'],
            $data['note'] ?? '',
        );

        return response()->json(['ok' => true, ...$result]);
    }

    public function createSpeakerNote(Request $request, string $token): JsonResponse
    {
        [$room, $speaker] = $this->speakerContext($request);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $note = $this->engagement->createNote($room, $data['body'], speaker: $speaker);

        return response()->json(['ok' => true, 'note' => $note], 201);
    }
}
