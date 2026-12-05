<?php

namespace Tests\Feature;

class RoomFormatTest extends MasFeatureTestCase
{
    public function test_format_is_saved_and_legacy_updates_preserve_it(): void
    {
        $auth = $this->registerUser();
        $response = $this->authed($auth)->postJson('/api/rooms', [
            'name' => 'مناظره', 'capacity' => 2, 'room_format' => 'debate',
        ])->assertOk()->assertJsonPath('room.room_format', 'debate');
        $id = $response->json('room.id');
        $this->authed($auth)->getJson("/api/rooms/{$id}")->assertJsonPath('room.room_format', 'debate');
        $this->authed($auth)->putJson("/api/rooms/{$id}", [
            'name' => 'مناظره', 'capacity' => 2,
        ])->assertOk()->assertJsonPath('room.room_format', 'debate');
    }

    public function test_invalid_format_is_rejected_and_omitted_format_defaults_to_custom(): void
    {
        $auth = $this->registerUser();
        $this->authed($auth)->postJson('/api/rooms', [
            'name' => 'اتاق', 'capacity' => 2, 'room_format' => 'invalid',
        ])->assertStatus(400);
        $this->authed($auth)->postJson('/api/rooms', [
            'name' => 'اتاق', 'capacity' => 2,
        ])->assertOk()->assertJsonPath('room.room_format', 'custom');
    }
}
