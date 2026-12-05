<?php

namespace App\Services;

use App\Exceptions\AppError;
use App\Exceptions\NotFoundError;
use App\Exceptions\ValidationAppError;
use App\Models\Room;
use App\Models\RoomAttendance;
use App\Models\RoomQuestion;
use App\Models\RoomVote;
use App\Models\ScreenShareSession;
use App\Models\ScreenShareSignal;
use App\Models\Speaker;
use App\Support\Mas;

/**
 * تعاملات حالت‌های اتاق: رأی‌گیری (انتخابات)، پرسش‌وپاسخ و حضور (کلاس)،
 * و سیگنالینگ اشتراک صفحه با WebRTC.
 */
class RoomInteractionService
{
    private const ATTENDANCE_WINDOW_MS = 90000;

    private const SIGNAL_RETENTION_MS = 120000;

    private function modeConfig(Room $room): array
    {
        $config = $room->mode_config;
        if (! is_array($config)) {
            $config = \App\Support\RoomModes::defaults((string) ($room->room_mode ?? 'custom'));
        }

        return $config;
    }

    private function featureEnabled(Room $room, string $key): bool
    {
        return (bool) ($this->modeConfig($room)[$key] ?? false);
    }

    // ── رأی‌گیری (حالت انتخابات) ───────────────────────────────
    public function castVote(Room $room, string $voterKey, int $candidateId): array
    {
        if (! $this->featureEnabled($room, 'voting_enabled')) {
            throw new AppError('این قابلیت در حالت فعلی اتاق فعال نیست.', code: 'FEATURE_DISABLED', statusCode: 400);
        }
        $voterKey = trim($voterKey);
        if ($voterKey === '') {
            throw new ValidationAppError('شناسهٔ رأی‌دهنده نامعتبر است.');
        }
        $candidate = Speaker::query()
            ->where('id', $candidateId)->where('room_id', $room->id)->where('is_candidate', true)
            ->first();
        if (! $candidate) {
            throw new ValidationAppError('این نامزد در این اتاق ثبت نشده است.');
        }
        $existing = RoomVote::query()->where('room_id', $room->id)->where('voter_key', $voterKey)->exists();
        if ($existing) {
            throw new AppError('رأی شما قبلاً ثبت شده است.', code: 'ALREADY_VOTED', statusCode: 409);
        }
        RoomVote::create([
            'room_id' => $room->id,
            'candidate_speaker_id' => $candidate->id,
            'voter_key' => mb_substr($voterKey, 0, 128),
            'created_at_ms' => Mas::nowMs(),
        ]);

        return $this->voteResults($room, $voterKey);
    }

    public function voteResults(Room $room, string $voterKey = ''): array
    {
        $counts = RoomVote::query()
            ->selectRaw('candidate_speaker_id, COUNT(*) as aggregate')
            ->where('room_id', $room->id)
            ->groupBy('candidate_speaker_id')
            ->pluck('aggregate', 'candidate_speaker_id')
            ->all();

        $candidates = Speaker::query()
            ->where('room_id', $room->id)
            ->where('is_candidate', true)
            ->orderBy('order_index')
            ->get()
            ->map(fn (Speaker $s) => [
                'speaker_id' => $s->id,
                'name' => $s->name,
                'team' => $s->team ?? '',
                'votes' => (int) ($counts[$s->id] ?? 0),
            ])
            ->all();

        $total = array_sum(array_column($candidates, 'votes'));
        $myVote = null;
        if ($voterKey !== '') {
            $myVote = RoomVote::query()
                ->where('room_id', $room->id)->where('voter_key', mb_substr($voterKey, 0, 128))
                ->value('candidate_speaker_id');
        }

        return [
            'voting_enabled' => $this->featureEnabled($room, 'voting_enabled'),
            'total_votes' => $total,
            'candidates' => $candidates,
            'my_vote' => $myVote !== null ? (int) $myVote : null,
        ];
    }

    public function resetVotes(Room $room): void
    {
        RoomVote::query()->where('room_id', $room->id)->delete();
    }

    // ── پرسش و پاسخ (کلاس / هم‌اندیشی) ─────────────────────────
    public function askQuestion(Room $room, string $authorName, string $text): array
    {
        if (! $this->featureEnabled($room, 'questions_enabled')) {
            throw new AppError('این قابلیت در حالت فعلی اتاق فعال نیست.', code: 'FEATURE_DISABLED', statusCode: 400);
        }
        $text = trim($text);
        if ($text === '') {
            throw new ValidationAppError('متن پرسش نمی‌تواند خالی باشد.');
        }
        $now = Mas::nowMs();
        $question = RoomQuestion::create([
            'room_id' => $room->id,
            'author_name' => mb_substr(trim($authorName), 0, 120),
            'text' => mb_substr($text, 0, 2000),
            'status' => 'pending',
            'created_at_ms' => $now,
            'updated_at_ms' => $now,
        ]);

        return $this->presentQuestion($question);
    }

    public function listQuestions(Room $room, string $status = ''): array
    {
        $query = RoomQuestion::query()->where('room_id', $room->id)->orderByDesc('created_at_ms');
        if (in_array($status, ['pending', 'answered', 'closed'], true)) {
            $query->where('status', $status);
        }

        return [
            'questions_enabled' => $this->featureEnabled($room, 'questions_enabled'),
            'questions' => $query->limit(200)->get()->map(fn (RoomQuestion $q) => $this->presentQuestion($q))->all(),
        ];
    }

    public function setQuestionStatus(Room $room, int $questionId, string $status): array
    {
        if (! in_array($status, ['pending', 'answered', 'closed'], true)) {
            throw new ValidationAppError('وضعیت پرسش نامعتبر است.');
        }
        $question = RoomQuestion::query()->where('id', $questionId)->where('room_id', $room->id)->first();
        if (! $question) {
            throw new NotFoundError('پرسش مورد نظر یافت نشد.');
        }
        $question->status = $status;
        $question->updated_at_ms = Mas::nowMs();
        $question->save();

        return $this->presentQuestion($question);
    }

    public function deleteQuestion(Room $room, int $questionId): void
    {
        RoomQuestion::query()->where('id', $questionId)->where('room_id', $room->id)->delete();
    }

    private function presentQuestion(RoomQuestion $q): array
    {
        return [
            'id' => $q->id,
            'author_name' => $q->author_name,
            'text' => $q->text,
            'status' => $q->status,
            'created_at_ms' => $q->created_at_ms,
        ];
    }

    // ── حضور و غیاب (کلاس) ────────────────────────────────────
    public function markAttendance(Room $room, string $viewerKey, string $displayName = ''): array
    {
        $viewerKey = trim($viewerKey);
        if ($viewerKey === '') {
            throw new ValidationAppError('شناسهٔ تماشاگر نامعتبر است.');
        }
        $now = Mas::nowMs();
        $record = RoomAttendance::query()
            ->where('room_id', $room->id)->where('viewer_key', $viewerKey)->first();
        if ($record) {
            $record->last_seen_ms = $now;
            if ($displayName !== '') {
                $record->display_name = mb_substr(trim($displayName), 0, 120);
            }
            $record->save();
        } else {
            RoomAttendance::create([
                'room_id' => $room->id,
                'viewer_key' => $viewerKey,
                'display_name' => mb_substr(trim($displayName), 0, 120),
                'first_seen_ms' => $now,
                'last_seen_ms' => $now,
            ]);
        }

        return $this->attendanceSummary($room);
    }

    public function attendanceSummary(Room $room): array
    {
        $cutoff = Mas::nowMs() - self::ATTENDANCE_WINDOW_MS;
        $rows = RoomAttendance::query()
            ->where('room_id', $room->id)
            ->orderByDesc('last_seen_ms')
            ->limit(500)
            ->get();

        $attendees = [];
        $active = 0;
        foreach ($rows as $row) {
            $isActive = $row->last_seen_ms >= $cutoff;
            if ($isActive) {
                $active++;
            }
            $attendees[] = [
                'viewer_key' => $row->viewer_key,
                'display_name' => $row->display_name,
                'first_seen_ms' => $row->first_seen_ms,
                'last_seen_ms' => $row->last_seen_ms,
                'active' => $isActive,
            ];
        }

        return [
            'attendance_enabled' => $this->featureEnabled($room, 'attendance_enabled'),
            'active_count' => $active,
            'total_count' => count($attendees),
            'attendees' => $attendees,
        ];
    }

    // ── اشتراک صفحه ───────────────────────────────────────────
    public function activeSession(Room $room): ?ScreenShareSession
    {
        return ScreenShareSession::query()
            ->where('room_id', $room->id)
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();
    }

    public function startScreenShare(Room $room, string $sharerType, ?int $sharerId): array
    {
        if (! $room->screen_share_enabled) {
            throw new AppError('اشتراک صفحه برای این اتاق فعال نیست.', code: 'SCREEN_SHARE_DISABLED', statusCode: 400);
        }
        if (! in_array($sharerType, ['owner', 'speaker'], true)) {
            throw new ValidationAppError('نقش اشتراک‌گذار نامعتبر است.');
        }
        ScreenShareSession::query()
            ->where('room_id', $room->id)
            ->where('is_active', true)
            ->update(['is_active' => false, 'ended_at_ms' => Mas::nowMs()]);

        $session = ScreenShareSession::create([
            'room_id' => $room->id,
            'sharer_type' => $sharerType,
            'sharer_id' => $sharerId,
            'is_active' => true,
            'started_at_ms' => Mas::nowMs(),
            'ended_at_ms' => 0,
        ]);

        return $this->presentSession($session, $room);
    }

    public function stopScreenShare(Room $room, int $sessionId): void
    {
        ScreenShareSession::query()
            ->where('room_id', $room->id)
            ->where('is_active', true)
            ->update(['is_active' => false, 'ended_at_ms' => Mas::nowMs()]);
        ScreenShareSignal::query()->where('room_id', $room->id)->where('session_id', $sessionId)->delete();
    }

    public function presentSession(ScreenShareSession $session, Room $room): array
    {
        $sharerName = '';
        if ($session->sharer_type === 'speaker' && $session->sharer_id) {
            $sharerName = (string) Speaker::query()->where('id', $session->sharer_id)->value('name');
        }
        if ($sharerName === '') {
            $sharerName = $room->owner?->username ?? '';
        }

        return [
            'session_id' => $session->id,
            'sharer_type' => $session->sharer_type,
            'sharer_name' => $sharerName,
            'started_at_ms' => $session->started_at_ms,
            'active' => (bool) $session->is_active,
        ];
    }

    public function publicScreenShare(Room $room): array
    {
        $session = $this->activeSession($room);

        return [
            'enabled' => (bool) $room->screen_share_enabled,
            'session' => $session ? $this->presentSession($session, $room) : null,
        ];
    }

    /**
     * ثبت سیگنال WebRTC. نقش فرستنده تعیین می‌کند سیگنال به چه کسی برسد.
     *
     * @param  array<string, mixed>  $payload
     */
    public function addSignal(
        Room $room,
        int $sessionId,
        string $viewerKey,
        string $fromRole,
        string $signalType,
        array $payload,
    ): array {
        $session = ScreenShareSession::query()
            ->where('id', $sessionId)->where('room_id', $room->id)->where('is_active', true)
            ->first();
        if (! $session) {
            throw new AppError('نشست اشتراک صفحه فعالی وجود ندارد.', code: 'SCREEN_SHARE_INACTIVE', statusCode: 404);
        }
        if (! in_array($signalType, ['offer', 'answer', 'ice', 'bye', 'hello'], true)) {
            throw new ValidationAppError('نوع سیگنال نامعتبر است.');
        }
        if (! in_array($fromRole, ['sharer', 'viewer'], true)) {
            throw new ValidationAppError('نقش سیگنال نامعتبر است.');
        }
        $signal = ScreenShareSignal::create([
            'room_id' => $room->id,
            'session_id' => $session->id,
            'from_role' => $fromRole,
            'viewer_key' => mb_substr(trim($viewerKey), 0, 128),
            'signal_type' => $signalType,
            'payload' => $payload,
            'created_at_ms' => Mas::nowMs(),
        ]);

        // پاک‌سازی سیگنال‌های قدیمی برای جلوگیری از رشد بی‌رویه.
        ScreenShareSignal::query()
            ->where('room_id', $room->id)
            ->where('created_at_ms', '<', Mas::nowMs() - self::SIGNAL_RETENTION_MS)
            ->delete();

        return [
            'id' => $signal->id,
            'signal_type' => $signal->signal_type,
            'viewer_key' => $signal->viewer_key,
            'from_role' => $signal->from_role,
            'payload' => $signal->payload,
            'created_at_ms' => $signal->created_at_ms,
        ];
    }

    /**
     * دریافت سیگنال‌های تازه.
     * اشتراک‌گذار همه سیگنال‌های تماشاگران را می‌بیند؛ تماشاگر فقط سیگنال‌های خطاب به خودش.
     *
     * @return list<array<string, mixed>>
     */
    public function pollSignals(Room $room, int $sessionId, string $viewerKey, string $role, int $afterId = 0): array
    {
        $query = ScreenShareSignal::query()
            ->where('room_id', $room->id)
            ->where('session_id', $sessionId)
            ->where('id', '>', max(0, $afterId))
            ->orderBy('id')
            ->limit(200);

        if ($role === 'viewer') {
            $query->where(function ($q) use ($viewerKey) {
                $q->where('viewer_key', mb_substr($viewerKey, 0, 128))
                    ->where('from_role', 'sharer');
            });
        } else {
            $query->where('from_role', 'viewer')
                ->where('viewer_key', '!=', '');
        }

        return $query->get()->map(fn (ScreenShareSignal $s) => [
            'id' => $s->id,
            'signal_type' => $s->signal_type,
            'viewer_key' => $s->viewer_key,
            'from_role' => $s->from_role,
            'payload' => $s->payload,
            'created_at_ms' => $s->created_at_ms,
        ])->all();
    }
}
