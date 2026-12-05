<?php

namespace Tests\Feature;

class ScreenShareTest extends MasFeatureTestCase
{
    private function decodeToken(string $token): array
    {
        [$head, $body, $signature] = explode('.', $token);
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $head.'.'.$body, 'test-secret', true)), '+/', '-_'), '=');
        $this->assertSame($expected, $signature);

        return json_decode(base64_decode(strtr($body, '-_', '+/')), true);
    }

    public function test_owner_and_viewer_receive_separate_permissions(): void
    {
        config(['services.livekit.url' => 'wss://test.livekit.cloud', 'services.livekit.key' => 'test-key', 'services.livekit.secret' => 'test-secret']);
        $owner = $this->registerUser('owner');
        $room = $this->createRoom($owner);
        $id = $room['id'];
        $publisher = $this->authed($owner)->postJson("/api/rooms/{$id}/screen-share/token")->assertOk()->json('token');
        $viewer = $this->anonymous()->postJson('/api/public/'.$room['public_token'].'/screen-share/token')->assertOk()->json('token');
        $p = $this->decodeToken($publisher);
        $v = $this->decodeToken($viewer);
        $this->assertTrue($p['video']['canPublish']);
        $this->assertSame(['screen_share'], $p['video']['canPublishSources']);
        $this->assertFalse($v['video']['canPublish']);
        $this->assertSame($p['video']['room'], $v['video']['room']);
        $other = $this->registerUser('other');
        $this->authed($other)->postJson("/api/rooms/{$id}/screen-share/token")->assertNotFound();
    }

    public function test_speaker_requires_valid_device_session_and_token_rotation_changes_room(): void
    {
        config(['services.livekit.url' => 'wss://test.livekit.cloud', 'services.livekit.key' => 'test-key', 'services.livekit.secret' => 'test-secret']);
        $owner = $this->registerUser('owner');
        $room = $this->createRoom($owner, ['speaker_mode_enabled' => true, 'recording_enabled' => false]);
        $token = $room['public_token'];
        $path = "/api/public/{$token}/speaker/screen-share/token";
        $this->anonymous()->postJson($path)->assertUnauthorized();
        $session = $this->anonymous()->postJson("/api/public/{$token}/speaker/enter", ['code' => $room['speakers'][0]['speaker_code']])->assertOk()->json('session_token');
        $speaker = $this->anonymous()->withHeader('Authorization', 'Bearer '.$session)->postJson($path)->assertOk()->json('token');
        $oldRoom = $this->decodeToken($speaker)['video']['room'];
        $newToken = $this->authed($owner)->withHeader('Authorization', '')->postJson('/api/rooms/'.$room['id'].'/rotate-public-token')->assertOk()->json('public_token');
        $newCredentials = $this->anonymous()->postJson("/api/public/{$newToken}/screen-share/token")->assertOk()->json('token');
        $this->assertNotSame($oldRoom, $this->decodeToken($newCredentials)['video']['room']);
        $this->anonymous()->postJson("/api/public/{$token}/screen-share/token")->assertNotFound();
    }

    public function test_missing_configuration_fails_closed(): void
    {
        config(['services.livekit.url' => '', 'services.livekit.key' => '', 'services.livekit.secret' => '']);
        $owner = $this->registerUser();
        $room = $this->createRoom($owner);
        $this->authed($owner)->postJson('/api/rooms/'.$room['id'].'/screen-share/token')->assertStatus(503)->assertJsonPath('error.code', 'SCREEN_SHARE_NOT_CONFIGURED');
    }
}
