<?php

namespace Tests\Feature;

use App\Models\User;

class SettingsSupportAdminV2Test extends MasFeatureTestCase
{
    private function makeAdmin(string $username = 'admin-user'): array
    {
        $auth = $this->registerUser($username);
        User::query()->where('id', $auth['user']['id'])->update(['role' => 'admin']);

        return $auth;
    }

    public function test_professional_settings_merge_and_room_defaults_apply(): void
    {
        $auth = $this->registerUser();
        $res = $this->authed($auth)->patchJson('/api/settings', [
            'locale' => 'en',
            'theme' => 'light',
            'number_format' => 'latin',
            'preferences' => ['notifications' => ['sound' => false]],
            'default_room_settings' => ['room_mode' => 'presentation', 'capacity' => 6, 'global_seconds' => 480],
        ])->assertOk();

        $res->assertJsonPath('settings.locale', 'en')
            ->assertJsonPath('settings.direction', 'ltr')
            ->assertJsonPath('settings.preferences.notifications.sound', false)
            ->assertJsonPath('settings.preferences.notifications.vibrate', true);

        $created = $this->authed($auth)->postJson('/api/rooms', ['name' => 'Defaults Talk'])->assertOk()->json('room');
        $this->assertSame('presentation', $created['room_mode']);
        $this->assertSame(6, $created['capacity']);
        $this->assertSame(480, $created['global_seconds']);
    }

    public function test_support_chat_flow_between_user_and_admin_with_unread_counts(): void
    {
        $user = $this->registerUser('normal-user');
        $admin = $this->makeAdmin();

        // کاربر عادی به مسیر مدیریت پشتیبانی دسترسی ندارد
        $this->authed($user)->getJson('/api/admin/support/threads')->assertForbidden();

        $thread = $this->authed($user)->postJson('/api/support/threads', [
            'subject' => 'مشکل صدا', 'message' => 'میکروفون وصل نمی‌شود', 'category' => 'technical',
        ])->assertStatus(201)->json('thread');

        $this->authed($admin)->getJson('/api/support/unread')->assertOk()->assertJsonPath('unread_count', 1);

        $adminView = $this->authed($admin)->getJson("/api/admin/support/threads/{$thread['id']}")->assertOk();
        $this->assertCount(2, $adminView->json('messages')); // پیام کاربر + خوش‌آمد سیستمی

        $this->authed($admin)->postJson("/api/admin/support/threads/{$thread['id']}/messages", [
            'body' => 'از تنظیمات مرورگر دسترسی میکروفون را بدهید.',
        ])->assertStatus(201);

        $this->authed($user)->getJson('/api/support/unread')->assertOk()->assertJsonPath('unread_count', 1);
        $userView = $this->authed($user)->getJson("/api/support/threads/{$thread['id']}")->assertOk();
        $this->assertCount(3, $userView->json('messages'));
        $this->authed($user)->getJson('/api/support/unread')->assertOk()->assertJsonPath('unread_count', 0);

        // کاربر دیگر اجازه دیدن این گفتگو را ندارد
        $stranger = $this->registerUser('stranger-user');
        $this->authed($stranger)->getJson("/api/support/threads/{$thread['id']}")->assertNotFound();
    }

    public function test_admin_site_settings_toggle_registration_and_support(): void
    {
        $admin = $this->makeAdmin();
        $this->authed($admin)->patchJson('/api/admin/site-settings', [
            'registration_enabled' => false,
            'support_enabled' => false,
            'announcement_text' => 'قطعی برنامه‌ریزی‌شده',
        ])->assertOk();

        $boot = $this->anonymous()->getJson('/api/bootstrap')->assertOk();
        $this->assertFalse($boot->json('app.registration_enabled'));
        $this->assertFalse($boot->json('app.support_enabled'));
        $this->assertSame('قطعی برنامه‌ریزی‌شده', $boot->json('app.announcement.text'));

        $this->postJson('/api/auth/register', ['username' => 'blocked-user', 'password' => 'password123'])
            ->assertForbidden()->assertJsonPath('error.code', 'REGISTRATION_DISABLED');
    }

    public function test_admin_user_quotas_password_reset_and_last_admin_protection(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->registerUser('quota-user');
        $uid = $user['user']['id'];

        // مدیر نمی‌تواند خودش را غیرفعال یا حذف کند یا نقشش را عوض کند
        $this->authed($admin)->patchJson("/api/admin/users/{$admin['user']['id']}", ['is_active' => false])->assertStatus(400);
        $this->authed($admin)->deleteJson("/api/admin/users/{$admin['user']['id']}")->assertStatus(400);

        // تعیین سقف اختصاصی ظرفیت ۳ نفر برای کاربر
        $this->authed($admin)->patchJson("/api/admin/users/{$uid}", [
            'max_room_capacity_override' => 3, 'max_rooms_override' => 1,
        ])->assertOk();

        $this->authed($user)->postJson('/api/rooms', ['name' => 'اتاق بزرگ', 'capacity' => 5])
            ->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->authed($user)->postJson('/api/rooms', ['name' => 'اتاق مجاز', 'capacity' => 3])->assertOk();
        $this->authed($user)->postJson('/api/rooms', ['name' => 'اتاق دوم', 'capacity' => 2])
            ->assertStatus(413)->assertJsonPath('error.code', 'QUOTA_EXCEEDED');

        // بازنشانی رمز توسط مدیر و ورود با رمز موقت
        $temp = $this->authed($admin)->postJson("/api/admin/users/{$uid}/reset-password", [])
            ->assertOk()->json('temporary_password');
        $this->assertSame(16, strlen($temp));
        $this->postJson('/api/auth/login', ['username' => 'quota-user', 'password' => $temp])->assertOk();

        // تحلیل آماری و خروجی لاگ‌ها
        $this->authed($admin)->getJson('/api/admin/analytics?days=7')->assertOk();
        $csv = $this->authed($admin)->get('/api/admin/audit-logs/export');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
    }

    public function test_i18n_translates_errors_and_keeps_error_codes(): void
    {
        $this->withHeader('X-Mas-Locale', 'en')->getJson('/api/rooms')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHORIZED')
            ->assertJsonPath('error.message', 'Please sign in to your account first.');

        $this->withHeader('X-Mas-Locale', 'ar')->getJson('/api/rooms')
            ->assertUnauthorized()
            ->assertHeader('Content-Language', 'ar')
            ->assertJsonPath('error.message', 'يرجى تسجيل الدخول إلى حسابك أولاً.');
    }
}
