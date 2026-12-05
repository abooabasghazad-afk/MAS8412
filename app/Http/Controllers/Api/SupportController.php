<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\NotFoundError;
use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Models\User;
use App\Support\Mas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Exceptions\ValidationAppError;

class SupportController extends Controller
{
    public function myMessages(Request $request): JsonResponse
    {
        return $this->messages($request->attributes->get('mas_user')->id);
    }

    public function sendMyMessage(Request $request): JsonResponse
    {
        $user = $request->attributes->get('mas_user');

        return $this->send($request, $user->id, $user->id);
    }

    public function conversations(): JsonResponse
    {
        $users = User::query()->whereIn('id', SupportMessage::query()->select('user_id'))
            ->orderBy('username')->get(['id', 'username', 'account_name']);

        return response()->json(['ok' => true, 'users' => $users]);
    }

    public function adminMessages(int $userId): JsonResponse
    {
        $this->ensureUser($userId);

        return $this->messages($userId);
    }

    public function adminSend(Request $request, int $userId): JsonResponse
    {
        $this->ensureUser($userId);

        return $this->send($request, $userId, $request->attributes->get('mas_user')->id);
    }

    private function ensureUser(int $userId): void
    {
        if (! User::query()->whereKey($userId)->exists()) {
            throw new NotFoundError('کاربر یافت نشد.');
        }
    }

    private function messages(int $userId): JsonResponse
    {
        $messages = SupportMessage::query()->where('user_id', $userId)
            ->orderByDesc('id')->limit(200)->get(['id', 'sender_id', 'body', 'created_at_ms'])->reverse()->values();

        return response()->json(['ok' => true, 'messages' => $messages]);
    }

    private function send(Request $request, int $userId, int $senderId): JsonResponse
    {
        $input = $request->input('body');
        $body = is_string($input) ? trim($input) : ''; 
        if (Validator::make(['body' => $body], ['body' => ['required', 'string', 'max:4000']])->fails()) {
            throw new ValidationAppError('متن پیام باید بین ۱ تا ۴۰۰۰ نویسه باشد.');
        }
        $message = SupportMessage::create([
            'user_id' => $userId,
            'sender_id' => $senderId,
            'body' => $body,
            'created_at_ms' => Mas::nowMs(),
        ]);

        return response()->json(['ok' => true, 'message' => $message]);
    }
}
