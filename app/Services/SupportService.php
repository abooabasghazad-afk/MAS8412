<?php

namespace App\Services;

use App\Exceptions\NotFoundError;
use App\Exceptions\ValidationAppError;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Mas;
use App\Support\SiteConfig;

/** سیستم پشتیبانی تیکتی: کاربر تیکت می‌زند، مدیر پاسخ می‌دهد. */
class SupportService
{
    public function isEnabled(): bool
    {
        return SiteConfig::supportEnabled();
    }

    /** @return list<array<string, mixed>> */
    public function listForUser(int $userId): array
    {
        $tickets = SupportTicket::query()
            ->where('user_id', $userId)
            ->orderByDesc('last_message_at_ms')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return $tickets->map(fn (SupportTicket $t) => $this->present($t, false))->all();
    }

    /** @return array<string, mixed> */
    public function create(User $user, string $subject, string $message): array
    {
        if (! $this->isEnabled()) {
            throw new ValidationAppError('سیستم پشتیبانی در حال حاضر غیرفعال است.');
        }
        $subject = trim($subject);
        $message = trim($message);
        if ($message === '') {
            throw new ValidationAppError('پیام نمی‌تواند خالی باشد.');
        }
        $now = Mas::nowMs();
        $ticket = SupportTicket::create([
            'user_id' => $user->id,
            'subject' => mb_substr($subject !== '' ? $subject : mb_substr($message, 0, 60), 0, 200),
            'status' => 'open',
            'created_at_ms' => $now,
            'updated_at_ms' => $now,
            'last_message_at_ms' => $now,
        ]);
        SupportMessage::create([
            'ticket_id' => $ticket->id,
            'sender_id' => $user->id,
            'sender_role' => 'user',
            'message' => mb_substr($message, 0, 5000),
            'created_at_ms' => $now,
        ]);

        return $this->present($ticket->fresh(), true);
    }

    /** @return array<string, mixed> */
    public function showForUser(int $ticketId, int $userId): array
    {
        $ticket = SupportTicket::query()->where('id', $ticketId)->where('user_id', $userId)->first();
        if (! $ticket) {
            throw new NotFoundError('تیکت مورد نظر یافت نشد.');
        }

        return $this->present($ticket, true);
    }

    /** @return array<string, mixed> */
    public function replyAsUser(int $ticketId, User $user, string $message): array
    {
        $ticket = SupportTicket::query()->where('id', $ticketId)->where('user_id', $user->id)->first();
        if (! $ticket) {
            throw new NotFoundError('تیکت مورد نظر یافت نشد.');
        }
        $this->addMessage($ticket, $user, 'user', $message);
        $ticket->status = 'open';

        return $this->present($ticket, true);
    }

    /** @return list<array<string, mixed>> */
    public function listForAdmin(string $status = '', int $limit = 100, int $offset = 0): array
    {
        $query = SupportTicket::query()->with('user')->orderByDesc('last_message_at_ms')->orderByDesc('id');
        if (in_array($status, ['open', 'answered', 'closed'], true)) {
            $query->where('status', $status);
        }
        $tickets = $query->offset($offset)->limit($limit)->get();

        return $tickets->map(fn (SupportTicket $t) => $this->present($t, false))->all();
    }

    /** @return array<string, mixed> */
    public function showForAdmin(int $ticketId): array
    {
        $ticket = SupportTicket::query()->find($ticketId);
        if (! $ticket) {
            throw new NotFoundError('تیکت مورد نظر یافت نشد.');
        }

        return $this->present($ticket, true);
    }

    /** @return array<string, mixed> */
    public function replyAsAdmin(int $ticketId, User $admin, string $message): array
    {
        $ticket = SupportTicket::query()->find($ticketId);
        if (! $ticket) {
            throw new NotFoundError('تیکت مورد نظر یافت نشد.');
        }
        $this->addMessage($ticket, $admin, 'admin', $message);
        $ticket->status = 'answered';

        return $this->present($ticket, true);
    }

    /** @return array<string, mixed> */
    public function setStatus(int $ticketId, string $status): array
    {
        if (! in_array($status, ['open', 'answered', 'closed'], true)) {
            throw new ValidationAppError('وضعیت تیکت نامعتبر است.');
        }
        $ticket = SupportTicket::query()->find($ticketId);
        if (! $ticket) {
            throw new NotFoundError('تیکت مورد نظر یافت نشد.');
        }
        $ticket->status = $status;
        $ticket->updated_at_ms = Mas::nowMs();
        $ticket->save();

        return $this->present($ticket, true);
    }

    public function unreadCountForAdmin(): int
    {
        return SupportTicket::query()->where('status', 'open')->count();
    }

    private function addMessage(SupportTicket $ticket, User $sender, string $role, string $message): void
    {
        $message = trim($message);
        if ($message === '') {
            throw new ValidationAppError('پیام نمی‌تواند خالی باشد.');
        }
        $now = Mas::nowMs();
        SupportMessage::create([
            'ticket_id' => $ticket->id,
            'sender_id' => $sender->id,
            'sender_role' => $role,
            'message' => mb_substr($message, 0, 5000),
            'created_at_ms' => $now,
        ]);
        $ticket->last_message_at_ms = $now;
        $ticket->updated_at_ms = $now;
        $ticket->save();
    }

    /** @return array<string, mixed> */
    private function present(SupportTicket $ticket, bool $withMessages): array
    {
        $data = [
            'id' => $ticket->id,
            'user_id' => $ticket->user_id,
            'username' => $ticket->user?->username,
            'subject' => $ticket->subject,
            'status' => $ticket->status,
            'created_at_ms' => $ticket->created_at_ms,
            'updated_at_ms' => $ticket->updated_at_ms,
            'last_message_at_ms' => $ticket->last_message_at_ms,
        ];
        if ($withMessages) {
            $ticket->load(['messages.sender']);
            $data['messages'] = $ticket->messages->map(fn (SupportMessage $m) => [
                'id' => $m->id,
                'sender_id' => $m->sender_id,
                'sender_role' => $m->sender_role,
                'sender_username' => $m->sender?->username,
                'message' => $m->message,
                'created_at_ms' => $m->created_at_ms,
            ])->all();
        }

        return $data;
    }
}
