<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ForbiddenError;
use App\Http\Controllers\Controller;
use App\Services\RoomInteractionService;
use App\Services\RoomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * قابلیت‌های حالت اتاق برای مدیر اتاق: رأی‌گیری، پرسش‌وپاسخ، حضور و اشتراک صفحه.
 */
class RoomModeController extends Controller
{
    public function __construct(
        private readonly RoomService $roomService,
        private readonly RoomInteractionService $interactions,
    ) {
    }

    private function room(Request $request, int $roomId)
    {
        return $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
    }

    // رأی‌گیری
    public function votes(Request $request, int $roomId): JsonResponse
    {
        $room = $this->room($request, $roomId);

        return response()->json(['ok' => true, 'results' => $this->interactions->voteResults($room)]);
    }

    public function resetVotes(Request $request, int $roomId): JsonResponse
    {
        $room = $this->room($request, $roomId);
        $this->interactions->resetVotes($room);

        return response()->json(['ok' => true, 'results' => $this->interactions->voteResults($room)]);
    }

    // پرسش و پاسخ
    public function questions(Request $request, int $roomId): JsonResponse
    {
        $room = $this->room($request, $roomId);
        $data = $this->interactions->listQuestions($room, (string) $request->query('status', ''));

        return response()->json(['ok' => true, ...$data]);
    }

    public function updateQuestionAsk(Request $request, int $roomId, int $questionId): JsonResponse
    {
        $room = $this->room($request, $roomId);
        $status = (string) $request->input('status', 'answered');
        $question = $this->interactions->setQuestionStatus($room, $questionId, $status);

        return response()->json(['ok' => true, 'question' => $question]);
    }

    public function destroyQuestion(Request $request, int $roomId, int $questionId): JsonResponse
    {
        $room = $this->room($request, $roomId);
        $this->interactions->deleteQuestion($room, $questionId);

        return response()->json(['ok' => true]);
    }

    // حضور و غیاب
    public function attendance(Request $request, int $roomId): JsonResponse
    {
        $room = $this->room($request, $roomId);

        return response()->json(['ok' => true, 'attendance' => $this->interactions->attendanceSummary($room)]);
    }

    // اشتراک صفحه
    public function screenShareStatus(Request $request, int $roomId): JsonResponse
    {
        $room = $this->room($request, $roomId);
        $session = $this->interactions->activeSession($room);

        return response()->json([
            'ok' => true,
            'enabled' => (bool) $room->screen_share_enabled,
            'session' => $session ? $this->interactions->presentSession($session, $room) : null,
        ]);
    }

    public function screenShareStart(Request $request, int $roomId): JsonResponse
    {
        $room = $this->room($request, $roomId);
        $session = $this->interactions->startScreenShare($room, 'owner', $request->attributes->get('mas_user')->id);

        return response()->json(['ok' => true, 'session' => $session]);
    }

    public function screenShareStop(Request $request, int $roomId): JsonResponse
    {
        $room = $this->room($request, $roomId);
        $sessionId = (int) $request->input('session_id', 0);
        if ($sessionId <= 0) {
            $session = $this->interactions->activeSession($room);
            $sessionId = $session?->id ?? 0;
        }
        if ($sessionId > 0) {
            $this->interactions->stopScreenShare($room, $sessionId);
        }

        return response()->json(['ok' => true]);
    }

    public function screenShareSignals(Request $request, int $roomId): JsonResponse
    {
        $room = $this->room($request, $roomId);
        if (! $room->screen_share_enabled) {
            throw new ForbiddenError('اشتراک صفحه برای این اتاق فعال نیست.');
        }
        $sessionId = (int) $request->query('session_id', 0);
        $afterId = (int) $request->query('after_id', 0);
        $signals = $this->interactions->pollSignals($room, $sessionId, '', 'sharer', $afterId);

        return response()->json(['ok' => true, 'signals' => $signals]);
    }

    public function screenShareSendSignal(Request $request, int $roomId): JsonResponse
    {
        $room = $this->room($request, $roomId);
        $data = $request->validate([
            'session_id' => ['required', 'integer'],
            'viewer_key' => ['required', 'string', 'max:128'],
            'signal_type' => ['required', 'string', 'max:16'],
            'payload' => ['nullable', 'array'],
        ]);
        $signal = $this->interactions->addSignal(
            $room,
            (int) $data['session_id'],
            (string) $data['viewer_key'],
            'sharer',
            (string) $data['signal_type'],
            (array) ($data['payload'] ?? []),
        );

        return response()->json(['ok' => true, 'signal' => $signal]);
    }
}
