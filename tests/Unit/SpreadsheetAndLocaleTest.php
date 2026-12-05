<?php

namespace Tests\Unit;

use App\Exceptions\ValidationAppError;
use App\Services\SpeakerImportService;
use App\Services\SpreadsheetService;
use App\Support\Mas;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class SpreadsheetAndLocaleTest extends TestCase
{
    public function test_duration_parser_accepts_persian_digits_mmss_hhmmss_and_seconds(): void
    {
        $this->assertSame(150, SpeakerImportService::parseDurationSeconds('۰۲:۳۰'));
        $this->assertSame(150, SpeakerImportService::parseDurationSeconds('2:30'));
        $this->assertSame(3725, SpeakerImportService::parseDurationSeconds('1:02:05'));
        $this->assertSame(300, SpeakerImportService::parseDurationSeconds('۳۰۰'));
        $this->assertSame(90, SpeakerImportService::parseDurationSeconds('90.0'));
        $this->assertNull(SpeakerImportService::parseDurationSeconds('abc'));
        $this->assertNull(SpeakerImportService::parseDurationSeconds('1:75'));
    }

    public function test_xlsx_roundtrip_preserves_unicode_and_neutralizes_formulas_as_text(): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('zip extension not available');
        }
        $svc = new SpreadsheetService;
        $xlsx = $svc->buildXlsx([[
            'name' => 'سخنرانان/1',
            'rows' => [
                ['نام', 'توضیح'],
                ['زهرا <احمدی> & "علی"', '=HYPERLINK("http://evil")'],
                ['Sarah', '+CMD'],
            ],
        ]]);
        $path = tempnam(sys_get_temp_dir(), 'mas_unit_xlsx_');
        file_put_contents($path, $xlsx);
        $rows = $svc->readRows($path, 'roundtrip.xlsx');

        $this->assertSame('زهرا <احمدی> & "علی"', $rows[1][0]);
        $this->assertSame('=HYPERLINK("http://evil")', $rows[1][1]);
        $zip = new ZipArchive;
        $zip->open($path);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($path);
        $this->assertStringNotContainsString('<f>', $sheetXml);
        $this->assertStringContainsString('t="inlineStr"', $sheetXml);

        $csv = $svc->buildCsv([['=SUM(1,1)', '+1', 'عادی']]);
        $this->assertStringContainsString("'=SUM(1,1)", $csv);
        $this->assertStringContainsString("'+1", $csv);
    }

    public function test_xlsx_reader_rejects_doctype_xxe_payload(): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('zip extension not available');
        }
        $path = tempnam(sys_get_temp_dir(), 'mas_xxe_');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><workbook/>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships/>');
        $zip->close();

        $this->expectException(ValidationAppError::class);
        try {
            (new SpreadsheetService)->readRows($path, 'evil.xlsx');
        } finally {
            @unlink($path);
        }
    }

    public function test_normalize_text_preserves_arabic_spelling_in_ar_and_en_locales(): void
    {
        $arabic = 'مكتبة كريمة';
        $this->assertSame('مکتبه کریمه', Mas::normalizeText($arabic, 'fa'));
        $this->assertSame($arabic, Mas::normalizeText($arabic, 'ar'));
        $this->assertSame($arabic, Mas::normalizeText($arabic, 'en'));
        $this->assertSame('12345', Mas::toEnglishDigits('۱۲۳۴۵'));
        $this->assertSame('12345', Mas::toEnglishDigits('١٢٣٤٥'));
        $this->assertSame('ltr', Mas::directionForLocale('en'));
        $this->assertSame('rtl', Mas::directionForLocale('ar'));
    }

    public function test_zwnj_is_preserved_while_bidi_overrides_and_invisible_controls_are_stripped(): void
    {
        $text = "می\u{200C}رود\u{202E}حساب\u{200B}کاربری\x07\nخط دوم";
        $this->assertSame("می\u{200C}رودحسابکاربری\nخط دوم", Mas::normalizeText($text, 'fa'));
        $this->assertSame("می\u{200C}رودحسابکاربری\nخط دوم", Mas::normalizeText($text, 'ar'));
    }
}
