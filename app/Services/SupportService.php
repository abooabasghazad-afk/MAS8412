<?php

namespace App\Services;

use App\Exceptions\ForbiddenError;
use App\Exceptions\NotFoundError;
use App\Exceptions\ValidationAppError;
use App\Models\SupportMessage;
use App\Models\SupportThread;
use App\Models\User;
use App\Support\Mas;
use Illuminate\Support\Facades\DB;

/**
 * چت پشتیبانی داخل سایت بین کاربران واردشده و مدیر کل.
 * با رویداد لحظه‌ای WebSocket کار می‌کند و در نبود آن، پولینگ سبک HTTP جایگزین است.
 */
class SupportService
{
    public const CATEGORIES = ['general', 'technical', 'account', 'bug', 'feature'];

    public const PRIORITIES = ['low', 'normal', 'high'];

    public const STATUSES = ['open', 'answered', 'closed'];

    public function __construct(
        private readonly SiteSettings $siteSettings,
        private readonly RealtimeService $realtime,
    ) {
    }

    private function assertEnabled(): void
    {
        if (! $this->siteSettings->supportEnabled()) {
            throw new ForbiddenError('بخش پشتیبانی موقتاً توسط مدیر سایت غیرفعال شده است.');
        }
    }

    public function welcomeMessage(string $locale = 'fa'): string
    {
        $custom = (string) $this->siteSettings->get('support_welcome_message', '');
        if ($custom !== '') {
            return $custom;
        }

        return match (Mas::normalizeLocale($locale)) {
            'en' => 'Hello! How can we help you today? Send your message and our admin team will reply here.',
            'ar' => 'مرحباً! كيف يمكننا مساعدتك اليوم؟ أرسل رسالتك وسيرد عليك فريق الإدارة هنا.',
            default => 'سلام! چطور می‌توانیم کمکتان کنیم؟ پیام خود را بنویسید؛ مدیر سایت از همین‌جا پاسخ می‌دهد.',
        };
    }

    public function unreadSummary(User $user): array
    {
        if ($user->role === 'admin') {
            $open = SupportThread::query()->whereIn('status', ['open', 'answered'])->count();
            $unread = (int) SupportThread::query()->sum('admin_unread_count');

            return [
                'enabled' => $this->siteSettings->supportEnabled(),
                'unread_count' => $unread,
                'open_threads' => $open,
                'is_admin' => true,
            ];
        }

        $threads = SupportThread::query()->where('user_id', $user->id);

        return [
            'enabled' => $this->siteSettings->supportEnabled(),
            'unread_count' => (int) (clone $threads)->sum('user_unread_count'),
            'open_threads' => (clone $threads)->whereIn('status', ['open', 'answered'])->count(),
            'is_admin' => false,
            'welcome_message' => $this->welcomeMessage((string) ($user->locale ?: 'fa')),
        ];
    }

    public function createThread(User $user, string $subject, string $message, string $category = 'general'): array
    {
        $this->assertEnabled();
        $this->checkMessageRateLimit($user);
        $locale = Mas::normalizeLocale((string) ($user->locale ?: 'fa'));
        $cleanSubject = mb_substr(Mas::normalizeText($subject, $locale), 0, 160);
        $cleanBody = $this->validateBody($message, $locale);
        if ($cleanSubject === '') {
            throw new ValidationAppError('موضوع گفتگو نمی‌تواند خالی باشد.');
        }
        if (! in_array($category, self::CATEGORIES, true)) {
            $category = 'general';
        }

        $openCount = SupportThread::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['open', 'answered'])
            ->count();
        if ($openCount >= 20) {
            throw new ValidationAppError('تعداد گفتگوهای باز شما به سقف مجاز رسیده است؛ لطفاً ابتدا برخی گفتگوها را ببندید.');
        }

        [$thread, $msg] = DB::transaction(function () use ($user, $cleanSubject, $cleanBody, $category) {
            $now = Mas::nowMs();
            $thread = SupportThread::create([
                'user_id' => $user->id,
                'subject' => $cleanSubject,
                'category' => $category,
                'priority' => 'normal',
                'status' => 'open',
                'user_unread_count' => 0,
                'admin_unread_count' => 1,
                'last_message_at_ms' => $now,
                'last_message_preview' => mb_substr($cleanBody, 0, 200),
                'closed_at_ms' => 0,
                'created_at_ms' => $now,
                'updated_at_ms' => $now,
                'version' => 1,
            ]);
            $msg = SupportMessage::create([
                'thread_id' => $thread->id,
                'sender_user_id' => $user->id,
                'sender_role' => 'user',
                'body' => $cleanBody,
                'created_at_ms' => $now,
                'read_at_ms' => 0,
            ]);
            if ($user->role === 'user') {
                $this->insertSystemNoticeIfNeeded($thread, $user);
            }

            return [$thread, $msg];
        });

        $thread->load('user');
        $this->publishMessage($thread, $msg);

        return [
            'thread' => $this->presentThread($thread),
            'message' => $this->presentMessage($msg),
        ];
    }

    private function insertSystemNoticeIfNeeded(SupportThread $thread, User $user): void
    {
        $hasAdminReply = SupportMessage::query()
            ->where('thread_id', $thread->id)->where('sender_role', 'admin')->exists();
        if (! $hasAdminReply) {
            $welcome = $this->welcomeMessage((string) ($user->locale ?: 'fa'));
            SupportMessage::create([
                'thread_id' => $thread->id,
                'sender_user_id' => null,
                'sender_role' => 'system',
                'body' => $welcome,
                'created_at_ms' => Mas::nowMs(),
                'read_at_ms' => Mas::nowMs(),
            ]);
        }
    }

    public function listUserThreads(User $user): array
    {
        $this->assertEnabled();
        $threads = SupportThread::query()
            ->where('user_id', $user->id)
            ->orderByDesc('updated_at_ms')
            ->limit(100)
            ->get();

        return $threads->map(fn (SupportThread $t) => $this->presentThread($t))->all();
    }

    public function getThreadForUser(User $user, int $threadId, bool $markRead = true): array
    {
        $this->assertEnabled();
        $thread = SupportThread::query()->where('id', $threadId)->where('user_id', $user->id)->first()
            ?? throw new NotFoundError('گفتگوی پشتیبانی یافت نشد.');

        return $this->threadWithMessages($thread, viewerIsAdmin: false, markRead: $markRead);
    }

    public function getThreadForAdmin(User $admin, int $threadId, bool $markRead = true): array
    {
        $this->assertEnabled();
        $thread = SupportThread::query()->with('user')->find($threadId)
            ?? throw new NotFoundError('گفتگوی پشتیبانی یافت نشد.');

        return $this->threadWithMessages($thread, viewerIsAdmin: true, markRead: $markRead);
    }

    private function threadWithMessages(SupportThread $thread, bool $viewerIsAdmin, bool $markRead): array
    {
        if ($markRead) {
            $now = Mas::nowMs();
            DB::transaction(function () use ($thread, $viewerIsAdmin, $now) {
                if ($viewerIsAdmin) {
                    SupportMessage::query()
                        ->where('thread_id', $thread->id)
                        ->where('sender_role', 'user')
                        ->where('read_at_ms', 0)
                        ->update(['read_at_ms' => $now]);
                    SupportThread::query()->where('id', $thread->id)->update(['admin_unread_count' => 0]);
                } else {
                    SupportMessage::query()
                        ->where('thread_id', $thread->id)
                        ->where('sender_role', 'admin')
                        ->where('read_at_ms', 0)
                        ->update(['read_at_ms' => $now]);
                    SupportThread::query()->where('id', $thread->id)->update(['user_unread_count' => 0]);
                }
            });
            $thread->refresh();
        }

        $messages = $thread->messages()->limit(500)->get();

        return [
            'thread' => $this->presentThread($thread),
            'messages' => $messages->map(fn (SupportMessage $m) => $this->presentMessage($m))->all(),
        ];
    }

    public function postUserMessage(User $user, int $threadId, string $body): array
    {
        $this->assertEnabled();
        $this->checkMessageRateLimit($user);
        $cleanBody = $this->validateBody($body, (string) ($user->locale ?: 'fa'));

        [$thread, $msg] = DB::transaction(function () use ($user, $threadId, $cleanBody) {
            $thread = SupportThread::query()->where('id', $threadId)->where('user_id', $user->id)->lockForUpdate()->first()
                ?? throw new NotFoundError('گفتگوی پشتیبانی یافت نشد.');
            $now = Mas::nowMs();
            $wasClosed = $thread->status === 'closed';
            $thread->status = 'open';
            $thread->closed_at_ms = 0;
            $thread->admin_unread_count += 1;
            $thread->last_message_at_ms = $now;
            $thread->last_message_preview = mb_substr($cleanBody, 0, 200);
            $thread->updated_at_ms = $now;
            $thread->version += 1;
            $thread->save();

            $msg = SupportMessage::create([
                'thread_id' => $thread->id,
                'sender_user_id' => $user->id,
                'sender_role' => 'user',
                'body' => $cleanBody,
                'created_at_ms' => $now,
                'read_at_ms' => 0,
            ]);
            if ($wasClosed) {
                SupportMessage::create([
                    'thread_id' => $thread->id,
                    'sender_user_id' => null,
                    'sender_role' => 'system',
                    'body' => '__event:reopened__',
                    'created_at_ms' => $now,
                    'read_at_ms' => $now,
                ]);
            }

            return [$thread, $msg];
        });

        $this->publishMessage($thread, $msg);

        return ['thread' => $this->presentThread($thread), 'message' => $this->presentMessage($msg)];
    }

    public function postAdminMessage(User $admin, int $threadId, string $body): array
    {
        $this->assertEnabled();
        $cleanBody = $this->validateBody($body, (string) ($admin->locale ?: 'fa'));

        [$thread, $msg] = DB::transaction(function () use ($admin, $threadId, $cleanBody) {
            $thread = SupportThread::query()->lockForUpdate()->find($threadId)
                ?? throw new NotFoundError('گفتگوی پشتیبانی یافت نشد.');
            $now = Mas::nowMs();
            $wasClosed = $thread->status === 'closed';
            $thread->status = 'answered';
            $thread->closed_at_ms = 0;
            $thread->assigned_admin_id ??= $admin->id;
            $thread->user_unread_count += 1;
            $thread->last_message_at_ms = $now;
            $thread->last_message_preview = mb_substr($cleanBody, 0, 200);
            $thread->updated_at_ms = $now;
            $thread->version += 1;
            $thread->save();

            if ($wasClosed) {
                SupportMessage::create([
                    'thread_id' => $thread->id,
                    'sender_user_id' => null,
                    'sender_role' => 'system',
                    'body' => '__event:reopened__',
                    'created_at_ms' => $now,
                    'read_at_ms' => $now,
                ]);
            }

            $msg = SupportMessage::create([
                'thread_id' => $thread->id,
                'sender_user_id' => $admin->id,
                'sender_role' => 'admin',
                'body' => $cleanBody,
                'created_at_ms' => $now,
                'read_at_ms' => 0,
            ]);

            return [$thread, $msg];
        });

        $this->publishMessage($thread, $msg);

        return ['thread' => $this->presentThread($thread), 'message' => $this->presentMessage($msg)];
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function listAdminThreads(
        ?string $status = null,
        ?string $category = null,
        ?string $search = null,
        int $limit = 50,
        int $offset = 0,
    ): array {
        $this->assertEnabled();
        $query = SupportThread::query()->with('user');
        if ($status !== null && $status !== '' && $status !== 'all') {
            if ($status === 'active') {
                $query->whereIn('status', ['open', 'answered']);
            } elseif (in_array($status, self::STATUSES, true)) {
                $query->where('status', $status);
            }
        }
        if ($category !== null && in_array($category, self::CATEGORIES, true)) {
            $query->where('category', $category);
        }
        if ($search !== null && trim($search) !== '') {
            $q = trim($search);
            $query->where(function ($w) use ($q) {
                $w->where('subject', 'like', '%'.$q.'%')
                    ->orWhere('last_message_preview', 'like', '%'.$q.'%')
                    ->orWhereHas('user', function ($u) use ($q) {
                        $u->where('username', 'like', '%'.$q.'%')
                            ->orWhere('account_name', 'like', '%'.$q.'%');
                    });
            });
        }
        $total = (clone $query)->count();
        $items = $query->orderByDesc('admin_unread_count')
            ->orderByDesc('updated_at_ms')
            ->offset($offset)->limit($limit)->get()
            ->map(fn (SupportThread $t) => $this->presentThread($t, forAdmin: true))
            ->all();

        return ['items' => $items, 'total' => $total];
    }

    public function updateThreadStatus(
        User $actor,
        int $threadId,
        ?string $status = null,
        ?string $priority = null,
        bool $isAdmin = false,
    ): array {
        $this->assertEnabled();
        $thread = SupportThread::query()
            ->when(! $isAdmin, fn ($q) => $q->where('user_id', $actor->id))
            ->lockForUpdate()->find($threadId)
            ?? throw new NotFoundError('گفتگوی پشتیبانی یافت نشد.');

        if ($status !== null) {
            if (! in_array($status, self::STATUSES, true)) {
                throw new ValidationAppError('وضعیت گفتگو نامعتبر است.');
            }
            if (! $isAdmin && $status === 'answered') {
                $status = 'open';
            }
            $thread->status = $status;
            $thread->closed_at_ms = $status === 'closed' ? Mas::nowMs() : 0;
        }
        if ($isAdmin && $priority !== null) {
            if (! in_array($priority, self::PRIORITIES, true)) {
                throw new ValidationAppError('اولویت گفتگو نامعتبر است.');
            }
            $thread->priority = $priority;
        }
        if ($isAdmin) {
            $thread->assigned_admin_id ??= $actor->id;
        }
        $thread->updated_at_ms = Mas::nowMs();
        $thread->version += 1;
        $thread->save();

        $systemBody = match ($thread->status) {
            'closed' => '__event:closed__',
            default => null,
        };
        if ($systemBody !== null) {
            SupportMessage::create([
                'thread_id' => $thread->id,
                'sender_user_id' => null,
                'sender_role' => 'system',
                'body' => $systemBody,
                'created_at_ms' => Mas::nowMs(),
                'read_at_ms' => Mas::nowMs(),
            ]);
        }

        $this->realtime->publish("support_thread:{$thread->id}", 'support.thread', ['thread' => $this->presentThread($thread)]);
        $this->realtime->publish("user:{$thread->user_id}", 'support.thread', ['thread_id' => $thread->id, 'status' => $thread->status]);
        $this->realtime->publish('admins', 'support.thread', ['thread_id' => $thread->id, 'status' => $thread->status]);

        return $this->presentThread($thread->load('user'), forAdmin: $isAdmin);
    }

    private function checkMessageRateLimit(User $user): void
    {
        RateLimiter::checkAndIncrement("support:user:{$user->id}", 'support_message', 30, 60);
    }

    private function validateBody(string $body, string $locale = 'fa'): string
    {
        $clean = Mas::normalizeText($body, Mas::normalizeLocale($locale));
        if ($clean === '') {
            throw new ValidationAppError('متن پیام نمی‌تواند خالی باشد.');
        }
        if (mb_strlen($clean) > 4000) {
            throw new ValidationAppError('پیام نمی‌تواند بیش از ۴۰۰۰ نویسه باشد.');
        }

        return $clean;
    }

    private function publishMessage(SupportThread $thread, SupportMessage $msg): void
    {
        $event = [
            'thread_id' => $thread->id,
            'message' => $this->presentMessage($msg),
            'thread' => $this->presentThread($thread->loadMissing('user'), forAdmin: true),
        ];
        $this->realtime->publish("support_thread:{$thread->id}", 'support.message', $event);
        $this->realtime->publish("user:{$thread->user_id}", 'support.message', $event);
        $this->realtime->publish('admins', 'support.message', $event);
    }

    public function presentThread(SupportThread $t, bool $forAdmin = false): array
    {
        $data = [
            'id' => $t->id,
            'user_id' => $t->user_id,
            'subject' => $t->subject,
            'category' => $t->category,
            'priority' => $t->priority,
            'status' => $t->status,
            'assigned_admin_id' => $t->assigned_admin_id,
            'user_unread_count' => (int) $t->user_unread_count,
            'last_message_at_ms' => (int) $t->last_message_at_ms,
            'last_message_preview' => $t->last_message_preview,
            'closed_at_ms' => (int) $t->closed_at_ms,
            'created_at_ms' => (int) $t->created_at_ms,
            'updated_at_ms' => (int) $t->updated_at_ms,
            'version' => (int) $t->version,
        ];
        if ($forAdmin) {
            $data['admin_unread_count'] = (int) $t->admin_unread_count;
            $user = $t->relationLoaded('user') ? $t->user : $t->user()->first();
            $data['user_username'] = $user?->username ?? '';
            $data['user_account_name'] = $user?->account_name ?? '';
        }

        return $data;
    }

    public function presentMessage(SupportMessage $m): array
    {
        $event = match ($m->body) {
            '__event:closed__' => 'closed',
            '__event:reopened__' => 'reopened',
            default => null,
        };

        return [
            'id' => $m->id,
            'thread_id' => $m->thread_id,
            'sender_user_id' => $m->sender_user_id,
            'sender_role' => $m->sender_role,
            'body' => $event !== null ? '' : $m->body,
            'event' => $event,
            'created_at_ms' => (int) $m->created_at_ms,
            'read_at_ms' => (int) $m->read_at_ms,
        ];
    }
}
