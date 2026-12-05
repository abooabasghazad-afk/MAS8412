<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ValidationAppError;
use App\Http\Controllers\Controller;
use App\Services\RateLimiter;
use App\Services\RoomInteractionService;
use App\Services\RoomService;
use App\Services\SecurityService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * تعامل تماشاگران صفحهٔ عمومی با حالت‌های اتاق: رأی، پرسش، حضور و تماشای اشتراک صفحه.
 */
class PublicInteractionController extends Controller
{
    public function __construct(
        private readonly RoomService $roomService,
        private readonly RoomInteractionService $interactions,
        private readonly SecurityService $security,
        private readonly Settings $settings,
    ) {
    }

    private function viewerKey(Request $request): string
    {
        $key = trim((string) $request->header('X-Viewer-Id', ''));
        if ($key !== '' && preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key) === 1) {
            return 'v:'.$key;
        }

        return 'ip:'.sha1($this->security->extractClientIp($request).'|'.(string) $request->userAgent());
    }

    private function throttle(Request $request, string $bucket, string $scope): void
    {
        RateLimiter::checkAndIncrement(
            $bucket.':ip:'.$this->security->extractClientIp($request),
            $scope,
            (int) $this->settings->get('reaction_max_per_minute', 10) * 3,
            60,
        );
    }

    public function vote(Request $request, string $token): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);
        $this->throttle($request, "public-vote:room:{$room->id}", 'public_vote');
        $candidateId = (int) $request->input('candidate_speaker_id', 0);
        if ($candidateId <= 0) {
            throw new ValidationAppError('نامزد انتخاب‌شده نامعتبر است.');
        }
        $results = $this->interactions->castVote($room, $this->viewerKey($request), $candidateId);

        return response()->json(['ok' => true, 'results' => $results]);
    }

    public function votes(Request $request, string $token): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);

        return response()->json([
            'ok' => true,
            'results' => $this->interactions->voteResults($room, $this->viewerKey($request)),
        ]);
    }

    public function questions(Request $request, string $token): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);
        $data = $this->interactions->listQuestions($room);

        return response()->json(['ok' => true, ...$data]);
    }

    public function askQuestion(Request $request, string $token): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);
        $this->throttle($request, "public-question:room:{$room->id}", 'public_question');
        $data = $request->validate([
            'author_name' => ['nullable', 'string', 'max:120'],
            'text' => ['required', 'string', 'max:2000'],
        ]);
        $question = $this->interactions->askQuestion($room, (string) ($data['author_name'] ?? ''), $data['text']);

        return response()->json(['ok' => true, 'question' => $question]);
    }

    public function attendance(Request $request, string $token): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);
        $summary = $this->interactions->markAttendance(
            $room,
            $this->viewerKey($request),
            (string) $request->input('display_name', ''),
        );

        return response()->json(['ok' => true, 'attendance' => $summary]);
    }

    public function screenShare(Request $request, string $token): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);

        return response()->json(['ok' => true, ...$this->interactions->publicScreenShare($room)]);
    }

    public function screenShareSignals(Request $request, string $token): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);
        $sessionId = (int) $request->query('session_id', 0);
        $afterId = (int) $request->query('after_id', 0);
        $signals = $this->interactions->pollSignals(
            $room,
            $sessionId,
            $this->viewerKey($request),
            'viewer',
            $afterId,
        );

        return response()->json(['ok' => true, 'signals' => $signals]);
    }

    public function sendSignal(Request $request, string $token): JsonResponse
    {
        $room = $this->roomService->getRoomByPublicToken($token);
        $data = $request->validate([
            'session_id' => ['required', 'integer'],
            'signal_type' => ['required', 'string', 'max:16'],
            'payload' => ['nullable', 'array'],
        ]);
        $signal = $this->interactions->addSignal(
            $room,
            (int) $data['session_id'],
            $this->viewerKey($request),
            'viewer',
            (string) $data['signal_type'],
            (array) ($data['payload'] ?? []),
        );

        return response()->json(['ok' => true, 'signal' => $signal]);
    }
}
