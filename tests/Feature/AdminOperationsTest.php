<?php

namespace Tests\Feature;

use App\Models\User;

class AdminOperationsTest extends MasFeatureTestCase
{
    public function test_admin_can_change_role_and_delete_user_with_rooms(): void
    {
        $admin = $this->registerUser('administrator');
        $other = $this->registerUser('other-user');
        $room = $this->createRoom($other);
        User::query()->whereKey($admin['user']['id'])->update(['role' => 'admin']);
        $this->authed($other)->postJson('/api/admin/users/'.$admin['user']['id'].'/role', ['role' => 'user'])->assertForbidden();
        $this->authed($admin)->postJson('/api/admin/users/'.$other['user']['id'].'/role', ['role' => 'admin'])->assertOk();
        $this->assertSame('admin', User::query()->find($other['user']['id'])->role);
        $this->authed($admin)->postJson('/api/admin/users/'.$admin['user']['id'].'/role', ['role' => 'user'])->assertStatus(400);
        $this->authed($admin)->deleteJson('/api/admin/users/'.$admin['user']['id'])->assertStatus(400);
        $this->authed($admin)->deleteJson('/api/admin/users/'.$other['user']['id'])->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $other['user']['id']]);
        $this->assertDatabaseMissing('rooms', ['id' => $room['id']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin_delete_user']);
    }
}
