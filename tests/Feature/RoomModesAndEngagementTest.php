<?php

namespace Tests\Feature;

class RoomModesAndEngagementTest extends MasFeatureTestCase
{
    public function test_debate_preset_applies_defaults_and_alternates_sides(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth, [
            'room_mode' => 'debate',
            'capacity' => 4,
            'speaker_mode_enabled' => true,
        ]);

        $this->assertSame('debate', $room['room_mode']);
        $this->assertTrue($room['mode_settings']['rebuttal_enabled']);
        $this->assertTrue($room['mode_settings']['alternating_sides']);
        $this->assertSame(240, $room['global_seconds']);
        $this->assertContains('rebuttal', $room['allowed_phases']);

        [$s0, $s1, $s2, $s3] = $room['speakers'];
        $roomId = $room['id'];
        $this->authed($auth)->putJson("/api/rooms/{$roomId}/speakers/{$s0['id']}", ['name' => 'موافق اول', 'side' => 'موافق'])->assertOk();
        $this->authed($auth)->putJson("/api/rooms/{$roomId}/speakers/{$s1['id']}", ['name' => 'مخالف اول', 'side' => 'مخالف'])->assertOk();
        $this->authed($auth)->putJson("/api/rooms/{$roomId}/speakers/{$s2['id']}", ['name' => 'موافق دوم', 'side' => 'a'])->assertOk();
        $this->authed($auth)->putJson("/api/rooms/{$roomId}/speakers/{$s3['id']}", ['name' => 'مخالف دوم', 'side' => 'b'])->assertOk();

        $start = $this->authed($auth)->postJson("/api/rooms/{$roomId}/timer/action", ['action' => 'start'])->assertOk();
        $this->assertSame($s0['id'], $start->json('state.current_speaker_id'));

        // شروع مرحلهٔ نقد: تایمر اصلی متوقف و تایمر نقد فعال می‌شود
        $phase = $this->authed($auth)->postJson("/api/rooms/{$roomId}/timer/action", [
            'action' => 'start_phase', 'phase' => 'rebuttal',
        ])->assertOk()->json('state');
        $this->assertSame('rebuttal', $phase['phase']);
        $this->assertTrue($phase['phase_running']);
        $this->assertFalse($phase['running']);

        // پرسش‌وپاسخ در مناظره پیش‌فرض غیرفعال است
        $this->authed($auth)->postJson("/api/rooms/{$roomId}/timer/action", [
            'action' => 'end_phase',
        ])->assertOk();
        $this->authed($auth)->postJson("/api/rooms/{$roomId}/timer/action", [
            'action' => 'start_phase', 'phase' => 'qa',
        ])->assertStatus(400);

        // ازسرگیری تایمر اصلی و پایان سخنران موافق → نفر بعدی باید از طرف مخالف باشد (نه s2)
        $this->authed($auth)->postJson("/api/rooms/{$roomId}/timer/action", ['action' => 'start'])->assertOk();
        $afterFinish = $this->authed($auth)->postJson("/api/rooms/{$roomId}/timer/action", ['action' => 'finish'])
            ->assertOk()->json('state');
        $this->assertSame('b', $afterFinish['current_speaker']['side']);
    }

    public function test_brainstorming_guest_hand_queue_and_collective_notes(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth, ['room_mode' => 'brainstorming', 'capacity' => 2]);
        $this->assertTrue($room['mode_settings']['auto_overtime']);
        $this->assertTrue($room['mode_settings']['notes_enabled']);

        $token = $room['public_token'];
        $raised = $this->anonymous()->postJson("/api/public/{$token}/hands", [
            'name' => 'شرکت‌کننده مهمان',
            'note' => 'پیشنهاد بهبود فرایند',
            'client_key' => 'device-uuid-1',
        ])->assertStatus(201)->json('hand');

        $pending = $this->authed($auth)->getJson("/api/rooms/{$room['id']}/hands")->assertOk()->json('hands');
        $this->assertCount(1, $pending);

        $approved = $this->authed($auth)->postJson("/api/rooms/{$room['id']}/hands/{$raised['id']}/resolve", [
            'decision' => 'approve',
        ])->assertOk();
        $speakerId = $approved->json('speaker_id');
        $this->assertNotNull($speakerId);

        $state = $this->authed($auth)->getJson("/api/rooms/{$room['id']}/timer/state")->assertOk()->json('state');
        $this->assertSame($speakerId, $state['current_speaker_id']);
        $this->assertSame('شرکت‌کننده مهمان', $state['current_speaker']['name']);

        // یادداشت جمعی
        $note = $this->authed($auth)->postJson("/api/rooms/{$room['id']}/notes", [
            'body' => 'ایدهٔ اول: کاهش زمان انتظار', 'is_pinned' => true,
        ])->assertStatus(201)->json('note');
        $this->authed($auth)->patchJson("/api/rooms/{$room['id']}/notes/{$note['id']}", [
            'body' => 'ایدهٔ ویرایش‌شده',
        ])->assertOk()->assertJsonPath('note.body', 'ایدهٔ ویرایش‌شده');

        // یادداشت‌ها پیش‌فرض خصوصی‌اند و در نمای عمومی نمایش داده نمی‌شوند
        $this->anonymous()->getJson("/api/public/{$token}/state")->assertOk()->assertJsonPath('state.notes', []);
    }

    public function test_classroom_disables_public_hand_raise_when_owner_turns_it_off(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth, [
            'room_mode' => 'classroom',
            'mode_settings' => ['public_hand_raising_enabled' => false],
        ]);
        $this->anonymous()->postJson("/api/public/{$room['public_token']}/hands", [
            'name' => 'دانش‌آموز',
        ])->assertForbidden();
    }

    public function test_custom_mode_keeps_manual_defaults(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth, [
            'room_mode' => 'custom', 'timing_mode' => 'individual', 'global_seconds' => 500, 'order_mode' => 'age',
        ]);
        $this->assertSame('custom', $room['room_mode']);
        $this->assertSame('individual', $room['timing_mode']);
        $this->assertSame(500, $room['global_seconds']);
        $this->assertSame('age', $room['order_mode']);
        $this->assertSame([], $room['allowed_phases']);
    }
}
