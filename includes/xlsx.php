<?php
/**
 * Pure-PHP .xlsx (Office Open XML) Reader & Writer.
 * Works with standard PHP extensions (ZipArchive + DOMDocument/SimpleXML),
 * with a pure-PHP uncompressed ZIP fallback if ZipArchive is unavailable.
 */

/**
 * Read all worksheets from an .xlsx file.
 *
 * @return array<string, array<int, array<int, string>>> Map of sheet name => 2D rows (0-indexed).
 * @throws RuntimeException When the file is unreadable or not a valid .xlsx archive.
 */
function xlsx_read(string $filePath): array
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        throw new RuntimeException('تعذر قراءة ملف الإكسيل المرفوع.');
    }

    $entries = xlsx_zip_extract($filePath);
    if (!isset($entries['xl/workbook.xml'])) {
        throw new RuntimeException('الملف المرفوع ليس ملف إكسيل (.xlsx) صالحاً.');
    }

    $sharedStrings = isset($entries['xl/sharedStrings.xml'])
        ? xlsx_parse_shared_strings($entries['xl/sharedStrings.xml'])
        : [];

    $dateStyleMap = isset($entries['xl/styles.xml'])
        ? xlsx_parse_date_styles($entries['xl/styles.xml'])
        : [];

    $rels = isset($entries['xl/_rels/workbook.xml.rels'])
        ? xlsx_parse_rels($entries['xl/_rels/workbook.xml.rels'])
        : [];

    $wbXml = xlsx_load_xml($entries['xl/workbook.xml']);
    $sheets = [];

    $sheetNodes = $wbXml->xpath('//*[local-name()="sheet"]') ?: [];
    $idx = 0;
    foreach ($sheetNodes as $sheetNode) {
        $idx++;
        $attrs = $sheetNode->attributes();
        $name = (string) ($attrs['name'] ?? ('Sheet' . $idx));
        $rAttrs = $sheetNode->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $rId = (string) ($rAttrs['id'] ?? '');

        $target = $rels[$rId] ?? ('worksheets/sheet' . $idx . '.xml');
        $target = ltrim($target, '/');
        if (!str_starts_with($target, 'xl/')) {
            $target = 'xl/' . $target;
        }

        if (!isset($entries[$target])) {
            continue;
        }

        $sheets[$name] = xlsx_parse_sheet($entries[$target], $sharedStrings, $dateStyleMap);
    }

    if (!$sheets) {
        throw new RuntimeException('لم يتم العثور على أي أوراق عمل داخل ملف الإكسيل.');
    }

    return $sheets;
}

/**
 * Build a multi-sheet .xlsx binary string.
 *
 * Each sheet entry in $sheets is:
 * [
 *   'name' => string,
 *   'rows' => array<int, array<int, string|int|float|null>>,
 *   'header_rows' => int (default 1),
 *   'hint_rows' => array<int> (0-indexed row indices to highlight subtly),
 *   'col_widths' => array<int, int> (optional column widths),
 *   'rtl' => bool (default true),
 * ]
 */
function xlsx_build(array $sheets): string
{
    if (!$sheets) {
        throw new InvalidArgumentException('At least one sheet is required.');
    }

    $files = [];
    $sheetOverrides = '';
    $wbRels = '';
    $wbSheets = '';
    $usedNames = [];

    foreach (array_values($sheets) as $i => $sheet) {
        $n = $i + 1;
        $rawName = (string) ($sheet['name'] ?? ('Sheet' . $n));
        $name = xlsx_sanitize_sheet_name($rawName, $usedNames);
        $usedNames[] = mb_strtolower($name);

        $files["xl/worksheets/sheet{$n}.xml"] = xlsx_build_sheet_xml($sheet);
        $sheetOverrides .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wbRels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        $wbSheets .= '<sheet name="' . xlsx_xml_esc($name) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
    }

    $stylesRelId = count($sheets) + 1;
    $wbRels .= '<Relationship Id="rId' . $stylesRelId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

    $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . $sheetOverrides
        . '</Types>';

    $files['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $files['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . $wbRels
        . '</Relationships>';

    $files['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>' . $wbSheets . '</sheets>'
        . '</workbook>';

    $files['xl/styles.xml'] = xlsx_build_styles_xml();

    return xlsx_zip_build($files);
}

/**
 * Send an .xlsx file as a browser download and exit.
 */
function xlsx_download(string $filename, array $sheets): void
{
    $binary = xlsx_build($sheets);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
    header('Content-Length: ' . strlen($binary));
    header('Cache-Control: max-age=0');
    echo $binary;
    exit;
}

/* ---------------- Internal XML & Date Helpers ---------------- */

function xlsx_load_xml(string $xml): SimpleXMLElement
{
    $prev = libxml_use_internal_errors(true);
    $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if ($doc === false) {
        throw new RuntimeException('ملف XML داخل شيت الإكسيل تالف أو غير صالح.');
    }
    return $doc;
}

function xlsx_parse_shared_strings(string $xml): array
{
    $doc = xlsx_load_xml($xml);
    $strings = [];
    foreach ($doc->xpath('//*[local-name()="si"]') ?: [] as $si) {
        $text = '';
        foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) {
            $text .= (string) $t;
        }
        $strings[] = $text;
    }
    return $strings;
}

function xlsx_parse_rels(string $xml): array
{
    $doc = xlsx_load_xml($xml);
    $map = [];
    foreach ($doc->xpath('//*[local-name()="Relationship"]') ?: [] as $rel) {
        $attrs = $rel->attributes();
        $id = (string) ($attrs['Id'] ?? '');
        $target = (string) ($attrs['Target'] ?? '');
        if ($id !== '' && $target !== '') {
            $map[$id] = $target;
        }
    }
    return $map;
}

/**
 * Identify which cellXf style indices correspond to date or time formats.
 *
 * @return array<int, string> style index => 'date' | 'time' | 'datetime'
 */
function xlsx_parse_date_styles(string $xml): array
{
    $doc = xlsx_load_xml($xml);
    $customFmts = [];
    foreach ($doc->xpath('//*[local-name()="numFmt"]') ?: [] as $nf) {
        $a = $nf->attributes();
        $customFmts[(int) $a['numFmtId']] = (string) $a['formatCode'];
    }

    $builtinDates = [14, 15, 16, 17, 22];
    $builtinTimes = [18, 19, 20, 21, 45, 46, 47];

    $map = [];
    $xfs = $doc->xpath('//*[local-name()="cellXfs"]/*[local-name()="xf"]') ?: [];
    foreach ($xfs as $idx => $xf) {
        $fmtId = (int) ($xf->attributes()['numFmtId'] ?? 0);
        if (in_array($fmtId, $builtinDates, true)) {
            $map[$idx] = ($fmtId === 22) ? 'datetime' : 'date';
        } elseif (in_array($fmtId, $builtinTimes, true)) {
            $map[$idx] = 'time';
        } elseif (isset($customFmts[$fmtId])) {
            $code = strtolower(preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $customFmts[$fmtId]));
            $hasDate = (bool) preg_match('/[yd]/', $code);
            $hasTime = (bool) preg_match('/[hs]/', $code);
            if ($hasDate && $hasTime) {
                $map[$idx] = 'datetime';
            } elseif ($hasDate) {
                $map[$idx] = 'date';
            } elseif ($hasTime) {
                $map[$idx] = 'time';
            }
        }
    }
    return $map;
}

function xlsx_parse_sheet(string $xml, array $sharedStrings, array $dateStyles): array
{
    $doc = xlsx_load_xml($xml);
    $rows = [];
    $maxCols = 0;

    foreach ($doc->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [] as $rowNode) {
        $rowArr = [];
        $fallbackCol = 0;

        foreach ($rowNode->xpath('./*[local-name()="c"]') ?: [] as $cell) {
            $attrs = $cell->attributes();
            $ref = (string) ($attrs['r'] ?? '');
            $colIdx = $ref !== '' ? xlsx_col_index($ref) : $fallbackCol;
            $fallbackCol = $colIdx + 1;

            $type = (string) ($attrs['t'] ?? '');
            $styleIdx = isset($attrs['s']) ? (int) $attrs['s'] : -1;

            $value = '';
            if ($type === 's') {
                $v = (string) ($cell->xpath('./*[local-name()="v"]')[0] ?? '');
                $value = $sharedStrings[(int) $v] ?? '';
            } elseif ($type === 'inlineStr') {
                foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                    $value .= (string) $t;
                }
            } elseif ($type === 'b') {
                $v = (string) ($cell->xpath('./*[local-name()="v"]')[0] ?? '0');
                $value = $v === '1' ? '1' : '0';
            } else {
                $vNode = $cell->xpath('./*[local-name()="v"]');
                $value = $vNode ? (string) $vNode[0] : '';
                if ($value !== '' && is_numeric($value) && isset($dateStyles[$styleIdx])) {
                    $value = xlsx_serial_to_string((float) $value, $dateStyles[$styleIdx]);
                }
            }

            $rowArr[$colIdx] = trim($value);
            if ($colIdx + 1 > $maxCols) {
                $maxCols = $colIdx + 1;
            }
        }

        if (!$rowArr) {
            continue;
        }
        $rowIdx = (int) ($rowNode->attributes()['r'] ?? (count($rows) + 1)) - 1;
        $rows[$rowIdx] = $rowArr;
    }

    if (!$rows) {
        return [];
    }

    $maxRow = max(array_keys($rows));
    $normalized = [];
    for ($r = 0; $r <= $maxRow; $r++) {
        $line = [];
        $hasContent = false;
        for ($c = 0; $c < $maxCols; $c++) {
            $val = $rows[$r][$c] ?? '';
            if ($val !== '') {
                $hasContent = true;
            }
            $line[] = $val;
        }
        if ($hasContent) {
            $normalized[] = $line;
        }
    }

    return $normalized;
}

/**
 * Convert Excel cell coordinate like "AB12" to 0-based column index.
 */
function xlsx_col_index(string $ref): int
{
    if (!preg_match('/^([A-Z]+)/i', $ref, $m)) {
        return 0;
    }
    $letters = strtoupper($m[1]);
    $index = 0;
    for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
        $index = $index * 26 + (ord($letters[$i]) - 64);
    }
    return $index - 1;
}

/**
 * Convert 0-based column index to Excel column letters (0 -> A, 25 -> Z, 26 -> AA).
 */
function xlsx_col_letter(int $index): string
{
    $letter = '';
    $index++;
    while ($index > 0) {
        $rem = ($index - 1) % 26;
        $letter = chr(65 + $rem) . $letter;
        $index = intdiv($index - 1, 26);
    }
    return $letter;
}

/**
 * Convert Excel 1900-system serial date/time to Y-m-d or H:i.
 */
function xlsx_serial_to_string(float $serial, string $kind): string
{
    if ($kind === 'time' || ($serial >= 0 && $serial < 1)) {
        $fraction = $serial - floor($serial);
        $totalMinutes = (int) round($fraction * 1440);
        if ($totalMinutes >= 1440) {
            $totalMinutes %= 1440;
        }
        return sprintf('%02d:%02d', intdiv($totalMinutes, 60), $totalMinutes % 60);
    }

    // Excel treats 1900 as a leap year (serial 60 = Feb 29, 1900)
    $days = (int) floor($serial);
    if ($days > 59) {
        $days -= 1;
    }
    $base = new DateTimeImmutable('1899-12-31', new DateTimeZone('UTC'));
    $dt = $base->modify('+' . $days . ' days');
    if ($kind === 'datetime') {
        $fraction = $serial - floor($serial);
        $totalSeconds = (int) round($fraction * 86400);
        return $dt->format('Y-m-d') . ' ' . gmdate('H:i:s', $totalSeconds);
    }
    return $dt->format('Y-m-d');
}

function xlsx_sanitize_sheet_name(string $name, array $usedLower): string
{
    $clean = preg_replace('/[:\\\\\/\?\*\[\]]/', '_', trim($name)) ?: 'Sheet';
    $clean = mb_substr($clean, 0, 31);
    $candidate = $clean;
    $suffix = 2;
    while (in_array(mb_strtolower($candidate), $usedLower, true)) {
        $tag = '_' . $suffix++;
        $candidate = mb_substr($clean, 0, 31 - mb_strlen($tag)) . $tag;
    }
    return $candidate;
}

function xlsx_xml_esc(string $value): string
{
    $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value);
    return htmlspecialchars((string) $clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function xlsx_build_styles_xml(): string
{
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="@"/></numFmts>'
        . '<fonts count="3">'
        . '<font><sz val="11"/><name val="Arial"/><color rgb="FF1F2937"/></font>'
        . '<font><b/><sz val="11"/><name val="Arial"/><color rgb="FFFFFFFF"/></font>'
        . '<font><b/><sz val="11"/><name val="Arial"/><color rgb="FF1E3A8A"/></font>'
        . '</fonts>'
        . '<fills count="4">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E2430"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border>'
        . '<left style="thin"><color rgb="FFD1D5DB"/></left>'
        . '<right style="thin"><color rgb="FFD1D5DB"/></right>'
        . '<top style="thin"><color rgb="FFD1D5DB"/></top>'
        . '<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
        . '<diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '</cellXfs>'
        . '</styleSheet>';
}

function xlsx_build_sheet_xml(array $sheet): string
{
    $rows = $sheet['rows'] ?? [];
    $headerRows = (int) ($sheet['header_rows'] ?? 1);
    $hintRows = $sheet['hint_rows'] ?? [];
    $rtl = $sheet['rtl'] ?? true;
    $customWidths = $sheet['col_widths'] ?? [];

    $maxCols = 0;
    $autoWidths = [];
    foreach ($rows as $row) {
        $count = count($row);
        if ($count > $maxCols) {
            $maxCols = $count;
        }
        foreach (array_values($row) as $c => $val) {
            $len = mb_strlen((string) $val);
            $autoWidths[$c] = max($autoWidths[$c] ?? 12, min(55, $len + 5));
        }
    }

    $colsXml = '';
    if ($maxCols > 0) {
        $colsXml = '<cols>';
        for ($c = 0; $c < $maxCols; $c++) {
            $w = $customWidths[$c] ?? $autoWidths[$c] ?? 16;
            $colsXml .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $w . '" customWidth="1"/>';
        }
        $colsXml .= '</cols>';
    }

    $rowsXml = '';
    foreach (array_values($rows) as $rIdx => $row) {
        $rNum = $rIdx + 1;
        $isHeader = $rIdx < $headerRows;
        $isHint = in_array($rIdx, $hintRows, true);
        $ht = $isHeader ? ' ht="26" customHeight="1"' : '';
        $rowsXml .= '<row r="' . $rNum . '"' . $ht . '>';

        foreach (array_values($row) as $cIdx => $val) {
            $ref = xlsx_col_letter($cIdx) . $rNum;
            $strVal = (string) ($val ?? '');

            if ($isHeader) {
                $style = 1;
            } elseif ($isHint) {
                $style = 2;
            } else {
                $style = 3; // text format preserves leading zeros in phone/student_no/times
            }

            if (!$isHeader && !$isHint && is_int($val)) {
                $rowsXml .= '<c r="' . $ref . '" s="0"><v>' . $val . '</v></c>';
            } elseif (!$isHeader && !$isHint && is_float($val)) {
                $rowsXml .= '<c r="' . $ref . '" s="0"><v>' . $val . '</v></c>';
            } else {
                $rowsXml .= '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">'
                    . xlsx_xml_esc($strVal) . '</t></is></c>';
            }
        }
        $rowsXml .= '</row>';
    }

    $rtlAttr = $rtl ? ' rightToLeft="1"' : '';
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView' . $rtlAttr . ' workbookViewId="0"/></sheetViews>'
        . $colsXml
        . '<sheetData>' . $rowsXml . '</sheetData>'
        . '</worksheet>';
}

/* ---------------- ZIP Extract / Build (with pure-PHP fallback) ---------------- */

function xlsx_zip_extract(string $filePath): array
{
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('تعذر فتح ملف .xlsx (تأكد أنه ملف إكسيل غير تالف).');
        }
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $content = $zip->getFromIndex($i);
            if ($name !== false && $content !== false) {
                $entries[$name] = $content;
            }
        }
        $zip->close();
        return $entries;
    }

    return xlsx_zip_extract_pure_php($filePath);
}

/**
 * Minimal pure-PHP ZIP reader fallback (handles stored and deflated entries).
 */
function xlsx_zip_extract_pure_php(string $filePath): array
{
    $data = file_get_contents($filePath);
    if ($data === false || strlen($data) < 22) {
        throw new RuntimeException('ملف الإكسيل فارغ أو تالف.');
    }

    $eocdPos = strrpos($data, "\x50\x4b\x05\x06");
    if ($eocdPos === false) {
        throw new RuntimeException('الملف المرفوع ليس أرشيف ZIP/XLSX صالحاً.');
    }

    $eocd = unpack('vtotal/VcdSize/VcdOffset', substr($data, $eocdPos + 10, 10));
    $offset = $eocd['cdOffset'];
    $entries = [];

    for ($i = 0; $i < $eocd['total']; $i++) {
        if (substr($data, $offset, 4) !== "\x50\x4b\x01\x02") {
            break;
        }
        $hdr = unpack('vmethod/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdisk/vintAttr/VextAttr/VlocalOffset', substr($data, $offset + 10, 36));
        $name = substr($data, $offset + 46, $hdr['nameLen']);
        $offset += 46 + $hdr['nameLen'] + $hdr['extraLen'] + $hdr['commentLen'];

        $loc = $hdr['localOffset'];
        if (substr($data, $loc, 4) !== "\x50\x4b\x03\x04") {
            continue;
        }
        $locHdr = unpack('vnameLen/vextraLen', substr($data, $loc + 26, 4));
        $payload = substr($data, $loc + 30 + $locHdr['nameLen'] + $locHdr['extraLen'], $hdr['compSize']);

        if ($hdr['method'] === 0) {
            $entries[$name] = $payload;
        } elseif ($hdr['method'] === 8 && function_exists('gzinflate')) {
            $inflated = @gzinflate($payload);
            if ($inflated !== false) {
                $entries[$name] = $inflated;
            }
        }
    }

    return $entries;
}

function xlsx_zip_build(array $files): string
{
    if (class_exists('ZipArchive')) {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($tmp === false) {
            throw new RuntimeException('تعذر إنشاء ملف مؤقت.');
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new RuntimeException('تعذر إنشاء أرشيف .xlsx.');
        }
        foreach ($files as $path => $content) {
            $zip->addFromString($path, $content);
        }
        $zip->close();
        $binary = file_get_contents($tmp);
        @unlink($tmp);
        if ($binary === false) {
            throw new RuntimeException('تعذر قراءة ملف .xlsx الناتج.');
        }
        return $binary;
    }

    // Pure-PHP ZIP builder (deflate if zlib available, else store)
    $useDeflate = function_exists('gzdeflate');
    $out = '';
    $cd = '';
    $count = 0;

    foreach ($files as $name => $content) {
        $count++;
        $crc = crc32($content);
        $uncompLen = strlen($content);
        $comp = $useDeflate ? gzdeflate($content, 6) : $content;
        $method = $useDeflate ? 8 : 0;
        $compLen = strlen($comp);
        $nameLen = strlen($name);
        $localOffset = strlen($out);

        $out .= "\x50\x4b\x03\x04"
            . pack('vvvvvVVVvv', 20, 0x0800, $method, 0, 0, $crc, $compLen, $uncompLen, $nameLen, 0)
            . $name . $comp;

        $cd .= "\x50\x4b\x01\x02"
            . pack('vvvvvvVVVvvvvvVV', 20, 20, 0x0800, $method, 0, 0, $crc, $compLen, $uncompLen, $nameLen, 0, 0, 0, 0, 0, $localOffset)
            . $name;
    }

    $cdOffset = strlen($out);
    $cdSize = strlen($cd);
    $eocd = "\x50\x4b\x05\x06" . pack('vvvvVVv', 0, 0, $count, $count, $cdSize, $cdOffset, 0);
    return $out . $cd . $eocd;
}
