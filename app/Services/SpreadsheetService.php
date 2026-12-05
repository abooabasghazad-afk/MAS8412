<?php

namespace App\Services;

use App\Exceptions\FileUploadError;
use App\Exceptions\ValidationAppError;
use XMLReader;
use ZipArchive;

/**
 * خواندن و نوشتن سبک و بدون وابستگی خارجی برای XLSX (OOXML) و CSV.
 * نیازی به composer یا نصب پکیج روی هاست cPanel ندارد؛ فقط ZipArchive و XMLReader
 * داخلی PHP استفاده می‌شود.
 *
 * امنیت:
 * - رد DOCTYPE/ENTITY در همهٔ XMLهای ورودی (ضد XXE)
 * - سقف حجم فشرده‌نشدهٔ اجزای ZIP (ضد Zip Bomb)
 * - محدودیت تعداد سطر/ستون
 * - نوشتن رشته‌ها به‌صورت inlineStr (در اکسل هرگز به‌عنوان فرمول اجرا نمی‌شوند)
 *   و خنثی‌سازی فرمول در خروجی CSV.
 */
class SpreadsheetService
{
    private const MAX_UNCOMPRESSED_PART_BYTES = 25 * 1024 * 1024;

    private const MAX_TOTAL_UNCOMPRESSED_BYTES = 50 * 1024 * 1024;

    private const MAX_ROWS = 1001; // ۱ سطر سرستون + حداکثر ۱۰۰۰ سخنران

    private const MAX_COLS = 40;

    /**
     * @param  list<array{name: string, rtl?: bool, rows: list<list<string|int|float|null>>, widths?: list<int>, autofilter?: bool}>  $sheets
     */
    public function buildXlsx(array $sheets): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new \RuntimeException('افزونهٔ zip در PHP فعال نیست.');
        }
        if ($sheets === []) {
            throw new \InvalidArgumentException('حداقل یک کاربرگ لازم است.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'mas_xlsx_');
        if ($tmp === false) {
            throw new \RuntimeException('امکان ساخت فایل موقت برای اکسل وجود ندارد.');
        }

        $zip = new ZipArchive;
        $isOpen = false;
        try {
            if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('امکان ساخت آرشیو اکسل وجود ندارد.');
            }
            $isOpen = true;

            $count = count($sheets);
            $zip->addFromString('[Content_Types].xml', $this->contentTypesXml($count));
            $zip->addFromString('_rels/.rels', $this->rootRelsXml());
            $zip->addFromString('docProps/app.xml', $this->appPropsXml(array_column($sheets, 'name')));
            $zip->addFromString('docProps/core.xml', $this->corePropsXml());
            $zip->addFromString('xl/workbook.xml', $this->workbookXml($sheets));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml($count));
            $zip->addFromString('xl/styles.xml', $this->stylesXml());

            foreach ($sheets as $idx => $sheet) {
                $zip->addFromString(
                    'xl/worksheets/sheet'.($idx + 1).'.xml',
                    $this->worksheetXml($sheet),
                );
            }
            $zip->close();
            $isOpen = false;

            $bytes = file_get_contents($tmp);
            if ($bytes === false) {
                throw new \RuntimeException('خواندن فایل اکسل ساخته‌شده ناموفق بود.');
            }

            return $bytes;
        } finally {
            if ($isOpen) {
                try {
                    $zip->close();
                } catch (\Throwable) {
                    // ignore
                }
            }
            @unlink($tmp);
        }
    }

    /**
     * خواندن اولین کاربرگ فایل XLSX یا CSV به آرایهٔ سطرهای رشته‌ای (۰-پایه).
     *
     * @return list<list<string>>
     */
    public function readRows(string $path, string $originalName = ''): array
    {
        $ext = strtolower(pathinfo($originalName !== '' ? $originalName : $path, PATHINFO_EXTENSION));
        if ($ext === 'csv') {
            return $this->readCsv($path);
        }
        if ($ext !== '' && ! in_array($ext, ['xlsx', 'xlsm'], true)) {
            throw new FileUploadError('فقط فایل اکسل با فرمت .xlsx یا .csv پشتیبانی می‌شود.');
        }

        return $this->readXlsx($path);
    }

    /** @return list<list<string>> */
    public function readCsv(string $path): array
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new ValidationAppError('امکان خواندن فایل CSV وجود ندارد.');
        }
        $rows = [];
        try {
            $bom = fread($handle, 3);
            if ($bom !== "\xEF\xBB\xBF") {
                rewind($handle);
            }
            $delimiter = ',';
            $firstLine = fgets($handle);
            if ($firstLine !== false) {
                if (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
                    $delimiter = ';';
                } elseif (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
                    $delimiter = "\t";
                }
                rewind($handle);
                if ($bom === "\xEF\xBB\xBF") {
                    fread($handle, 3);
                }
            }
            while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                if (count($row) === 1 && ($row[0] === null || $row[0] === '')) {
                    continue;
                }
                $cells = [];
                foreach (array_slice($row, 0, self::MAX_COLS) as $cell) {
                    $value = (string) $cell;
                    if (! mb_check_encoding($value, 'UTF-8')) {
                        $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1256,ISO-8859-1');
                    }
                    $cells[] = trim($value);
                }
                $rows[] = $cells;
                if (count($rows) > self::MAX_ROWS) {
                    throw new ValidationAppError('تعداد سطرهای فایل بیش از سقف مجاز (۱۰۰۰ سخنران) است.');
                }
            }
        } finally {
            fclose($handle);
        }

        return $rows;
    }

    /** @return list<list<string>> */
    public function readXlsx(string $path): array
    {
        $zip = new ZipArchive;
        $opened = $zip->open($path);
        if ($opened !== true) {
            throw new ValidationAppError('فایل اکسل قابل باز کردن نیست یا آسیب دیده است.');
        }

        try {
            $totalSize = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat !== false) {
                    $totalSize += (int) ($stat['size'] ?? 0);
                    if ($totalSize > self::MAX_TOTAL_UNCOMPRESSED_BYTES) {
                        throw new ValidationAppError('حجم محتویات فایل اکسل بیش از حد مجاز است.');
                    }
                }
            }

            $workbookXml = $this->readZipPart($zip, 'xl/workbook.xml');
            $relsXml = $this->readZipPart($zip, 'xl/_rels/workbook.xml.rels');

            $rels = [];
            $relsReader = new XMLReader;
            $relsReader->XML($relsXml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            while ($relsReader->read()) {
                if ($relsReader->nodeType === XMLReader::ELEMENT && $relsReader->localName === 'Relationship') {
                    $rels[(string) $relsReader->getAttribute('Id')] = (string) $relsReader->getAttribute('Target');
                }
            }
            $relsReader->close();

            $firstSheetRelId = null;
            $wbReader = new XMLReader;
            $wbReader->XML($workbookXml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $inSheets = false;
            while ($wbReader->read()) {
                if ($wbReader->nodeType === XMLReader::ELEMENT && $wbReader->localName === 'sheets') {
                    $inSheets = true;
                } elseif ($wbReader->nodeType === XMLReader::END_ELEMENT && $wbReader->localName === 'sheets') {
                    $inSheets = false;
                } elseif ($inSheets && $wbReader->nodeType === XMLReader::ELEMENT && $wbReader->localName === 'sheet') {
                    $firstSheetRelId = $wbReader->getAttributeNs(
                        'id',
                        'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
                    ) ?: $wbReader->getAttribute('r:id');
                    break;
                }
            }
            $wbReader->close();

            if (! $firstSheetRelId || ! isset($rels[$firstSheetRelId])) {
                throw new ValidationAppError('کاربرگ اکسل یافت نشد.');
            }
            $target = str_replace('\\', '/', $rels[$firstSheetRelId]);
            if (str_contains($target, '..')) {
                throw new ValidationAppError('ساختار مسیر داخل فایل اکسل نامعتبر است.');
            }
            $sheetPath = str_starts_with($target, '/')
                ? ltrim($target, '/')
                : 'xl/'.ltrim($target, '/');

            $sharedStrings = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                $sharedStrings = $this->parseSharedStrings($this->readZipPart($zip, 'xl/sharedStrings.xml'));
            }

            return $this->parseWorksheet($this->readZipPart($zip, $sheetPath), $sharedStrings);
        } finally {
            $zip->close();
        }
    }

    private function readZipPart(ZipArchive $zip, string $name): string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            throw new ValidationAppError('بخش ضروری فایل اکسل یافت نشد.');
        }
        if ((int) ($stat['size'] ?? 0) > self::MAX_UNCOMPRESSED_PART_BYTES) {
            throw new ValidationAppError('حجم داده‌های داخل فایل اکسل بیش از حد مجاز است.');
        }
        $content = $zip->getFromName($name);
        if ($content === false) {
            throw new ValidationAppError('خواندن محتویات فایل اکسل ناموفق بود.');
        }
        $this->assertSafeXml($content);

        return $content;
    }

    private function assertSafeXml(string $xml): void
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new ValidationAppError('ساختار XML فایل اکسل مجاز نیست.');
        }
    }

    /** @return list<string> */
    private function parseSharedStrings(string $xml): array
    {
        $strings = [];
        $reader = new XMLReader;
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $outer = $reader->readOuterXml();
                if ($outer === '') {
                    continue;
                }
                $this->assertSafeXml($outer);
                $inner = new XMLReader;
                $inner->XML($outer, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                $text = '';
                while ($inner->read()) {
                    if ($inner->nodeType === XMLReader::ELEMENT && $inner->localName === 't') {
                        $text .= $inner->readString();
                    }
                }
                $inner->close();
                $strings[] = $text;
                if (count($strings) > 200000) {
                    $reader->close();
                    throw new ValidationAppError('تعداد رشته‌های فایل اکسل بیش از حد مجاز است.');
                }
            }
        }
        $reader->close();

        return $strings;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return list<list<string>>
     */
    private function parseWorksheet(string $xml, array $sharedStrings): array
    {
        $rows = [];
        $reader = new XMLReader;
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                continue;
            }
            $rowXml = $reader->readOuterXml();
            if ($rowXml === '') {
                continue;
            }
            $this->assertSafeXml($rowXml);
            $rowReader = new XMLReader;
            $rowReader->XML($rowXml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $cells = [];
            $nextCol = 0;
            while ($rowReader->read()) {
                if ($rowReader->nodeType !== XMLReader::ELEMENT || $rowReader->localName !== 'c') {
                    continue;
                }
                $ref = (string) $rowReader->getAttribute('r');
                $type = (string) $rowReader->getAttribute('t');
                $colIndex = $ref !== '' ? self::columnIndexFromRef($ref) : $nextCol;
                if ($colIndex >= self::MAX_COLS) {
                    if ($rowReader->isEmptyElement) {
                        continue;
                    }
                    $rowReader->next();
                    continue;
                }
                $nextCol = $colIndex + 1;
                if ($rowReader->isEmptyElement) {
                    $cells[$colIndex] = '';
                    continue;
                }

                $rawValue = '';
                $inlineText = '';
                $inIs = false;
                while ($rowReader->read()) {
                    if ($rowReader->nodeType === XMLReader::END_ELEMENT && $rowReader->localName === 'c') {
                        break;
                    }
                    if ($rowReader->nodeType === XMLReader::ELEMENT) {
                        if ($rowReader->localName === 'is') {
                            $inIs = true;
                        } elseif ($rowReader->localName === 'v') {
                            $rawValue = $rowReader->readString();
                        } elseif ($rowReader->localName === 't' && ($inIs || $type === 'str')) {
                            $inlineText .= $rowReader->readString();
                        }
                    } elseif ($rowReader->nodeType === XMLReader::END_ELEMENT && $rowReader->localName === 'is') {
                        $inIs = false;
                    }
                }

                $value = match ($type) {
                    's' => (string) ($sharedStrings[(int) $rawValue] ?? ''),
                    'inlineStr' => $inlineText,
                    'b' => $rawValue === '1' ? '1' : '0',
                    default => $type === 'str' && $inlineText !== '' ? $inlineText : $rawValue,
                };
                $cells[$colIndex] = trim($value);
            }
            $rowReader->close();

            if ($cells !== []) {
                $maxCol = max(array_keys($cells));
                $row = [];
                for ($c = 0; $c <= $maxCol; $c++) {
                    $row[$c] = (string) ($cells[$c] ?? '');
                }
                $rows[] = $row;
            } else {
                $rows[] = [];
            }

            if (count($rows) > self::MAX_ROWS) {
                $reader->close();
                throw new ValidationAppError('تعداد سطرهای فایل بیش از سقف مجاز (۱۰۰۰ سخنران) است.');
            }
        }
        $reader->close();

        return $rows;
    }

    public static function columnIndexFromRef(string $ref): int
    {
        if (! preg_match('/^([A-Z]+)/i', $ref, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }

    public static function columnLetter(int $index): string
    {
        $n = $index + 1;
        $letters = '';
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(65 + $rem).$letters;
            $n = intdiv($n - 1, 26);
        }

        return $letters;
    }

    /** @param list<list<string|int|float|null>> $rows */
    public function buildCsv(array $rows): string
    {
        $out = "\xEF\xBB\xBF"; // BOM برای نمایش درست فارسی/عربی در Excel ویندوز
        foreach ($rows as $row) {
            $safe = [];
            foreach ($row as $cell) {
                if ($cell === null) {
                    $safe[] = '';
                    continue;
                }
                if (is_int($cell) || is_float($cell)) {
                    $safe[] = (string) $cell;
                    continue;
                }
                $str = (string) $cell;
                if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    $str = "'".$str;
                }
                $safe[] = $str;
            }
            $out .= implode(',', array_map(
                fn (string $v) => '"'.str_replace('"', '""', $v).'"',
                $safe,
            ))."\r\n";
        }

        return $out;
    }

    private static function xml(string $value): string
    {
        // فقط نویسه‌های مجاز در XML 1.0 نگه داشته می‌شوند (نیم‌فاصله و ZWJ حفظ می‌شوند).
        $clean = preg_replace('~[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]~u', '', $value) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function contentTypesXml(int $sheetCount): string
    {
        $overrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .$overrides
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            .'</Relationships>';
    }

    /** @param list<string> $names */
    private function appPropsXml(array $names): string
    {
        $titles = implode('', array_map(fn (string $n) => '<vt:lpstr>'.self::xml(mb_substr($n, 0, 31)).'</vt:lpstr>', $names));
        $count = count($names);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" '
            .'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            .'<Application>MAS</Application>'
            .'<TitlesOfParts><vt:vector size="'.$count.'" baseType="lpstr">'.$titles.'</vt:vector></TitlesOfParts>'
            .'</Properties>';
    }

    private function corePropsXml(): string
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            .'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
            .'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:creator>MAS</dc:creator>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.$now.'</dcterms:created>'
            .'</cp:coreProperties>';
    }

    /** @param list<array{name: string}> $sheets */
    private function workbookXml(array $sheets): string
    {
        $items = '';
        foreach ($sheets as $i => $sheet) {
            $id = $i + 1;
            $name = preg_replace('~[\\\\/?*\[\]:]~u', ' ', $sheet['name']) ?? $sheet['name'];
            $items .= '<sheet name="'.self::xml(mb_substr($name !== '' ? $name : 'Sheet'.$id, 0, 31)).'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$items.'</sheets></workbook>';
    }

    private function workbookRelsXml(int $sheetCount): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $rels .= '<Relationship Id="rId'.($sheetCount + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$rels.'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Tahoma"/><family val="2"/></font>'
            .'<font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Tahoma"/><family val="2"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF1D4ED8"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFD1D5DB"/></left><right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top><bottom style="thin"><color rgb="FFD1D5DB"/></bottom><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            .'<alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
            .'<alignment vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
            .'<alignment horizontal="center" vertical="center"/></xf>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    /** @param array{name: string, rtl?: bool, rows: list<list<string|int|float|null>>, widths?: list<int>, autofilter?: bool} $sheet */
    private function worksheetXml(array $sheet): string
    {
        $rows = $sheet['rows'];
        $rtl = (bool) ($sheet['rtl'] ?? true);
        $maxCols = 0;
        foreach ($rows as $row) {
            $maxCols = max($maxCols, count($row));
        }
        $widths = $sheet['widths'] ?? [];
        $colsXml = '';
        for ($c = 0; $c < $maxCols; $c++) {
            $w = max(8, min(60, (int) ($widths[$c] ?? 18)));
            $colNum = $c + 1;
            $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$w.'" customWidth="1"/>';
        }

        $rowsXml = '';
        foreach ($rows as $rIdx => $row) {
            $r = $rIdx + 1;
            $isHeader = $r === 1;
            $rowAttr = $isHeader ? ' ht="28" customHeight="1"' : '';
            $cellsXml = '';
            for ($c = 0; $c < $maxCols; $c++) {
                $ref = self::columnLetter($c).$r;
                $val = $row[$c] ?? null;
                if ($isHeader) {
                    $cellsXml .= '<c r="'.$ref.'" s="1" t="inlineStr"><is><t xml:space="preserve">'
                        .self::xml((string) ($val ?? '')).'</t></is></c>';
                } elseif (is_int($val) || is_float($val)) {
                    $cellsXml .= '<c r="'.$ref.'" s="3"><v>'.$val.'</v></c>';
                } else {
                    $cellsXml .= '<c r="'.$ref.'" s="2" t="inlineStr"><is><t xml:space="preserve">'
                        .self::xml((string) ($val ?? '')).'</t></is></c>';
                }
            }
            $rowsXml .= '<row r="'.$r.'"'.$rowAttr.'>'.$cellsXml.'</row>';
        }

        $lastRef = self::columnLetter(max(0, $maxCols - 1)).max(1, count($rows));
        $filter = (($sheet['autofilter'] ?? false) && count($rows) > 1)
            ? '<autoFilter ref="A1:'.$lastRef.'"/>'
            : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"'.($rtl ? ' rightToLeft="1"' : '').'/></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="20"/>'
            .($colsXml !== '' ? '<cols>'.$colsXml.'</cols>' : '')
            .'<sheetData>'.$rowsXml.'</sheetData>'
            .$filter
            .'</worksheet>';
    }
}
