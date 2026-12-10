<?php
declare(strict_types=1);

const MARK_POSITIONS = [
    'top-right' => 'بالا راست', 'top-center' => 'بالا وسط', 'top-left' => 'بالا چپ',
    'middle-right' => 'وسط راست', 'middle-center' => 'وسط تصویر', 'middle-left' => 'وسط چپ',
    'bottom-right' => 'پایین راست', 'bottom-center' => 'پایین وسط', 'bottom-left' => 'پایین چپ',
];

function markDefaults(): array
{
    return ['weight' => 600, 'size' => 18, 'stroke' => 1, 'stroke_color' => '#15100d', 'color' => '#ffffff'];
}

function readLicenseOptions(): array
{
    $tags = array_values(array_unique(batchSplit(field('license_tag', 300, false))));
    if (count($tags) > 5 || array_filter($tags, static fn(string $tag) => preg_match_all('/./us', $tag) > 59)) {
        throw new DomainException('حداکثر پنج تگ با حداکثر ۵۹ حرف برای هر تگ وارد کنید.');
    }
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
        $style = [
            'weight' => batchInt($mark['weight'] ?? null, 100, 900),
            'size' => batchInt($mark['size'] ?? null, 10, 72),
            'stroke' => batchInt($mark['stroke'] ?? null, 0, 6),
        ];
        foreach (['color', 'stroke_color'] as $name) {
            $color = $mark[$name] ?? '';
            if (!is_string($color) || !preg_match('/\A#[a-f0-9]{6}\z/i', $color)) {
                throw new DomainException('رنگ واترمارک معتبر نیست.');
            }
            $style[$name] = $color;
        }
        $texts[] = trim($text);
        $styles[] = $style;
    }
    return [
        'tag' => implode(',', $tags),
        'test' => isset($_POST['test_license']),
        'offline_days' => batchInt($_POST['offline_days'] ?? '0', 0, 30),
        'allow_recording' => isset($_POST['allow_recording']),
        'interval' => batchInt($_POST['watermark_interval'] ?? '15', 5, 120),
        'texts' => $texts,
        'appearance' => [
            'positions' => array_values(array_intersect(array_keys(MARK_POSITIONS), $positions)),
            'margin' => batchInt($_POST['mark_margin'] ?? '12', 0, 96),
            'styles' => $styles,
        ],
    ];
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
    query('INSERT INTO license_options (license_id,tag,test_expires_at,offline_days,allow_recording,watermark_options)
        VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE tag=VALUES(tag),test_expires_at=VALUES(test_expires_at),
        offline_days=VALUES(offline_days),allow_recording=VALUES(allow_recording),watermark_options=VALUES(watermark_options)',
        [$id, $settings['tag'], $expires, $settings['offline_days'], (int) $settings['allow_recording'],
            json_encode($settings['appearance'], JSON_THROW_ON_ERROR)]);
    query('INSERT INTO license_watermarks (license_id,texts,interval_seconds) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE texts=VALUES(texts),interval_seconds=VALUES(interval_seconds)',
        [$id, json_encode($settings['texts'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $settings['interval']]);
}
