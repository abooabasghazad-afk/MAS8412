<?php

namespace Tests\Feature;

use App\Services\SpreadsheetService;
use Illuminate\Http\UploadedFile;

class SpeakerSpreadsheetTest extends MasFeatureTestCase
{
    private function fakeXlsx(array $rows, string $name = 'speakers.xlsx'): UploadedFile
    {
        $bytes = app(SpreadsheetService::class)->buildXlsx([['name' => 'Speakers', 'rows' => $rows]]);
        $path = tempnam(sys_get_temp_dir(), 'mas_test_xlsx_');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_template_and_export_are_valid_xlsx_files(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth, ['room_mode' => 'debate', 'capacity' => 2]);
        $roomId = $room['id'];
        $this->authed($auth)->putJson("/api/rooms/{$roomId}/speakers/{$room['speakers'][0]['id']}", [
            'name' => 'علی رضایی', 'side' => 'a', 'gender' => 'male', 'age' => 28,
        ])->assertOk();

        $template = $this->authed($auth)->get("/api/rooms/{$roomId}/speakers/import-template");
        $template->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $template->headers->get('Content-Type'));
        $this->assertSame('PK', substr($template->getContent(), 0, 2));

        $export = $this->authed($auth)->get("/api/rooms/{$roomId}/speakers/export?lang=en");
        $export->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'mas_export_');
        file_put_contents($tmp, $export->getContent());
        $rows = app(SpreadsheetService::class)->readRows($tmp, 'export.xlsx');
        @unlink($tmp);

        $this->assertSame('Full Name', $rows[0][0]);
        $this->assertSame('علی رضایی', $rows[1][0]);
        $this->assertSame('Pro', $rows[1][5]); // side a translated to English label
    }

    public function test_import_validates_rows_without_writing_on_dry_run(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth, ['capacity' => 3, 'timing_mode' => 'individual']);
        $file = $this->fakeXlsx([
            ['نام', 'سن', 'زمان سخنرانی'],
            ['سارا', '۲۵', '۰۲:۳۰'],
            ['', '30', '03:00'],       // خطا: نام خالی
            ['رضا', '150', '03:00'],    // خطا: سن نامعتبر
        ]);

        $res = $this->authed($auth)->post("/api/rooms/{$room['id']}/speakers/import", [
            'file' => $file, 'mode' => 'append', 'dry_run' => 'true',
        ]);
        $res->assertOk()
            ->assertJsonPath('can_commit', false)
            ->assertJsonPath('summary.valid_rows', 1)
            ->assertJsonPath('summary.invalid_rows_count', 2)
            ->assertJsonPath('rows.0.speaking_seconds', 150);

        // ثبت نهایی با خطا باید 400 بدهد و هیچ تغییری در دیتابیس ایجاد نکند
        $this->authed($auth)->post("/api/rooms/{$room['id']}/speakers/import", [
            'file' => $this->fakeXlsx([
                ['نام', 'سن', 'زمان سخنرانی'],
                ['سارا', '۲۵', '۰۲:۳۰'],
                ['', '30', '03:00'],
            ]), 'mode' => 'append', 'dry_run' => 'false',
        ])->assertStatus(400)->assertJsonPath('error.code', 'IMPORT_VALIDATION_ERROR');

        $detail = $this->authed($auth)->getJson("/api/rooms/{$room['id']}")->json('room');
        $this->assertSame('', $detail['speakers'][0]['name']);
    }

    public function test_import_append_expands_capacity_and_orders_by_turn_column(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth, ['capacity' => 1]);
        $file = $this->fakeXlsx([
            ['Full Name', 'Turn Order', 'Duration (mm:ss or seconds)'],
            ['Second', 2, '02:00'],
            ['First', 1, '90'],
        ]);

        // بدون مجوز افزایش ظرفیت خطا می‌دهد
        $this->authed($auth)->post("/api/rooms/{$room['id']}/speakers/import", [
            'file' => $file, 'mode' => 'append', 'capacity_policy' => 'fit', 'dry_run' => 'false',
        ])->assertStatus(400)->assertJsonPath('error.code', 'IMPORT_CAPACITY_ERROR');

        // با افزایش خودکار ظرفیت ثبت می‌شود
        $res = $this->authed($auth)->post("/api/rooms/{$room['id']}/speakers/import", [
            'file' => $this->fakeXlsx([
                ['Full Name', 'Turn Order', 'Duration (mm:ss or seconds)'],
                ['Second', 2, '02:00'],
                ['First', 1, '90'],
            ]), 'mode' => 'append', 'capacity_policy' => 'expand', 'dry_run' => 'false',
        ]);
        $res->assertOk()->assertJsonPath('imported_count', 2)->assertJsonPath('capacity', 2);
        $this->assertSame('First', $res->json('speakers.0.name'));
        $this->assertSame('Second', $res->json('speakers.1.name'));
    }

    public function test_import_replace_is_blocked_while_timer_is_running(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth, ['capacity' => 2]);
        $this->nameSpeaker($auth, $room['id'], $room['speakers'][0]['id'], 'فعلی');
        $this->authed($auth)->postJson("/api/rooms/{$room['id']}/timer/action", ['action' => 'start'])->assertOk();

        $this->authed($auth)->post("/api/rooms/{$room['id']}/speakers/import", [
            'file' => $this->fakeXlsx([['نام'], ['جدید']]),
            'mode' => 'replace', 'dry_run' => 'false',
        ])->assertStatus(409)->assertJsonPath('error.code', 'ACTIVE_SESSION_BLOCKS_REPLACE');
    }

    public function test_unsupported_extension_is_rejected(): void
    {
        $auth = $this->registerUser();
        $room = $this->createRoom($auth);
        $this->authed($auth)->post("/api/rooms/{$room['id']}/speakers/import", [
            'file' => UploadedFile::fake()->createWithContent('evil.php', '<?php echo 1;'),
        ])->assertStatus(400);
    }
}
