<?php
declare(strict_types=1);

// Reads the first sheet of any .xlsx file as plain text, and writes simple ones.

const WORKBOOK_ROWS = 1000; // buyers in one file
const WORKBOOK_COLUMNS = 60;

const WORKBOOK_PART_BYTES = 12582912;

/** The parts of an .xlsx file (a zip archive) as [name => [compression, packed size, size, offset]]. PHP's zip extension is not needed. */
function workbookParts(string $data): array
{
    $broken = 'این فایل اکسل با فرمت .xlsx نیست. در اکسل «Save As» را بزنید، نوع فایل را Excel Workbook (.xlsx) بگذارید و دوباره انتخابش کنید.';
    $end = strrpos($data, "PK\5\6");
    if (!str_starts_with($data, "PK\3\4") || $end === false || strlen($data) < $end + 22) throw new DomainException($broken);
    ['count' => $count, 'at' => $at] = unpack('vcount/Vsize/Vat', $data, $end + 10);
    $parts = [];
    for ($i = 0; $i < min($count, 500); $i++) {
        if (substr($data, $at, 4) !== "PK\1\2" || strlen($data) < $at + 46) throw new DomainException($broken);
        $entry = unpack('vmethod/Vtime/Vcrc/Vpacked/Vsize/vname/vextra/vcomment/vdisk/vinner/Vouter/Voffset', $data, $at + 10);
        $parts[substr($data, $at + 46, $entry['name'])] = [$entry['method'], $entry['packed'], $entry['size'], $entry['offset']];
        $at += 46 + $entry['name'] + $entry['extra'] + $entry['comment'];
    }
    return $parts;
}

function workbookXml(string $data, array $parts, string $path, bool $optional = false): ?DOMDocument
{
    if (!isset($parts[$path]) && $optional) return null;
    [$method, $packed, $size, $offset] = $parts[$path] ?? [0, 0, 0, 0];
    $xml = false;
    if ($size > 0 && $size <= WORKBOOK_PART_BYTES && substr($data, $offset, 4) === "PK\3\4" && strlen($data) >= $offset + 30) {
        $local = unpack('vname/vextra', $data, $offset + 26);
        $xml = substr($data, $offset + 30 + $local['name'] + $local['extra'], $packed);
        if ($method === 8) $xml = @gzinflate($xml, WORKBOOK_PART_BYTES);
        elseif ($method !== 0) $xml = false;
    }
    $document = new DOMDocument();
    if ($xml === false || strlen($xml) !== $size || stripos($xml, '<!DOCTYPE') !== false || !@$document->loadXML($xml, LIBXML_NONET)) {
        throw new DomainException('خواندن داده‌های این فایل اکسل ممکن نیست. یک بار در اکسل بازش کنید، ذخیره کنید و دوباره بدهید.');
    }
    return $document;
}

/** Packs the parts of an .xlsx file, uncompressed. */
function workbookPack(array $parts): string
{
    $body = $directory = '';
    foreach ($parts as $name => $content) {
        // 0x5A21: 2025-01-01, a date that every zip program accepts.
        $head = pack('vvvvvVVVvv', 20, 0x0800, 0, 0, 0x5A21, crc32($content), strlen($content), strlen($content), strlen($name), 0);
        $directory .= "PK\1\2" . pack('v', 20) . $head . pack('vvvVV', 0, 0, 0, 0, strlen($body)) . $name;
        $body .= "PK\3\4" . $head . $name . $content;
    }
    return $body . $directory . "PK\5\6" . pack('vvvvVVv', 0, 0, count($parts), count($parts), strlen($directory), strlen($body), 0);
}

function workbookTexts(DOMElement $element): string
{
    $value = '';
    foreach ($element->getElementsByTagName('t') as $text) {
        if ($text->parentNode->localName !== 'rPh') $value .= $text->textContent;
    }
    return trim($value);
}

/** The uploaded file's first sheet, as a list of ['row' => number in Excel, 'cells' => [column => text]]; empty rows are left out. */
function readWorkbook(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new DomainException('فایل اکسل را انتخاب کنید.');
    if ($file['error'] !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 5242880 || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new DomainException('حجم فایل اکسل باید حداکثر ۵ مگابایت باشد.');
    }
    return parseWorkbook($file['tmp_name']);
}

function workbookColumn(string $letters): int
{
    $column = 0;
    foreach (str_split($letters) as $letter) $column = $column * 26 + ord($letter) - 64;
    return $column - 1;
}

function parseWorkbook(string $path): array
{
    $data = (string) file_get_contents($path);
    $parts = workbookParts($data);
    $workbook = workbookXml($data, $parts, 'xl/workbook.xml');
    $relationships = workbookXml($data, $parts, 'xl/_rels/workbook.xml.rels');
    $sheet = $workbook->getElementsByTagName('sheet')->item(0);
    $sheetId = $sheet ? $sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id') : '';
    $sheetPath = '';
    foreach ($relationships->getElementsByTagName('Relationship') as $relation) {
        if ($sheetId !== '' && $relation->getAttribute('Id') === $sheetId) {
            $target = ltrim($relation->getAttribute('Target'), '/');
            if (preg_match('~\A(?:xl/)?worksheets/[A-Za-z0-9_-]+\.xml\z~', $target)) {
                $sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
            }
            break;
        }
    }
    $document = workbookXml($data, $parts, $sheetPath);
    $shared = [];
    $strings = workbookXml($data, $parts, 'xl/sharedStrings.xml', true);
    if ($strings) {
        foreach ($strings->getElementsByTagName('si') as $item) $shared[] = workbookTexts($item);
    }
    $rows = [];
    $number = 0;
    foreach ($document->getElementsByTagName('row') as $line) {
        $number = (int) $line->getAttribute('r') ?: $number + 1;
        $cells = [];
        $column = -1;
        foreach ($line->getElementsByTagName('c') as $cell) {
            $column = preg_match('/\A([A-Z]{1,3})\d+\z/', $cell->getAttribute('r'), $match) ? workbookColumn($match[1]) : $column + 1;
            if ($column >= WORKBOOK_COLUMNS) continue;
            $value = trim($cell->getElementsByTagName('v')->item(0)->textContent ?? '');
            $type = $cell->getAttribute('t');
            $value = match ($type) {
                's' => $shared[(int) $value] ?? '', 'inlineStr' => workbookTexts($cell), 'e' => '',
                // A long number such as a mobile may be saved as 9.123456789E9.
                default => is_numeric($value) && stripos($value, 'e') !== false && $type !== 'str' ? number_format((float) $value, 0, '', '') : $value,
            };
            if ($value !== '' && preg_match('//u', $value)) $cells[$column] = textStart($value, 500);
        }
        if (!$cells) continue;
        if (count($rows) > WORKBOOK_ROWS) throw new DomainException('هر فایل حداکثر ۱۰۰۰ خریدار می‌تواند داشته باشد. فایل را چند تکه کنید و پشت سر هم بدهید.');
        $rows[] = ['row' => $number, 'cells' => $cells];
    }
    if (!$rows) throw new DomainException('این فایل خالی است.');
    return $rows;
}

/** Sends an Excel file with one sheet of texts, the first row being its titles. */
function sendWorkbook(string $name, array $rows): never
{
    $sheetNs = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $docNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $relNs = 'http://schemas.openxmlformats.org/package/2006/relationships';
    $lines = '';
    foreach (array_values($rows) as $index => $row) {
        $lines .= '<row r="' . ($index + 1) . '">';
        foreach (array_values($row) as $column => $text) {
            $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $text);
            $lines .= '<c r="' . chr(65 + $column) . ($index + 1) . '" s="1" t="inlineStr"><is><t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1) . '</t></is></c>';
        }
        $lines .= '</row>';
    }
    $parts['[Content_Types].xml'] = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
        <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
        <Default Extension="xml" ContentType="application/xml"/>
        <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
        <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
        <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
        </Types>';
    $parts['_rels/.rels'] = '<Relationships xmlns="' . $relNs . '"><Relationship Id="rId1" Type="' . $docNs . '/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    $parts['xl/_rels/workbook.xml.rels'] = '<Relationships xmlns="' . $relNs . '">
        <Relationship Id="rId1" Type="' . $docNs . '/worksheet" Target="worksheets/sheet1.xml"/>
        <Relationship Id="rId2" Type="' . $docNs . '/styles" Target="styles.xml"/></Relationships>';
    $parts['xl/workbook.xml'] = '<workbook xmlns="' . $sheetNs . '" xmlns:r="' . $docNs . '">
        <sheets><sheet name="Licenses" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $parts['xl/styles.xml'] = '<styleSheet xmlns="' . $sheetNs . '">
        <fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>
        <fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>
        <borders count="1"><border/></borders>
        <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
        <cellXfs count="2"><xf xfId="0" numFmtId="0" fontId="0" fillId="0" borderId="0"/>
        <xf xfId="0" numFmtId="49" fontId="0" fillId="0" borderId="0" applyNumberFormat="1"/></cellXfs>
        <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    $parts['xl/worksheets/sheet1.xml'] = '<worksheet xmlns="' . $sheetNs . '"><sheetViews><sheetView rightToLeft="1" workbookViewId="0"/></sheetViews>
        <cols><col min="1" max="2" width="25" style="1" customWidth="1"/><col min="3" max="4" width="58" style="1" customWidth="1"/></cols>
        <sheetData>' . $lines . '</sheetData></worksheet>';
    $content = workbookPack($parts);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $name . '.xlsx"');
    echo $content;
    exit;
}
