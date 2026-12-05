<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** چت پشتیبانی کاربران با مدیر سایت. */
class SupportController extends Controller
{
    public function __construct(private readonly SupportService $support)
    {
    }

    private function user(Request $request): User
    {
        return $request->attributes->get('mas_user');
    }

    // ── کاربر ─────────────────────────────────────────────────
    public function unread(Request $request): JsonResponse
    {
        return response()->json(['ok' => true, ...$this->support->unreadSummary($this->user($request))]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'threads' => $this->support->listUserThreads($this->user($request)),
            'welcome_message' => $this->support->welcomeMessage((string) ($this->user($request)->locale ?: 'fa')),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:4000'],
            'category' => ['nullable', 'in:general,technical,account,bug,feature'],
        ]);
        $result = $this->support->createThread(
            $this->user($request),
            $data['subject'],
            $data['message'],
            $data['category'] ?? 'general',
        );

        return response()->json(['ok' => true, ...$result], 201);
    }

    public function show(Request $request, int $threadId): JsonResponse
    {
        return response()->json([
            'ok' => true,
            ...$this->support->getThreadForUser($this->user($request), $threadId),
        ]);
    }

    public function reply(Request $request, int $threadId): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $result = $this->support->postUserMessage($this->user($request), $threadId, $data['body']);

        return response()->json(['ok' => true, ...$result], 201);
    }

    public function updateStatus(Request $request, int $threadId): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:open,closed']]);
        $thread = $this->support->updateThreadStatus($this->user($request), $threadId, $data['status']);

        return response()->json(['ok' => true, 'thread' => $thread]);
    }

    // ── مدیر سایت ─────────────────────────────────────────────
    public function adminIndex(Request $request): JsonResponse
    {
        $limit = max(1, min(200, (int) $request->query('limit', 50)));
        $offset = max(0, (int) $request->query('offset', 0));
        $result = $this->support->listAdminThreads(
            status: $request->query('status'),
            category: $request->query('category'),
            search: $request->query('q'),
            limit: $limit,
            offset: $offset,
        );

        return response()->json([
            'ok' => true,
            'threads' => $result['items'],
            'total' => $result['total'],
        ]);
    }

    public function adminShow(Request $request, int $threadId): JsonResponse
    {
        return response()->json([
            'ok' => true,
            ...$this->support->getThreadForAdmin($this->user($request), $threadId),
        ]);
    }

    public function adminReply(Request $request, int $threadId): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $result = $this->support->postAdminMessage($this->user($request), $threadId, $data['body']);

        return response()->json(['ok' => true, ...$result], 201);
    }

    public function adminUpdateStatus(Request $request, int $threadId): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:open,answered,closed'],
            'priority' => ['nullable', 'in:low,normal,high'],
        ]);
        $thread = $this->support->updateThreadStatus(
            $this->user($request),
            $threadId,
            $data['status'] ?? null,
            $data['priority'] ?? null,
            isAdmin: true,
        );

        return response()->json(['ok' => true, 'thread' => $thread]);
    }
}
