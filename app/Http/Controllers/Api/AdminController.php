<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ValidationAppError;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Presenters\MasPresenter;
use App\Services\AdminService;
use App\Services\QuotaService;
use App\Services\SecurityService;
use App\Services\SiteSettings;
use App\Services\SpreadsheetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** پنل مدیریت حرفه‌ای: آمار، نمودارها، کاربران، سهمیه‌ها، نشست‌ها، اتاق‌ها، لاگ‌ها و تنظیمات سایت. */
class AdminController extends Controller
{
    public function __construct(
        private readonly SecurityService $security,
        private readonly AdminService $adminService,
        private readonly SiteSettings $siteSettings,
        private readonly SpreadsheetService $spreadsheet,
    ) {
    }

    /** @return array{0: int, 1: int} (limit, offset) با همان کران‌های Query در FastAPI */
    private function pagination(Request $request, int $defaultLimit, int $maxLimit): array
    {
        $limit = (int) $request->query('limit', $defaultLimit);
        $offset = (int) $request->query('offset', 0);
        if ($request->query->has('page') && ! $request->query->has('offset')) {
            $page = max(1, (int) $request->query('page', 1));
            $offset = ($page - 1) * max(1, $limit);
        }
        if ($limit < 1 || $limit > $maxLimit || $offset < 0) {
            throw new ValidationAppError('پارامترهای صفحه‌بندی نامعتبر است.');
        }

        return [$limit, $offset];
    }

    private function admin(Request $request): \App\Models\User
    {
        return $request->attributes->get('mas_user');
    }

    private function ip(Request $request): string
    {
        return $this->security->extractClientIp($request);
    }

    public function stats(): JsonResponse
    {
        return response()->json(['ok' => true, 'stats' => AdminService::stats()]);
    }

    public function analytics(Request $request): JsonResponse
    {
        $days = (int) $request->query('days', 14);
        $tz = (string) $request->query('timezone', $this->admin($request)->timezone ?: 'UTC');

        return response()->json([
            'ok' => true,
            'analytics' => $this->adminService->analytics($days, $tz),
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request, 50, 200);
        $result = $this->adminService->searchUsers(
            limit: $limit,
            offset: $offset,
            q: $request->query('q'),
            role: $request->query('role'),
            status: $request->query('status'),
            sort: (string) $request->query('sort', 'newest'),
        );

        return response()->json([
            'ok' => true,
            'users' => $result['items'],
            'total' => $result['total'],
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:32'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
            'account_name' => ['nullable', 'string', 'max:120'],
            'job' => ['nullable', 'string', 'max:120'],
            'age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'role' => ['nullable', 'in:user,admin'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'calendar' => ['nullable', 'in:jalali,gregorian,hijri'],
            'locale' => ['nullable', 'in:fa,en,ar'],
            'max_rooms_override' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_storage_mb_override' => ['nullable', 'integer', 'min:1', 'max:1048576'],
            'max_room_capacity_override' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $user = $this->adminService->createUser($data, $this->admin($request), $this->ip($request));

        return response()->json(['ok' => true, 'user' => $user], 201);
    }

    public function showUser(int $userId): JsonResponse
    {
        return response()->json(['ok' => true, ...$this->adminService->userDetail($userId)]);
    }

    public function updateUser(Request $request, int $userId): JsonResponse
    {
        $data = $request->validate([
            'account_name' => ['nullable', 'string', 'max:120'],
            'job' => ['nullable', 'string', 'max:120'],
            'age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'role' => ['nullable', 'in:user,admin'],
            'is_active' => ['nullable', 'boolean'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'calendar' => ['nullable', 'in:jalali,gregorian,hijri'],
            'locale' => ['nullable', 'in:fa,en,ar'],
            'max_rooms_override' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_storage_mb_override' => ['nullable', 'integer', 'min:1', 'max:1048576'],
            'max_room_capacity_override' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $user = $this->adminService->updateUser($userId, $data, $this->admin($request), $this->ip($request));

        return response()->json(['ok' => true, 'user' => $user, 'is_active' => $user['is_active']]);
    }

    public function destroyUser(Request $request, int $userId): JsonResponse
    {
        $this->adminService->deleteUser($userId, $this->admin($request), $this->ip($request));

        return response()->json(['ok' => true, 'message' => 'کاربر و تمام اتاق‌های او حذف شد.']);
    }

    public function resetUserPassword(Request $request, int $userId): JsonResponse
    {
        $data = $request->validate([
            'new_password' => ['nullable', 'string', 'min:8', 'max:128'],
        ]);
        $result = $this->adminService->resetUserPassword(
            $userId,
            $data['new_password'] ?? null,
            $this->admin($request),
            $this->ip($request),
        );

        return response()->json(['ok' => true, ...$result]);
    }

    public function unlockUser(Request $request, int $userId): JsonResponse
    {
        $user = $this->adminService->unlockUser($userId, $this->admin($request), $this->ip($request));

        return response()->json(['ok' => true, 'user' => $user]);
    }

    public function userSessions(int $userId): JsonResponse
    {
        return response()->json(['ok' => true, 'sessions' => $this->adminService->listUserSessions($userId)]);
    }

    public function revokeUserSession(Request $request, int $userId, int $sessionId): JsonResponse
    {
        $this->adminService->revokeSession($userId, $sessionId, $this->admin($request), $this->ip($request));

        return response()->json(['ok' => true]);
    }

    public function revokeAllUserSessions(Request $request, int $userId): JsonResponse
    {
        $count = $this->adminService->revokeAllUserSessions($userId, $this->admin($request), $this->ip($request));

        return response()->json(['ok' => true, 'revoked_count' => $count]);
    }

    public function rooms(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request, 50, 200);
        $running = $request->query('running');
        $public = $request->query('public_enabled');
        $result = $this->adminService->searchRooms(
            limit: $limit,
            offset: $offset,
            q: $request->query('q'),
            mode: $request->query('mode'),
            running: $running !== null && $running !== '' ? filter_var($running, FILTER_VALIDATE_BOOL) : null,
            publicEnabled: $public !== null && $public !== '' ? filter_var($public, FILTER_VALIDATE_BOOL) : null,
        );

        return response()->json([
            'ok' => true,
            'rooms' => $result['items'],
            'total' => $result['total'],
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    public function stopRoom(Request $request, int $roomId): JsonResponse
    {
        $room = $this->adminService->stopRoom($roomId, $this->admin($request), $this->ip($request));

        return response()->json(['ok' => true, 'room' => $room]);
    }

    public function toggleRoomPublic(Request $request, int $roomId): JsonResponse
    {
        $enabled = $request->has('public_enabled')
            ? filter_var($request->input('public_enabled'), FILTER_VALIDATE_BOOL)
            : ! (bool) \App\Models\Room::query()->where('id', $roomId)->value('public_enabled');
        $room = $this->adminService->setRoomPublic($roomId, $enabled, $this->admin($request), $this->ip($request));

        return response()->json(['ok' => true, 'room' => $room]);
    }

    public function destroyRoom(Request $request, int $roomId): JsonResponse
    {
        $this->adminService->deleteRoom($roomId, $this->admin($request), $this->ip($request));

        return response()->json(['ok' => true, 'message' => 'اتاق توسط مدیر حذف شد.']);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request, 100, 500);
        $result = $this->adminService->searchAuditLogs(
            limit: $limit,
            offset: $offset,
            action: $request->query('action'),
            severity: $request->query('severity'),
            actor: $request->query('actor'),
            targetType: $request->query('target_type'),
            fromMs: $request->query('from_ms') !== null ? (int) $request->query('from_ms') : null,
            toMs: $request->query('to_ms') !== null ? (int) $request->query('to_ms') : null,
            q: $request->query('q'),
        );
        $logs = array_map(
            fn (AuditLog $log) => MasPresenter::auditLog($log),
            $result['items'],
        );

        return response()->json([
            'ok' => true,
            'logs' => $logs,
            'total' => $result['total'],
            'actions' => $result['actions'],
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    public function exportAuditLogs(Request $request, QuotaService $quotas): Response
    {
        $result = $this->adminService->searchAuditLogs(
            limit: 5000,
            offset: 0,
            action: $request->query('action'),
            severity: $request->query('severity'),
            actor: $request->query('actor'),
            targetType: $request->query('target_type'),
            fromMs: $request->query('from_ms') !== null ? (int) $request->query('from_ms') : null,
            toMs: $request->query('to_ms') !== null ? (int) $request->query('to_ms') : null,
            q: $request->query('q'),
        );
        $rows = [['ID', 'Time (UTC)', 'Actor', 'Action', 'Severity', 'Target Type', 'Target ID', 'IP', 'Detail']];
        foreach ($result['items'] as $log) {
            $rows[] = [
                $log->id,
                gmdate('Y-m-d H:i:s', intdiv((int) $log->created_at_ms, 1000)),
                $log->actor_username,
                $log->action,
                $log->severity,
                $log->target_type,
                $log->target_id,
                $log->ip,
                is_string($log->detail) ? $log->detail : json_encode($log->detail, JSON_UNESCAPED_UNICODE),
            ];
        }

        return new Response($this->spreadsheet->buildCsv($rows), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="mas-audit-logs.csv"',
        ]);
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

    public function getSettings(): JsonResponse
    {
        return response()->json(['ok' => true, 'settings' => $this->siteSettings->adminPayload()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $payload = $this->siteSettings->update(
            $request->all(),
            $this->admin($request),
            $this->ip($request),
        );

        return response()->json(['ok' => true, 'settings' => $payload]);
    }
}
