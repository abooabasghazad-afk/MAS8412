<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Services\RealtimeService;

class ScreenShareAndRealtimeTest extends MasFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['mas.realtime_internal_url' => '']);
    }

    public function test_owner_and_speaker_screen_share_arbitration_and_ticket_revocation(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth, ['speaker_mode_enabled' => true, 'capacity' => 1]);
        $roomId = $room['id'];
        $speaker = $room['speakers'][0];
        $this->nameSpeaker($auth, $roomId, $speaker['id'], 'سخنران وبکم');
        $code = $this->authed($auth)->getJson("/api/rooms/{$roomId}")->json('room.speakers.0.speaker_code');

        // مالک پخش را شروع می‌کند
        $ownerShare = $this->authed($auth)->postJson("/api/rooms/{$roomId}/screen-share/start", ['with_audio' => true])
            ->assertOk()
            ->assertJsonPath('screen_share.owner_type', 'owner')
            ->assertJsonPath('screen_share.with_audio', true);
        $ownerTicket = $ownerShare->json('share_ticket');

        // ورود دستگاه سخنران
        $sessionToken = $this->anonymous()->postJson("/api/public/{$room['public_token']}/speaker/enter", ['code' => $code])
            ->assertOk()->json('session_token');

        // سخنران نمی‌تواند پخش مالک را بدون توقف قبلی بدزدد
        $this->withHeader('Authorization', 'Bearer '.$sessionToken)
            ->postJson("/api/public/{$room['public_token']}/speaker/screen-share/start")
            ->assertStatus(409)->assertJsonPath('error.code', 'SCREEN_SHARE_BUSY');

        // پس از توقف مالک، بلیت قبلی مالک در وب‌هوک داخلی دیگر معتبر نیست
        $this->authed($auth)->postJson("/api/rooms/{$roomId}/screen-share/stop")->assertOk()
            ->assertJsonPath('screen_share.active', false);
        $this->assertInternalVerify($ownerTicket, false);

        // حالا سخنران پخش می‌کند و وضعیت در نمای عمومی دیده می‌شود
        $spShare = $this->withHeader('Authorization', 'Bearer '.$sessionToken)
            ->postJson("/api/public/{$room['public_token']}/speaker/screen-share/start", ['with_audio' => false])
            ->assertOk()->assertJsonPath('screen_share.owner_type', 'speaker');
        $spTicket = $spShare->json('share_ticket');
        $this->assertInternalVerify($spTicket, true);

        $public = $this->anonymous()->getJson("/api/public/{$room['public_token']}/state")->assertOk();
        $this->assertTrue($public->json('state.screen_share.active'));
        $this->assertSame('سخنران وبکم', $public->json('state.screen_share.speaker_name'));

        // خروج سخنران از جلسه، پخش او را هم متوقف می‌کند
        $this->withHeader('Authorization', 'Bearer '.$sessionToken)
            ->postJson("/api/public/{$room['public_token']}/speaker/leave")->assertOk();
        $this->assertFalse((bool) Room::query()->find($roomId)->screen_share_active);
        $this->assertInternalVerify($spTicket, false);
    }

    public function test_disabling_public_access_stops_active_share_and_stale_disconnect_cannot_stop_new_share(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth, ['public_enabled' => true]);
        $roomId = $room['id'];

        $first = $this->authed($auth)->postJson("/api/rooms/{$roomId}/screen-share/start")->assertOk()->json('screen_share');
        $second = $this->authed($auth)->postJson("/api/rooms/{$roomId}/screen-share/start")->assertOk()->json('screen_share');
        // اگر همان مالک دوباره start بزند، session حفظ می‌شود؛ برای تست نشست متفاوت، stop/start می‌کنیم.
        $this->authed($auth)->postJson("/api/rooms/{$roomId}/screen-share/stop")->assertOk();
        $newShare = $this->authed($auth)->postJson("/api/rooms/{$roomId}/screen-share/start")->assertOk()->json('screen_share');

        $stopped = app(\App\Services\ScreenShareService::class)->stopIfSessionMatches($roomId, $first['started_at_ms']);
        $this->assertFalse($stopped, 'stale disconnect must not stop a newer share session');
        $this->assertTrue((bool) Room::query()->find($roomId)->screen_share_active);

        $detail = $this->authed($auth)->getJson("/api/rooms/{$roomId}")->json('room');
        $detail['public_enabled'] = false;
        $this->authed($auth)->putJson("/api/rooms/{$roomId}", $detail)->assertOk();
        $this->assertFalse((bool) Room::query()->find($roomId)->screen_share_active);
        $this->assertInternalVerify($this->authed($auth)->postJson("/api/rooms/{$roomId}/screen-share/stop")->json('share_ticket') ?? '', false);
    }

    public function test_realtime_tickets_and_hmac_internal_endpoint_reject_bad_signatures(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth);

        $userTicket = $this->authed($auth)->getJson('/api/realtime/ticket')->assertOk()->json('ticket');
        $claims = app(RealtimeService::class)->verifyTicket($userTicket);
        $this->assertSame('user', $claims['typ']);
        $this->assertContains($room['id'], $claims['rooms']);

        $viewerTicket = $this->anonymous()->getJson("/api/realtime/public/{$room['public_token']}/ticket")->assertOk()->json('ticket');
        $this->assertSame('viewer', app(RealtimeService::class)->verifyTicket($viewerTicket)['typ']);

        $body = json_encode(['share_ticket' => 'x']);
        $this->call('POST', '/api/internal/realtime/verify-share', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_MAS_SIGNATURE' => 'invalid-signature',
        ], $body)->assertForbidden();
    }

    private function assertInternalVerify(string $ticket, bool $expected): void
    {
        if ($ticket === '') {
            return;
        }
        $realtime = app(RealtimeService::class);
        $body = json_encode(['share_ticket' => $ticket]);
        $res = $this->call('POST', '/api/internal/realtime/verify-share', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_MAS_SIGNATURE' => $realtime->signInternalBody($body),
        ], $body);
        $res->assertOk()->assertJsonPath('authorized', $expected);
    }
}
