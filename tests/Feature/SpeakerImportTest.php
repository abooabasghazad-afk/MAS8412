<?php

namespace Tests\Feature;

class SpeakerImportTest extends MasFeatureTestCase
{
    public function test_import_is_atomic_and_does_not_overwrite_existing_speakers(): void
    {
        $owner = $this->registerUser('owner');
        $room = $this->createRoom($owner, ['capacity' => 2]);
        $id = $room['id'];
        $this->nameSpeaker($owner, $id, $room['speakers'][0]['id'], 'اول');
        $rows = [['name' => 'دوم'], ['name' => 'سوم']];
        $this->authed($owner)->postJson("/api/rooms/{$id}/speakers/import", ['speakers' => $rows])->assertStatus(400);
        $detail = $this->authed($owner)->getJson("/api/rooms/{$id}")->json('room');
        $this->assertSame('اول', $detail['speakers'][0]['name']);
        $this->assertSame('', $detail['speakers'][1]['name']);
        $this->authed($owner)->postJson("/api/rooms/{$id}/speakers/import", ['speakers' => [$rows[0]]])->assertOk()->assertJsonPath('imported', 1);
        $other = $this->registerUser('other');
        $this->authed($other)->postJson("/api/rooms/{$id}/speakers/import", ['speakers' => $rows])->assertNotFound();
    }
}
