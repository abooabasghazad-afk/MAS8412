<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BootstrapController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\Api\RealtimeController;
use App\Http\Controllers\Api\RecordingController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\RoomEngagementController;
use App\Http\Controllers\Api\ScreenShareController;
use App\Http\Controllers\Api\SpeakerAccessController;
use App\Http\Controllers\Api\SpeakerController;
use App\Http\Controllers\Api\SpeakerSpreadsheetController;
use App\Http\Controllers\Api\SupportController;
use App\Http\Controllers\Api\TimerController;
use App\Http\Controllers\Api\UserSettingsController;
use App\Services\RoomEngagementService;
use App\Services\RoomService;
use App\Services\ScreenShareService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| MAS API Routes — تمام ۵۵ endpoint نسخهٔ اولیه + قابلیت‌های نسخهٔ ۲
| (حالت‌های اتاق، WebRTC، اکسل، چندزبانه، تنظیمات حرفه‌ای، پشتیبانی و مدیریت)
|--------------------------------------------------------------------------
*/

Route::get('/bootstrap', [BootstrapController::class, 'show']);
Route::get('/realtime/ice-servers', [RealtimeController::class, 'iceServers']);
Route::get('/realtime/public/{token}/ticket', [RealtimeController::class, 'publicTicket'])
    ->where('token', '[A-Za-z0-9_-]+');

// وب‌هوک داخلی سرور WebSocket (محافظت‌شده با امضای HMAC بدنه؛ مستثنی از CSRF و محدودکنندهٔ عمومی)
Route::post('/internal/realtime/verify-share', [RealtimeController::class, 'internalVerifyShare']);
Route::post('/internal/realtime/publisher-disconnected', [RealtimeController::class, 'internalPublisherDisconnected']);

// ── احراز هویت ────────────────────────────────────────────────────────────
Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/recover-password', [AuthController::class, 'recoverPassword']);

    Route::middleware('mas.auth')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/profile', [AuthController::class, 'profile']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);
        Route::post('/recovery-code', [AuthController::class, 'recoveryCode']);
    });
});

// ── تنظیمات حرفه‌ای کاربر، نشست‌ها، بلیت لحظه‌ای و چت پشتیبانی ────────────
Route::middleware('mas.auth')->group(function (): void {
    Route::get('/settings', [UserSettingsController::class, 'show']);
    Route::patch('/settings', [UserSettingsController::class, 'update']);
    Route::put('/settings', [UserSettingsController::class, 'update']);
    Route::get('/settings/sessions', [UserSettingsController::class, 'sessions']);
    Route::delete('/settings/sessions/{sessionId}', [UserSettingsController::class, 'revokeSession'])->whereNumber('sessionId');
    Route::delete('/settings/sessions', [UserSettingsController::class, 'revokeOtherSessions']);
    Route::delete('/account', [UserSettingsController::class, 'deleteAccount']);

    Route::get('/realtime/ticket', [RealtimeController::class, 'userTicket']);

    Route::get('/support/unread', [SupportController::class, 'unread']);
    Route::get('/support/threads', [SupportController::class, 'index']);
    Route::post('/support/threads', [SupportController::class, 'store']);
    Route::get('/support/threads/{threadId}', [SupportController::class, 'show'])->whereNumber('threadId');
    Route::post('/support/threads/{threadId}/messages', [SupportController::class, 'reply'])->whereNumber('threadId');
    Route::patch('/support/threads/{threadId}', [SupportController::class, 'updateStatus'])->whereNumber('threadId');
});

// ── اتاق‌ها، فایل‌ها، سخنران‌ها، تایمر و ضبط (مالک) ──────────────────────
Route::middleware('mas.auth')->prefix('rooms')->group(function (): void {
    Route::get('/', [RoomController::class, 'index']);
    Route::post('/', [RoomController::class, 'store']);
    Route::get('/{roomId}', [RoomController::class, 'show'])->whereNumber('roomId');
    Route::put('/{roomId}', [RoomController::class, 'update'])->whereNumber('roomId');
    Route::delete('/{roomId}', [RoomController::class, 'destroy'])->whereNumber('roomId');
    Route::post('/{roomId}/rotate-public-token', [RoomController::class, 'rotatePublicToken']);
    Route::get('/{roomId}/qr', [RoomController::class, 'qr']);

    Route::post('/{roomId}/files', [RoomController::class, 'uploadFile']);
    Route::post('/{roomId}/files/{fileId}/review', [RoomController::class, 'reviewFile']);
    Route::delete('/{roomId}/files/{fileId}', [RoomController::class, 'deleteFile']);
    Route::get('/{roomId}/files/{fileId}/download', [RoomController::class, 'download']);
    Route::get('/{roomId}/files/{fileId}/play', [RoomController::class, 'play']);
    Route::get('/{roomId}/report/pdf', [RoomController::class, 'reportPdf']);
    Route::post('/{roomId}/reactions/toggle', [RoomController::class, 'toggleReactions']);

    // اکسل: خروجی، قالب نمونه و ورود با پیش‌نمایش/ثبت (پیش از speakers/{speakerId})
    Route::get('/{roomId}/speakers/export', [SpeakerSpreadsheetController::class, 'export']);
    Route::get('/{roomId}/speakers/import-template', [SpeakerSpreadsheetController::class, 'template']);
    Route::post('/{roomId}/speakers/import', [SpeakerSpreadsheetController::class, 'import']);

    Route::post('/{roomId}/speakers', [SpeakerController::class, 'store']);
    Route::put('/{roomId}/speakers/{speakerId}', [SpeakerController::class, 'update'])->whereNumber('speakerId');
    Route::delete('/{roomId}/speakers/{speakerId}', [SpeakerController::class, 'destroy'])->whereNumber('speakerId');
    Route::post('/{roomId}/speakers/reorder', [SpeakerController::class, 'reorder']);
    Route::post('/{roomId}/speakers/{speakerId}/rotate-code', [SpeakerController::class, 'rotateCode']);
    Route::post('/{roomId}/speakers/{speakerId}/unfreeze', [SpeakerController::class, 'unfreeze']);
    Route::post('/{roomId}/reset-all', [SpeakerController::class, 'resetAll']);

    Route::get('/{roomId}/timer/state', [TimerController::class, 'state']);
    Route::post('/{roomId}/timer/action', [TimerController::class, 'action']);

    // اشتراک صفحه‌نمایش WebRTC
    Route::get('/{roomId}/screen-share', [ScreenShareController::class, 'ownerStatus']);
    Route::post('/{roomId}/screen-share/start', [ScreenShareController::class, 'ownerStart']);
    Route::post('/{roomId}/screen-share/stop', [ScreenShareController::class, 'ownerStop']);

    // صف بالا بردن دست و یادداشت‌های جلسه
    Route::get('/{roomId}/hands', [RoomEngagementController::class, 'hands']);
    Route::post('/{roomId}/hands/{handId}/resolve', [RoomEngagementController::class, 'resolveHand'])->whereNumber('handId');
    Route::get('/{roomId}/notes', [RoomEngagementController::class, 'notes']);
    Route::post('/{roomId}/notes', [RoomEngagementController::class, 'createNote']);
    Route::patch('/{roomId}/notes/{noteId}', [RoomEngagementController::class, 'updateNote'])->whereNumber('noteId');
    Route::delete('/{roomId}/notes/{noteId}', [RoomEngagementController::class, 'deleteNote'])->whereNumber('noteId');

    Route::post('/{roomId}/recording/start', [RecordingController::class, 'start']);
    Route::get('/{roomId}/recording/status', [RecordingController::class, 'status']);
    Route::post('/{roomId}/recording/chunk', [RecordingController::class, 'chunk']);
    Route::post('/{roomId}/recording/finish', [RecordingController::class, 'finish']);
});

// ── نمای عمومی تماشاگران ─────────────────────────────────────────────────
Route::prefix('public/{token}')->where(['token' => '[A-Za-z0-9_-]+'])->group(function (): void {
    Route::get('/state', [PublicController::class, 'state']);
    Route::get('/files/{fileId}', [PublicController::class, 'file']);
    Route::get('/qr', [PublicController::class, 'qr']);
    Route::post('/reactions', [PublicController::class, 'sendReaction']);
    Route::get('/reactions', [PublicController::class, 'recentReactions']);
    Route::get('/report/pdf', [PublicController::class, 'reportPdf']);

    Route::get('/hands', [RoomEngagementController::class, 'publicHands']);
    Route::post('/hands', [RoomEngagementController::class, 'raiseGuestHand']);
    Route::post('/hands/{handId}/cancel', [RoomEngagementController::class, 'cancelGuestHand'])->whereNumber('handId');
    Route::get('/screen-share', function (string $token, RoomService $rooms, ScreenShareService $screenShare) {
        $room = $rooms->getRoomByPublicToken($token);

        return response()->json(['ok' => true, 'screen_share' => $screenShare->status($room)]);
    });

    // ── دستگاه سخنران (ورود با کد ۴کاراکتری) ──
    Route::post('/speaker/enter', [SpeakerAccessController::class, 'enter']);
    Route::middleware('mas.speaker')->prefix('speaker')->group(function (): void {
        Route::post('/heartbeat', [SpeakerAccessController::class, 'heartbeat']);
        Route::post('/leave', [SpeakerAccessController::class, 'leave']);
        Route::post('/recording/start', [SpeakerAccessController::class, 'recordingStart']);
        Route::post('/recording/chunk', [SpeakerAccessController::class, 'recordingChunk']);
        Route::post('/recording/finish', [SpeakerAccessController::class, 'recordingFinish']);
        Route::post('/files', [SpeakerAccessController::class, 'uploadFile']);

        Route::get('/realtime-ticket', [RealtimeController::class, 'speakerTicket']);
        Route::get('/screen-share', [ScreenShareController::class, 'speakerStatus']);
        Route::post('/screen-share/start', [ScreenShareController::class, 'speakerStart']);
        Route::post('/screen-share/stop', [ScreenShareController::class, 'speakerStop']);
        Route::post('/hand', [RoomEngagementController::class, 'setSpeakerHand']);
        Route::get('/notes', function (Request $request, RoomEngagementService $engagement) {
            return response()->json([
                'ok' => true,
                'notes' => $engagement->listNotes($request->attributes->get('mas_room'), public: true),
            ]);
        });
        Route::post('/notes', [RoomEngagementController::class, 'createSpeakerNote']);
    });
});

// ── پنل مدیریت حرفه‌ای ───────────────────────────────────────────────────
Route::middleware(['mas.auth', 'mas.admin'])->prefix('admin')->group(function (): void {
    Route::get('/stats', [AdminController::class, 'stats']);
    Route::get('/analytics', [AdminController::class, 'analytics']);

    Route::get('/users', [AdminController::class, 'users']);
    Route::post('/users', [AdminController::class, 'storeUser']);
    Route::get('/users/{userId}', [AdminController::class, 'showUser'])->whereNumber('userId');
    Route::patch('/users/{userId}', [AdminController::class, 'updateUser'])->whereNumber('userId');
    Route::put('/users/{userId}', [AdminController::class, 'updateUser'])->whereNumber('userId');
    Route::delete('/users/{userId}', [AdminController::class, 'destroyUser'])->whereNumber('userId');
    Route::post('/users/{userId}/toggle-active', [AdminController::class, 'toggleUserActive'])->whereNumber('userId');
    Route::patch('/users/{userId}/toggle-active', [AdminController::class, 'toggleUserActive'])->whereNumber('userId');
    Route::post('/users/{userId}/reset-password', [AdminController::class, 'resetUserPassword'])->whereNumber('userId');
    Route::post('/users/{userId}/unlock', [AdminController::class, 'unlockUser'])->whereNumber('userId');
    Route::get('/users/{userId}/sessions', [AdminController::class, 'userSessions'])->whereNumber('userId');
    Route::delete('/users/{userId}/sessions', [AdminController::class, 'revokeAllUserSessions'])->whereNumber('userId');
    Route::delete('/users/{userId}/sessions/{sessionId}', [AdminController::class, 'revokeUserSession'])->whereNumber(['userId', 'sessionId']);

    Route::get('/rooms', [AdminController::class, 'rooms']);
    Route::post('/rooms/{roomId}/stop', [AdminController::class, 'stopRoom'])->whereNumber('roomId');
    Route::patch('/rooms/{roomId}/public', [AdminController::class, 'toggleRoomPublic'])->whereNumber('roomId');
    Route::delete('/rooms/{roomId}', [AdminController::class, 'destroyRoom'])->whereNumber('roomId');

    Route::get('/audit-logs/export', [AdminController::class, 'exportAuditLogs']);
    Route::get('/audit-logs', [AdminController::class, 'auditLogs']);

    Route::get('/site-settings', [AdminController::class, 'getSettings']);
    Route::patch('/site-settings', [AdminController::class, 'updateSettings']);
    Route::put('/site-settings', [AdminController::class, 'updateSettings']);

    Route::get('/support/threads', [SupportController::class, 'adminIndex']);
    Route::get('/support/threads/{threadId}', [SupportController::class, 'adminShow'])->whereNumber('threadId');
    Route::post('/support/threads/{threadId}/messages', [SupportController::class, 'adminReply'])->whereNumber('threadId');
    Route::patch('/support/threads/{threadId}', [SupportController::class, 'adminUpdateStatus'])->whereNumber('threadId');
});
