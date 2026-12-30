<?php
declare(strict_types=1);

const MARK_POSITIONS = [
    'top-right' => 'بالا راست', 'top-center' => 'بالا وسط', 'top-left' => 'بالا چپ',
    'middle-right' => 'وسط راست', 'middle-center' => 'وسط تصویر', 'middle-left' => 'وسط چپ',
    'bottom-right' => 'پایین راست', 'bottom-center' => 'پایین وسط', 'bottom-left' => 'پایین چپ',
];

const LICENSE_TAG_COLORS = [
    'قرمز' => 'red', 'نارنجی' => 'orange', 'زرد' => 'yellow',
    'سبز' => 'green', 'آبی' => 'blue', 'بنفش' => 'purple',
];

function markDefaults(): array
{
    // White text with a black outline (the players also change its colour as it moves): easy to read on any picture,
    // small enough not to get in the way of the lesson.
    return ['weight' => 600, 'size' => 18, 'stroke' => 1, 'stroke_color' => '#000000', 'color' => '#ffffff',
        'opacity' => 80];
}

/** One watermark text's look from the form: weight, size, outline, opacity and colors. */
function markStyle(array $mark): array
{
    $style = [
        'weight' => batchInt($mark['weight'] ?? null, 100, 900),
        'size' => batchInt($mark['size'] ?? null, 12, 72),
        'stroke' => batchInt($mark['stroke'] ?? null, 1, 6),
        'opacity' => batchInt(array_key_exists('opacity', $mark) ? $mark['opacity'] : 100, 50, 100),
    ];
    foreach (['color', 'stroke_color'] as $name) {
        $color = $mark[$name] ?? '';
        if (!is_string($color) || !preg_match('/\A#[a-f0-9]{6}\z/i', $color)) {
            throw new DomainException('رنگ واترمارک معتبر نیست.');
        }
        $style[$name] = $color;
    }
    return $style;
}

/** Where watermarks may show and how far from the edge, from the form. */
function markLayout(): array
{
    $positions = $_POST['mark_positions'] ?? [];
    if (!is_array($positions) || !$positions || count($positions) > count(MARK_POSITIONS) ||
        array_filter($positions, static fn($position) => !is_string($position) || !isset(MARK_POSITIONS[$position]))) {
        throw new DomainException('برای واترمارک دست‌کم یک مکان انتخاب کنید.');
    }
    return [
        'positions' => array_values(array_intersect(array_keys(MARK_POSITIONS), $positions)),
        'margin' => batchInt($_POST['mark_margin'] ?? '12', 0, 96),
    ];
}

/** The license's watermark texts. Once it has any, the watermark (texts and look) is fixed for good. */
function licenseMarkTexts(int $license): array
{
    return json_decode(row('SELECT texts FROM license_watermarks WHERE license_id=?', [$license])['texts'] ?? '[]', true) ?: [];
}

/** A watermark text as it is compared: capital letters, Persian digits, spaces and invisible characters make no difference. */
function markForm(string $text): string
{
    $text = strtr(strtolower(otpDigits($text)), ['ي' => 'ی', 'ك' => 'ک']);
    return (string) preg_replace('/[\s\x{200b}-\x{200f}\x{202a}-\x{202e}\x{2066}-\x{2069}\x{feff}]+/u', '', $text);
}

/** Every watermark text this publisher's licenses have (test licenses that ran out aside): compared form => the license's title. */
function usedMarks(int $publisher, int $except = 0): array
{
    $used = [];
    foreach (query('SELECT n.label,w.texts FROM licenses n JOIN license_watermarks w ON w.license_id=n.id LEFT JOIN license_options o ON o.license_id=n.id
        WHERE n.publisher_id=? AND n.id<>? AND (o.test_expires_at IS NULL OR o.test_expires_at>?)', [$publisher, $except, time()]) as $row) {
        foreach (json_decode($row['texts'], true) ?: [] as $text) $used[markForm((string) $text)] ??= $row['label'];
    }
    return $used;
}

/** The text itself, or with #2, #3… after it when another license has it. Adds what it returns to $used. */
function freeMark(string $text, array &$used): string
{
    $free = $text;
    for ($number = 2; isset($used[markForm($free)]); $number++) {
        preg_match('/\A.{0,170}/us', $text, $start);
        $free = $start[0] . '#' . $number;
    }
    $used[markForm($free)] = '';
    return $free;
}

/** The license form's options; with $locked the watermark was set earlier and nothing about it is read. */
function readLicenseOptions(string $previousTags = '', bool $locked = false): array
{
    $allowedTags = array_merge(array_keys(LICENSE_TAG_COLORS), batchSplit($previousTags));
    $tags = $_POST['license_tags'] ?? [];
    if (!is_array($tags) || array_filter($tags, static fn($tag) => !is_string($tag) || !in_array($tag, $allowedTags, true))) {
        throw new DomainException('تگ‌ها را از گزینه‌های لایسنس انتخاب کنید.');
    }
    $tagList = implode(',', array_values(array_unique($tags)));
    if (preg_match_all('/./us', $tagList) > 300) {
        throw new DomainException('برای افزودن تگ رنگی، تعدادی از تگ‌های قبلی را بردارید.');
    }
    $settings = [
        'tag' => $tagList,
        'test' => isset($_POST['test_license']),
        'offline_days' => batchInt($_POST['offline_days'] ?? '0', 0, 30),
        'watermark' => null,
    ];
    if ($locked) return $settings;
    $positions = $_POST['mark_positions'] ?? [];
    $rows = $_POST['marks'] ?? [];
    if (!is_array($positions) || !$positions || count($positions) > count(MARK_POSITIONS) ||
        array_filter($positions, static fn($position) => !is_string($position) || !isset(MARK_POSITIONS[$position])) ||
        !is_array($rows) || count($rows) > 5) {
        throw new DomainException('بین یک تا نه مکان و حداکثر پنج واترمارک انتخاب کنید.');
    }
    $texts = [];
    $styles = [];
    foreach ($rows as $mark) {
        if (!is_array($mark)) throw new DomainException('واترمارک معتبر نیست.');
        $text = $mark['text'] ?? '';
        if (!is_string($text) || strlen($text) > 720 || preg_match_all('/./us', $text) > 180) {
            throw new DomainException('متن واترمارک حداکثر ۱۸۰ حرف است.');
        }
        if (trim($text) === '') continue;
        // Phrases of the license form itself that got pasted beside a watermark: cut them off and keep the buyer's text
        // (the page does the same as you type; this is for anything that slips past it).
        $cut = null;
        foreach (['وزن قلم', 'رنگ دورخط', 'حذف این متن', 'جای نمایش روی ویدئو', 'تنظیمات واترمارک', 'هر بستر',
            'می‌تواند ببیند', 'تعداد دستگاه', 'خالی بماند', 'بدون واترمارک', 'هر چند ثانیه', 'نشان داده می‌شود',
            'دسترسی به دوره', 'نام یا عنوان لایسنس', 'خلاصهٔ دسترسی', 'لایسنس فعال است', 'ذخیرهٔ تغییرات'] as $word) {
            $at = strpos($text, $word);
            if ($at !== false && ($cut === null || $at < $cut)) $cut = $at;
        }
        if ($cut !== null) {
            $text = preg_replace('/[\s،,.؛;:\-–—]+$/u', '', substr($text, 0, $cut)) ?? '';
            if (preg_match_all('/\S/u', $text) < 3) {
                throw new DomainException('متن واترمارک را دوباره بنویسید؛ فقط نام یا شمارهٔ خریدار.');
            }
        }
        if (preg_match_all('/\S/u', $text) < 3) {
            throw new DomainException('متن واترمارک باید دست‌کم ۳ حرف باشد.');
        }
        $texts[] = trim($text);
        $styles[] = markStyle($mark);
    }
    // Every license made in the panel carries a watermark: without one a screen recording can't be traced to its buyer.
    if (!$texts) {
        throw new DomainException('متن واترمارک را بنویسید؛ دست‌کم ۳ حرف، مثلاً نام و شمارهٔ خریدار.');
    }
    $settings['watermark'] = [
        'interval' => batchInt($_POST['watermark_interval'] ?? '15', 5, 120),
        'texts' => $texts,
        'appearance' => [
            'positions' => array_values(array_intersect(array_keys(MARK_POSITIONS), $positions)),
            'margin' => batchInt($_POST['mark_margin'] ?? '12', 0, 96),
            'styles' => $styles,
        ],
    ];
    return $settings;
}

function saveLicenseOptions(int $publisher, int $id, array $settings): void
{
    $previous = row('SELECT test_expires_at FROM license_options WHERE license_id=?', [$id]);
    $expires = null;
    if ($settings['test']) {
        $expires = $previous['test_expires_at'] ?? (time() + 7 * 86400);
        if (!$previous || $previous['test_expires_at'] === null) {
            query('UPDATE license_options o JOIN licenses n ON n.id=o.license_id
                SET o.test_expires_at=UNIX_TIMESTAMP() WHERE n.publisher_id=? AND o.test_expires_at>UNIX_TIMESTAMP()',
                [$publisher]);
        }
    }
    query('INSERT INTO license_options (license_id,tag,test_expires_at,offline_days)
        VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE tag=VALUES(tag),test_expires_at=VALUES(test_expires_at),offline_days=VALUES(offline_days)',
        [$id, $settings['tag'], $expires, $settings['offline_days']]);
    $mark = $settings['watermark'];
    if ($mark === null) return;
    // A watermark points to one buyer. Of several texts one must be this license's own; the others may be a brand name.
    $used = usedMarks($publisher, $id);
    $shared = array_filter($mark['texts'], static fn (string $text): bool => isset($used[markForm($text)]));
    if (count($shared) === count($mark['texts'])) {
        $text = reset($shared);
        throw new DomainException("واترمارک «\u{2068}$text\u{2069}» تکراری است و لایسنس «\u{2068}" . $used[markForm($text)] .
            "\u{2069}» آن را دارد. واترمارک هر لایسنس باید مخصوص خودش باشد؛ آن را عوض کنید یا آخرش یک حرف یا علامت مثل # بگذارید.");
    }
    query('UPDATE license_options SET watermark_options=? WHERE license_id=?', [json_encode($mark['appearance'], JSON_THROW_ON_ERROR), $id]);
    query('INSERT INTO license_watermarks (license_id,texts,interval_seconds) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE texts=VALUES(texts),interval_seconds=VALUES(interval_seconds)',
        [$id, json_encode($mark['texts'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $mark['interval']]);
}
