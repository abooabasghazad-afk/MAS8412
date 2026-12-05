<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * خواندن/نوشتن مینیمال فایل اکسل (xlsx) بدون هیچ وابستگی بیرونی.
 * فقط اولین برگه خوانده می‌شود و متن‌ها با inlineStr نوشته می‌شوند.
 */
class SimpleXlsx
{
    private const XML_HEADER = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    /**
     * خواندن ردیف‌های اولین برگه.
     *
     * @return list<list<string>>
     */
    public static function read(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('File not found.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Invalid xlsx file.');
        }

        $shared = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($sharedXml) && $sharedXml !== '') {
            $doc = simplexml_load_string($sharedXml);
            if ($doc !== false) {
                foreach ($doc->si as $si) {
                    $text = '';
                    if (isset($si->t)) {
                        $text = (string) $si->t;
                    } else {
                        foreach ($si->r as $run) {
                            $text .= (string) $run->t;
                        }
                    }
                    $shared[] = $text;
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if (! is_string($sheetXml)) {
            // برخی فایل‌ها نام برگهٔ دیگری دارند.
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (is_string($name) && preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name) === 1) {
                    $sheetXml = $zip->getFromName($name);
                    break;
                }
            }
        }
        $zip->close();

        if (! is_string($sheetXml) || $sheetXml === '') {
            throw new RuntimeException('Worksheet not found.');
        }

        $doc = simplexml_load_string($sheetXml);
        if ($doc === false) {
            throw new RuntimeException('Invalid worksheet.');
        }

        $rows = [];
        foreach ($doc->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $ref = (string) $cell['r'];
                $colIndex = self::columnIndex($ref);
                $type = (string) $cell['t'];
                $value = '';
                if ($type === 'inlineStr') {
                    $value = (string) $cell->is->t;
                } elseif ($type === 's') {
                    $idx = (int) $cell->v;
                    $value = $shared[$idx] ?? '';
                } elseif ($type === 'str' || $type === 'e') {
                    $value = (string) $cell->v;
                } else {
                    $value = (string) $cell->v;
                }
                while (count($cells) < $colIndex) {
                    $cells[] = '';
                }
                $cells[$colIndex] = trim($value);
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    /**
     * نوشتن یک فایل xlsx ساده.
     *
     * @param  list<list<scalar|null>>  $rows
     */
    public static function write(array $rows, string $path): void
    {
        $sheetRows = '';
        foreach ($rows as $r => $row) {
            $cells = '';
            foreach (array_values($row) as $c => $value) {
                $ref = self::columnLetter($c).($r + 1);
                if (is_int($value) || is_float($value)) {
                    $cells .= '<c r="'.$ref.'"><v>'.$value.'</v></c>';
                } else {
                    $text = self::escape((string) ($value ?? ''));
                    $cells .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
                }
            }
            $sheetRows .= '<row r="'.($r + 1).'">'.$cells.'</row>';
        }

        $sheet = self::XML_HEADER
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'.$sheetRows.'</sheetData></worksheet>';

        $workbook = self::XML_HEADER
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Speakers" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $workbookRels = self::XML_HEADER
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>';

        $rootRels = self::XML_HEADER
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';

        $contentTypes = self::XML_HEADER
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>';

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create xlsx file.');
        }
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function columnIndex(string $ref): int
    {
        if (preg_match('/^([A-Z]+)/', strtoupper($ref), $m) !== 1) {
            return 0;
        }
        $letters = $m[1];
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return $index - 1;
    }

    public static function columnLetter(int $index): string
    {
        $letter = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }
}
