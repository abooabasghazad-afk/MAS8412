<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ValidationAppError;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Presenters\MasPresenter;
use App\Services\AdminService;
use App\Services\SecurityService;
use App\Services\SupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** معادل mas_app/api/routers/admin.py. */
class AdminController extends Controller
{
    public function __construct(
        private readonly SecurityService $security,
        private readonly SupportService $support,
    ) {
    }

    /** @return array{0: int, 1: int} (limit, offset) با همان کران‌های Query در FastAPI */
    private function pagination(Request $request, int $defaultLimit, int $maxLimit): array
    {
        $limit = (int) $request->query('limit', $defaultLimit);
        $offset = (int) $request->query('offset', 0);
        if ($limit < 1 || $limit > $maxLimit || $offset < 0) {
            throw new ValidationAppError('پارامترهای صفحه‌بندی نامعتبر است.');
        }

        return [$limit, $offset];
    }

    public function stats(): JsonResponse
    {
        return response()->json(['ok' => true, 'stats' => AdminService::stats()]);
    }

    public function users(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request, 50, 200);

        return response()->json(['ok' => true, 'users' => AdminService::listUsers($limit, $offset)]);
    }

    public function rooms(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request, 50, 200);

        return response()->json(['ok' => true, 'rooms' => AdminService::listRooms($limit, $offset)]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request, 100, 500);
        $logs = array_map(
            fn (AuditLog $log) => MasPresenter::auditLog($log),
            AdminService::listAuditLogs($limit, $offset),
        );

        return response()->json(['ok' => true, 'logs' => $logs]);
    }

    public function toggleUserActive(Request $request, int $userId): JsonResponse
    {
        $admin = $request->attributes->get('mas_user');
        $isActive = AdminService::toggleUserActive(
            $userId,
            $admin,
            $this->security->extractClientIp($request),
        );

        return response()->json([
            'ok' => true,
            'is_active' => $isActive,
            'message' => 'وضعیت کاربر به‌روزرسانی شد.',
        ]);
    }

    // ── مدیریت کاربران ────────────────────────────────────────
    public function updateUser(Request $request, int $userId): JsonResponse
    {
        $admin = $request->attributes->get('mas_user');
        $data = $request->validate([
            'account_name' => ['nullable', 'string', 'max:120'],
            'job' => ['nullable', 'string', 'max:120'],
            'age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
            'role' => ['nullable', 'in:user,admin'],
        ]);
        $user = AdminService::updateUser($userId, $data, $admin, $this->security->extractClientIp($request));

        return response()->json([
            'ok' => true,
            'message' => 'اطلاعات کاربر ذخیره شد.',
            'user' => [
                'id' => $user->id,
                'username' => $user->username,
                'account_name' => $user->account_name,
                'job' => $user->job,
                'age' => $user->age,
                'role' => $user->role,
                'is_active' => $user->is_active,
            ],
        ]);
    }

    public function deleteUser(Request $request, int $userId): JsonResponse
    {
        $admin = $request->attributes->get('mas_user');
        AdminService::deleteUser($userId, $admin, $this->security->extractClientIp($request));

        return response()->json(['ok' => true, 'message' => 'کاربر و اتاق‌هایش حذف شد.']);
    }

    // ── مدیریت اتاق‌ها ────────────────────────────────────────
    public function updateRoom(Request $request, int $roomId): JsonResponse
    {
        $admin = $request->attributes->get('mas_user');
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:160'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'public_enabled' => ['nullable', 'boolean'],
            'room_mode' => ['nullable', 'string', 'max:32'],
        ]);
        $room = AdminService::updateRoom($roomId, $data, $admin, $this->security->extractClientIp($request));

        return response()->json(['ok' => true, 'message' => 'اتاق به‌روزرسانی شد.', 'room' => MasPresenter::roomSummary($room)]);
    }

    public function deleteRoom(Request $request, int $roomId): JsonResponse
    {
        $admin = $request->attributes->get('mas_user');
        AdminService::deleteRoom($roomId, $admin, $this->security->extractClientIp($request));

        return response()->json(['ok' => true, 'message' => 'اتاق حذف شد.']);
    }

    // ── مدیریت فایل‌ها ────────────────────────────────────────
    public function files(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request, 100, 500);

        return response()->json(['ok' => true, 'files' => AdminService::listFiles($limit, $offset)]);
    }

    public function deleteFile(Request $request, int $fileId): JsonResponse
    {
        $admin = $request->attributes->get('mas_user');
        AdminService::deleteFile($fileId, $admin, $this->security->extractClientIp($request));

        return response()->json(['ok' => true, 'message' => 'فایل حذف شد.']);
    }

    // ── پشتیبانی ──────────────────────────────────────────────
    public function tickets(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request, 100, 500);
        $status = (string) $request->query('status', '');

        return response()->json([
            'ok' => true,
            'tickets' => $this->support->listForAdmin($status, $limit, $offset),
            'unread' => $this->support->unreadCountForAdmin(),
        ]);
    }

    public function showTicket(int $ticketId): JsonResponse
    {
        return response()->json(['ok' => true, 'ticket' => $this->support->showForAdmin($ticketId)]);
    }

    public function replyTicket(Request $request, int $ticketId): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:5000']]);
        $admin = $request->attributes->get('mas_user');

        return response()->json([
            'ok' => true,
            'ticket' => $this->support->replyAsAdmin($ticketId, $admin, (string) $data['message']),
        ]);
    }

    public function ticketStatus(Request $request, int $ticketId): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:open,answered,closed']]);

        return response()->json([
            'ok' => true,
            'ticket' => $this->support->setStatus($ticketId, (string) $data['status']),
        ]);
    }
}
