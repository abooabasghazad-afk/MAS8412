<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ValidationAppError;
use App\Http\Controllers\Controller;
use App\Services\SupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** پشتیبانی سمت کاربر — دکمهٔ شناور همهٔ صفحات از این مسیرها استفاده می‌کند. */
class SupportController extends Controller
{
    public function __construct(private readonly SupportService $support)
    {
    }

    public function enabled(): JsonResponse
    {
        return response()->json(['ok' => true, 'enabled' => $this->support->isEnabled()]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->attributes->get('mas_user');

        return response()->json([
            'ok' => true,
            'enabled' => $this->support->isEnabled(),
            'tickets' => $this->support->listForUser($user->id),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:5000'],
        ]);
        $user = $request->attributes->get('mas_user');
        $ticket = $this->support->create($user, (string) ($data['subject'] ?? ''), $data['message']);

        return response()->json(['ok' => true, 'ticket' => $ticket]);
    }

    public function show(Request $request, int $ticketId): JsonResponse
    {
        $user = $request->attributes->get('mas_user');

        return response()->json(['ok' => true, 'ticket' => $this->support->showForUser($ticketId, $user->id)]);
    }

    public function reply(Request $request, int $ticketId): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:5000']]);
        $user = $request->attributes->get('mas_user');
        $ticket = $this->support->replyAsUser($ticketId, $user, (string) $data['message']);

        return response()->json(['ok' => true, 'ticket' => $ticket]);
    }

    public function close(Request $request, int $ticketId): JsonResponse
    {
        $user = $request->attributes->get('mas_user');
        $ticket = $this->support->showForUser($ticketId, $user->id);
        if ($ticket['status'] === 'closed') {
            throw new ValidationAppError('این تیکت قبلاً بسته شده است.');
        }

        return response()->json(['ok' => true, 'ticket' => $this->support->setStatus($ticketId, 'closed')]);
    }
}
