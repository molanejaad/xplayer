<?php
declare(strict_types=1);

const BATCH_HEADERS = ['name', 'course', 'watermark', 'voice'];

function workbookZip(): ZipArchive
{
    if (!class_exists('ZipArchive')) {
        throw new DomainException('برای فایل اکسل، افزونهٔ zip را در PHP فعال کنید.');
    }
    return new ZipArchive();
}

function workbookXml(ZipArchive $zip, string $path, bool $optional = false): ?DOMDocument
{
    $file = $zip->statName($path);
    if (!$file && $optional) return null;
    if (!$file || $file['size'] > 4194304) {
        throw new DomainException('ساختار یا اندازهٔ فایل اکسل معتبر نیست.');
    }
    $xml = $zip->getFromName($path, 4194305);
    $document = new DOMDocument();
    if ($xml === false || strlen($xml) > 4194304 || stripos($xml, '<!DOCTYPE') !== false ||
        !@$document->loadXML($xml, LIBXML_NONET)) {
        throw new DomainException('خواندن داده‌های فایل اکسل ممکن نیست.');
    }
    return $document;
}

function workbookTexts(DOMElement $element): string
{
    $value = '';
    foreach ($element->getElementsByTagName('t') as $text) {
        if ($text->parentNode->localName !== 'rPh') $value .= $text->textContent;
    }
    return trim($value);
}

function readLicenseWorkbook(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 2097152 ||
        !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new DomainException('یک فایل .xlsx با حجم حداکثر ۲ مگابایت انتخاب کنید.');
    }
    return parseLicenseWorkbook($file['tmp_name']);
}

function parseLicenseWorkbook(string $path): array
{
    $zip = workbookZip();
    if ($zip->open($path, ZipArchive::CHECKCONS) !== true) {
        throw new DomainException('فایل انتخاب‌شده اکسل معتبر با فرمت .xlsx نیست.');
    }
    try {
        $workbook = workbookXml($zip, 'xl/workbook.xml');
        $relationships = workbookXml($zip, 'xl/_rels/workbook.xml.rels');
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
        $document = workbookXml($zip, $sheetPath);
        $shared = [];
        $strings = workbookXml($zip, 'xl/sharedStrings.xml', true);
        if ($strings) {
            foreach ($strings->getElementsByTagName('si') as $item) $shared[] = workbookTexts($item);
        }
        $rows = [];
        $hasHeader = false;
        foreach ($document->getElementsByTagName('row') as $line) {
            $number = (int) $line->getAttribute('r');
            $cells = array_fill_keys(['A', 'B', 'C', 'D'], '');
            foreach ($line->getElementsByTagName('c') as $cell) {
                if (!preg_match('/\A([A-D])\d+\z/', $cell->getAttribute('r'), $match)) continue;
                if ($cell->getElementsByTagName('f')->length > 0) {
                    throw new DomainException("ردیف $number شامل فرمول است. مقدار متنی یا عددی وارد کنید.");
                }
                $value = trim($cell->getElementsByTagName('v')->item(0)->textContent ?? '');
                $cells[$match[1]] = match ($cell->getAttribute('t')) {
                    's' => $shared[(int) $value] ?? '',
                    'inlineStr' => workbookTexts($cell),
                    default => $value,
                };
            }
            if (!$hasHeader) {
                if ($number !== 1 || array_values($cells) !== BATCH_HEADERS) {
                    throw new DomainException('سطر اول اکسل باید به‌ترتیب name، course، watermark و voice باشد.');
                }
                $hasHeader = true;
                continue;
            }
            if (!count(array_filter($cells, static fn(string $value): bool => $value !== ''))) continue;
            if (count($rows) >= LICENSE_BATCH_LIMIT) {
                throw new DomainException('فایل اکسل باید حداکثر ۱۰۰ ردیف لایسنس داشته باشد.');
            }
            $rows[] = ['row' => $number, 'name' => $cells['A'], 'course' => $cells['B'],
                'watermark' => $cells['C'], 'voice' => $cells['D']];
        }
        return $rows;
    } finally {
        $zip->close();
    }
}

function sendLicenseWorkbook(): never
{
    $zip = workbookZip();
    $file = tempnam(sys_get_temp_dir(), 'xplayer-xlsx-');
    if ($file === false) throw new DomainException('ساخت فایل اکسل ممکن نیست.');
    try {
        if ($zip->open($file, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            throw new DomainException('ساخت فایل اکسل ممکن نیست.');
        }
        $sheetNs = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $docNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $relNs = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $header = '';
        foreach (BATCH_HEADERS as $index => $column) {
            $cell = chr(65 + $index) . '1';
            $header .= '<c r="' . $cell . '" t="inlineStr"><is><t>' . $column . '</t></is></c>';
        }
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
            <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
            <Default Extension="xml" ContentType="application/xml"/>
            <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
            <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
            <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
            </Types>');
        $zip->addFromString('_rels/.rels', '<Relationships xmlns="' . $relNs . '"><Relationship Id="rId1" Type="' . $docNs . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="' . $relNs . '">
            <Relationship Id="rId1" Type="' . $docNs . '/worksheet" Target="worksheets/sheet1.xml"/>
            <Relationship Id="rId2" Type="' . $docNs . '/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="' . $sheetNs . '" xmlns:r="' . $docNs . '">
            <sheets><sheet name="Licenses" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/styles.xml', '<styleSheet xmlns="' . $sheetNs . '">
            <fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>
            <fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>
            <borders count="1"><border/></borders>
            <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
            <cellXfs count="2"><xf xfId="0" numFmtId="0" fontId="0" fillId="0" borderId="0"/>
            <xf xfId="0" numFmtId="49" fontId="0" fillId="0" borderId="0" applyNumberFormat="1"/></cellXfs>
            <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="' . $sheetNs . '">
            <cols><col min="1" max="4" width="25" style="1" customWidth="1"/></cols>
            <sheetData><row r="1">' . $header . '</row></sheetData></worksheet>');
        if (!$zip->close()) throw new DomainException('ساخت فایل اکسل ممکن نیست.');
        $content = file_get_contents($file);
        if ($content === false) throw new DomainException('خواندن قالب اکسل ممکن نیست.');
    } finally {
        unlink($file);
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="xplayer-licenses.xlsx"');
    echo $content;
    exit;
}
