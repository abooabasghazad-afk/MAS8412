<?php

namespace Tests\Feature;

use App\Models\User;

class SupportFlowTest extends MasFeatureTestCase
{
    public function test_private_conversation_and_admin_reply(): void
    {
        $alice = $this->registerUser('alice');
        $bob = $this->registerUser('bob');
        $admin = $this->registerUser('admin');
        User::query()->whereKey($admin['user']['id'])->update(['role' => 'admin']);

        $this->authed($alice)->postJson('/api/support/messages', ['body' => 'سلام'])->assertOk();
        $this->authed($bob)->getJson('/api/support/messages')->assertJsonCount(0, 'messages');
        $this->authed($bob)->getJson('/api/admin/support/'.$alice['user']['id'])->assertStatus(403);
        $this->authed($admin)->postJson('/api/admin/support/'.$alice['user']['id'], ['body' => 'پاسخ'])->assertOk();
        $this->authed($alice)->getJson('/api/support/messages')->assertJsonCount(2, 'messages')->assertJsonPath('messages.1.body', 'پاسخ');
    }

    public function test_empty_and_oversize_messages_are_rejected(): void
    {
        $user = $this->registerUser();
        $this->authed($user)->postJson('/api/support/messages', ['body' => '  '])->assertStatus(400);
        $this->authed($user)->postJson('/api/support/messages', ['body' => str_repeat('x', 4001)])->assertStatus(400);
    }
}
