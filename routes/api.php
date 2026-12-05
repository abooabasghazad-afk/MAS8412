<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\Api\PublicInteractionController;
use App\Http\Controllers\Api\RecordingController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\RoomModeController;
use App\Http\Controllers\Api\SiteMetaController;
use App\Http\Controllers\Api\SiteSettingsController;
use App\Http\Controllers\Api\SpeakerAccessController;
use App\Http\Controllers\Api\SpeakerController;
use App\Http\Controllers\Api\SpeakerExcelController;
use App\Http\Controllers\Api\SupportController;
use App\Http\Controllers\Api\TimerController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| MAS API Routes — دقیقاً همان ۵۵ endpoint نسخهٔ FastAPI
|--------------------------------------------------------------------------
*/

// ── اطلاعات عمومی سایت ─────────────────────────────────────────────────────
Route::get('/site/meta', [SiteMetaController::class, 'show']);

// ── پشتیبانی (کاربر واردشده) ──────────────────────────────────────────────
Route::middleware('mas.auth')->prefix('support')->group(function (): void {
    Route::get('/', [SupportController::class, 'index']);
    Route::post('/', [SupportController::class, 'store']);
    Route::get('/{ticketId}', [SupportController::class, 'show']);
    Route::post('/{ticketId}/reply', [SupportController::class, 'reply']);
    Route::post('/{ticketId}/close', [SupportController::class, 'close']);
});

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
        Route::post('/settings', [AuthController::class, 'settings']);
        Route::post('/recovery-code', [AuthController::class, 'recoveryCode']);
    });
});

// ── اتاق‌ها، فایل‌ها، سخنران‌ها، تایمر و ضبط (مالک) ──────────────────────
Route::middleware('mas.auth')->prefix('rooms')->group(function (): void {
    Route::get('/', [RoomController::class, 'index']);
    Route::post('/', [RoomController::class, 'store']);
    Route::get('/{roomId}', [RoomController::class, 'show']);
    Route::put('/{roomId}', [RoomController::class, 'update']);
    Route::delete('/{roomId}', [RoomController::class, 'destroy']);
    Route::post('/{roomId}/rotate-public-token', [RoomController::class, 'rotatePublicToken']);
    Route::get('/{roomId}/qr', [RoomController::class, 'qr']);

    Route::post('/{roomId}/files', [RoomController::class, 'uploadFile']);
    Route::post('/{roomId}/files/{fileId}/review', [RoomController::class, 'reviewFile']);
    Route::delete('/{roomId}/files/{fileId}', [RoomController::class, 'deleteFile']);
    Route::get('/{roomId}/files/{fileId}/download', [RoomController::class, 'download']);
    Route::get('/{roomId}/files/{fileId}/play', [RoomController::class, 'play']);
    Route::get('/{roomId}/report/pdf', [RoomController::class, 'reportPdf']);
    Route::post('/{roomId}/reactions/toggle', [RoomController::class, 'toggleReactions']);

    // ── حالت‌های اتاق ──
    Route::get('/{roomId}/votes', [RoomModeController::class, 'votes']);
    Route::post('/{roomId}/votes/reset', [RoomModeController::class, 'resetVotes']);
    Route::get('/{roomId}/questions', [RoomModeController::class, 'questions']);
    Route::post('/{roomId}/questions/{questionId}/status', [RoomModeController::class, 'updateQuestionAsk']);
    Route::delete('/{roomId}/questions/{questionId}', [RoomModeController::class, 'destroyQuestion']);
    Route::get('/{roomId}/attendance', [RoomModeController::class, 'attendance']);

    // ── اشتراک صفحه ──
    Route::get('/{roomId}/screen-share', [RoomModeController::class, 'screenShareStatus']);
    Route::post('/{roomId}/screen-share/start', [RoomModeController::class, 'screenShareStart']);
    Route::post('/{roomId}/screen-share/stop', [RoomModeController::class, 'screenShareStop']);
    Route::get('/{roomId}/screen-share/signals', [RoomModeController::class, 'screenShareSignals']);
    Route::post('/{roomId}/screen-share/signals', [RoomModeController::class, 'screenShareSendSignal']);

    // ── اکسل سخنرانان ──
    Route::get('/speakers/template', [SpeakerExcelController::class, 'downloadTemplate']);
    Route::get('/{roomId}/speakers/export', [SpeakerExcelController::class, 'export']);
    Route::post('/{roomId}/speakers/import/preview', [SpeakerExcelController::class, 'preview']);
    Route::post('/{roomId}/speakers/import', [SpeakerExcelController::class, 'import']);

    Route::post('/{roomId}/speakers', [SpeakerController::class, 'store']);
    Route::put('/{roomId}/speakers/{speakerId}', [SpeakerController::class, 'update']);
    Route::delete('/{roomId}/speakers/{speakerId}', [SpeakerController::class, 'destroy']);
    Route::post('/{roomId}/speakers/reorder', [SpeakerController::class, 'reorder']);
    Route::post('/{roomId}/speakers/{speakerId}/rotate-code', [SpeakerController::class, 'rotateCode']);
    Route::post('/{roomId}/speakers/{speakerId}/unfreeze', [SpeakerController::class, 'unfreeze']);
    Route::post('/{roomId}/reset-all', [SpeakerController::class, 'resetAll']);

    Route::get('/{roomId}/timer/state', [TimerController::class, 'state']);
    Route::post('/{roomId}/timer/action', [TimerController::class, 'action']);

    Route::post('/{roomId}/recording/start', [RecordingController::class, 'start']);
    Route::get('/{roomId}/recording/status', [RecordingController::class, 'status']);
    Route::post('/{roomId}/recording/chunk', [RecordingController::class, 'chunk']);
    Route::post('/{roomId}/recording/finish', [RecordingController::class, 'finish']);
});

// ── نمای عمومی تماشاگران ─────────────────────────────────────────────────
Route::prefix('public/{token}')->group(function (): void {
    Route::get('/state', [PublicController::class, 'state']);
    Route::get('/files/{fileId}', [PublicController::class, 'file']);
    Route::get('/qr', [PublicController::class, 'qr']);
    Route::post('/reactions', [PublicController::class, 'sendReaction']);
    Route::get('/reactions', [PublicController::class, 'recentReactions']);
    Route::get('/report/pdf', [PublicController::class, 'reportPdf']);

    // ── تعامل تماشاگران ──
    Route::get('/votes', [PublicInteractionController::class, 'votes']);
    Route::post('/votes', [PublicInteractionController::class, 'vote']);
    Route::get('/questions', [PublicInteractionController::class, 'questions']);
    Route::post('/questions', [PublicInteractionController::class, 'askQuestion']);
    Route::post('/attendance', [PublicInteractionController::class, 'attendance']);
    Route::get('/screen-share', [PublicInteractionController::class, 'screenShare']);
    Route::get('/screen-share/signals', [PublicInteractionController::class, 'screenShareSignals']);
    Route::post('/screen-share/signals', [PublicInteractionController::class, 'sendSignal']);

    // ── دستگاه سخنران (ورود با کد ۴کاراکتری) ──
    Route::post('/speaker/enter', [SpeakerAccessController::class, 'enter']);
    Route::middleware('mas.speaker')->prefix('speaker')->group(function (): void {
        Route::post('/heartbeat', [SpeakerAccessController::class, 'heartbeat']);
        Route::post('/leave', [SpeakerAccessController::class, 'leave']);
        Route::post('/recording/start', [SpeakerAccessController::class, 'recordingStart']);
        Route::post('/recording/chunk', [SpeakerAccessController::class, 'recordingChunk']);
        Route::post('/recording/finish', [SpeakerAccessController::class, 'recordingFinish']);
        Route::post('/files', [SpeakerAccessController::class, 'uploadFile']);
        Route::post('/screen-share/start', [SpeakerAccessController::class, 'screenShareStart']);
        Route::post('/screen-share/stop', [SpeakerAccessController::class, 'screenShareStop']);
        Route::get('/screen-share/signals', [SpeakerAccessController::class, 'screenShareSignals']);
        Route::post('/screen-share/signals', [SpeakerAccessController::class, 'screenShareSendSignal']);
    });
});

// ── پنل مدیریت ───────────────────────────────────────────────────────────
Route::middleware(['mas.auth', 'mas.admin'])->prefix('admin')->group(function (): void {
    Route::get('/stats', [AdminController::class, 'stats']);
    Route::get('/users', [AdminController::class, 'users']);
    Route::post('/users/{userId}/toggle-active', [AdminController::class, 'toggleUserActive']);
    Route::get('/rooms', [AdminController::class, 'rooms']);
    Route::get('/audit-logs', [AdminController::class, 'auditLogs']);

    Route::put('/users/{userId}', [AdminController::class, 'updateUser']);
    Route::delete('/users/{userId}', [AdminController::class, 'deleteUser']);

    Route::put('/rooms/{roomId}', [AdminController::class, 'updateRoom']);
    Route::delete('/rooms/{roomId}', [AdminController::class, 'deleteRoom']);

    Route::get('/files', [AdminController::class, 'files']);
    Route::delete('/files/{fileId}', [AdminController::class, 'deleteFile']);

    Route::get('/tickets', [AdminController::class, 'tickets']);
    Route::get('/tickets/{ticketId}', [AdminController::class, 'showTicket']);
    Route::post('/tickets/{ticketId}/reply', [AdminController::class, 'replyTicket']);
    Route::post('/tickets/{ticketId}/status', [AdminController::class, 'ticketStatus']);

    Route::get('/site-settings', [SiteSettingsController::class, 'show']);
    Route::put('/site-settings', [SiteSettingsController::class, 'update']);
});
