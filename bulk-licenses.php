<?php
declare(strict_types=1);

require_once __DIR__ . '/license-options.php';

const LICENSE_BATCH_LIMIT = 100;

function batchDefaults(int $publisher): array
{
    $current = row('SELECT * FROM publisher_license_defaults WHERE publisher_id=?', [$publisher]) ?? ['web_device_limit' => 1, 'android_device_limit' => 1, 'windows_device_limit' => 1, 'total_device_limit' => 3,
        'enabled' => 1, 'watermark_interval' => 15, 'offline_days' => 0, 'watermark_options' => null];
    $current += ['show_other_courses' => 0];
    // The watermark look every new license starts with: positions, edge margin and one text style.
    $saved = json_decode($current['watermark_options'] ?? 'null', true);
    $current['appearance'] = [
        'positions' => $saved['positions'] ?? array_keys(MARK_POSITIONS),
        'margin' => $saved['margin'] ?? 12,
        'style' => ($saved['style'] ?? []) + markDefaults(),
    ];
    unset($current['watermark_options']);
    return $current;
}

/** The licenses page's default settings: devices, watermark look and offline days. */
function saveLicenseDefaults(int $publisher): void
{
    $web = batchInt($_POST['web_device_limit'] ?? null, 0, 9);
    $android = batchInt($_POST['android_device_limit'] ?? null, 0, 9);
    $windows = batchInt($_POST['windows_device_limit'] ?? null, 0, 9);
    $total = batchInt($_POST['total_device_limit'] ?? null, 1, 9);
    $interval = batchInt($_POST['watermark_interval'] ?? null, 5, 120);
    $offline = batchInt($_POST['offline_days'] ?? null, 0, 30);
    $style = $_POST['mark_style'] ?? null;
    if (!is_array($style)) throw new DomainException('ظاهر واترمارک معتبر نیست.');
    $appearance = markLayout() + ['style' => markStyle($style)];
    query('INSERT INTO publisher_license_defaults (publisher_id,device_limit,web_device_limit,android_device_limit,windows_device_limit,
        total_device_limit,enabled,watermark_interval,offline_days,watermark_options,show_other_courses) VALUES (?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE device_limit=VALUES(device_limit),web_device_limit=VALUES(web_device_limit),
        android_device_limit=VALUES(android_device_limit),windows_device_limit=VALUES(windows_device_limit),
        total_device_limit=VALUES(total_device_limit),enabled=VALUES(enabled),watermark_interval=VALUES(watermark_interval),
        offline_days=VALUES(offline_days),watermark_options=VALUES(watermark_options),
        show_other_courses=VALUES(show_other_courses)',
        [$publisher, max(1, $web), $web, $android, $windows, $total, (int) isset($_POST['enabled']), $interval, $offline,
            json_encode($appearance, JSON_THROW_ON_ERROR), (int) isset($_POST['show_other_courses'])]);
}

/** Whether new licenses also show the publisher's other courses with a lock; the license form's switch is remembered. */
function saveShowOtherCourses(int $publisher, bool $show): void
{
    query('INSERT INTO publisher_license_defaults (publisher_id,show_other_courses) VALUES (?,?)
        ON DUPLICATE KEY UPDATE show_other_courses=VALUES(show_other_courses)', [$publisher, (int) $show]);
}

/** A new license, from the panel, a batch or the shop API, starts with the default offline days and watermark look. */
function applyLicenseDefaults(int $id, array $defaults): void
{
    $look = $defaults['appearance'];
    query('INSERT INTO license_options (license_id,offline_days,watermark_options) VALUES (?,?,?)',
        [$id, (int) $defaults['offline_days'], json_encode([
            'positions' => $look['positions'], 'margin' => $look['margin'], 'styles' => array_fill(0, 5, $look['style']),
        ], JSON_THROW_ON_ERROR)]);
}

function batchInt(mixed $value, int $min, int $max): int
{
    $valid = (is_string($value) || is_int($value))
        ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]])
        : false;
    if ($valid === false) throw new DomainException("مقدار باید بین $min و $max باشد.");
    return $valid;
}

function saveBatchDefaults(int $publisher): void
{
    $web = batchInt($_POST['web_device_limit'] ?? null, 0, 9);
    $android = batchInt($_POST['android_device_limit'] ?? null, 0, 9);
    $windows = batchInt($_POST['windows_device_limit'] ?? null, 0, 9);
    $total = batchInt($_POST['total_device_limit'] ?? null, 1, 9);
    // The licenses page saves only the device settings; the watermark interval stays as it was.
    $interval = isset($_POST['watermark_interval']) ? batchInt($_POST['watermark_interval'], 5, 120)
        : (int) batchDefaults($publisher)['watermark_interval'];
    query('INSERT INTO publisher_license_defaults (publisher_id,device_limit,web_device_limit,android_device_limit,windows_device_limit,total_device_limit,enabled,watermark_interval)
        VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE device_limit=VALUES(device_limit),web_device_limit=VALUES(web_device_limit),
        android_device_limit=VALUES(android_device_limit),windows_device_limit=VALUES(windows_device_limit),
        total_device_limit=VALUES(total_device_limit),enabled=VALUES(enabled),watermark_interval=VALUES(watermark_interval)',
        [$publisher, max(1, $web), $web, $android, $windows, $total, (int) isset($_POST['enabled']), $interval]);
}

function batchCourses(int $publisher): array
{
    return query('SELECT id,title FROM courses WHERE publisher_id=? ORDER BY title,id', [$publisher])->fetchAll(PDO::FETCH_KEY_PAIR);
}

function batchSplit(string $value): array
{
    return preg_split('/\s*[,،]\s*/u', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
}

function previewLicenseBatch(int $publisher, array $rows): array
{
    if (!$rows || count($rows) > LICENSE_BATCH_LIMIT) {
        throw new DomainException('بین ۱ تا ۱۰۰ لایسنس وارد کنید.');
    }
    $catalog = batchCourses($publisher);
    $defaults = batchDefaults($publisher);
    $entries = [];
    $errors = [];
    foreach ($rows as $offset => $entry) {
        if (!is_array($entry)) {
            $errors[] = 'یکی از ردیف‌ها معتبر نیست.';
            continue;
        }
        $number = (int) ($entry['row'] ?? ($offset + 1));
        try {
            $identifiers = is_string($entry['course'] ?? null) ? batchSplit($entry['course']) : ($entry['course'] ?? []);
            $identifiers = licenseIds($identifiers);
            foreach ($identifiers as $id) {
                if (!isset($catalog[$id])) {
                    throw new DomainException('شناسهٔ یکی از دوره‌ها در حساب شما وجود ندارد.');
                }
            }
            $texts = $entry['watermark'] ?? [];
            $texts = is_string($texts) ? [$texts] : $texts;
            if (!is_array($texts) || count($texts) > 1) {
                throw new DomainException('یک متن واترمارک تصویری وارد کنید.');
            }
            $watermarks = [];
            foreach ($texts as $text) {
                if (!is_string($text) || strlen($text) > 720 || preg_match_all('/./us', $text) > 180) {
                    throw new DomainException('متن واترمارک حداکثر ۱۸۰ حرف است.');
                }
                if (trim($text) !== '') $watermarks[] = trim($text);
            }
            // Every license carries a watermark, so a screen recording can be traced to its buyer.
            if (!$watermarks || preg_match_all('/\S/u', $watermarks[0]) < 3) {
                throw new DomainException('متن واترمارک را بنویسید؛ دست‌کم ۳ حرف، مثلاً نام و شمارهٔ خریدار.');
            }
            if (!is_string($entry['voice'] ?? '')) {
                throw new DomainException('کد واترمارک صوتی را به صورت متن وارد کنید.');
            }
            $voice = trim($entry['voice'] ?? '');
            if ($voice !== '' && !preg_match('/\A[0-9]{10}\z/', $voice)) {
                throw new DomainException('کد واترمارک صوتی باید ۱۰ رقم انگلیسی باشد.');
            }
            $input = normalizeLicense([
                'label' => $entry['name'] ?? '',
                'device_limits' => platformLimits($defaults),
                'enabled' => (bool) $defaults['enabled'],
                'courses' => array_map(static fn(int $id): array => ['id' => $id, 'mode' => 'full'], $identifiers),
            ]);
            $entries[] = [
                'row' => $number, 'input' => $input, 'course_titles' => array_map(static fn(int $id) => $catalog[$id], $identifiers),
                'watermark' => $watermarks, 'voice' => $voice === '' ? null : $voice,
            ];
        } catch (DomainException $error) {
            $errors[] = "ردیف $number: " . $error->getMessage();
        }
    }
    return [
        'publisher' => $publisher, 'token' => bin2hex(random_bytes(24)), 'entries' => $entries,
        'errors' => $errors, 'interval' => (int) $defaults['watermark_interval'],
    ];
}

/** What issuing the whole previewed batch costs. */
/** What a batch takes from the wallet; the first $free licenses come from the publisher's free ones. */
function batchCost(array $preview, int $free): int
{
    return array_sum(array_map(static fn(array $entry): int => newLicenseCost(array_column($entry['input']['courses'], 'id')),
        array_slice($preview['entries'], $free)));
}

function issueLicenseBatch(int $publisher, array $preview, array $limits): array
{
    return transaction(function () use ($publisher, $preview, $limits): array {
        $reference = [$publisher, $preview['token']];
        query("INSERT INTO license_batch_issues (publisher_id,token,license_ids) VALUES (?,?,'[]')
            ON DUPLICATE KEY UPDATE token=VALUES(token)", $reference);
        $previous = query('SELECT license_ids FROM license_batch_issues WHERE publisher_id=? AND token=? FOR UPDATE',
            $reference)->fetchColumn();
        $ids = json_decode($previous, true, 16, JSON_THROW_ON_ERROR);
        if ($ids) {
            $results = [];
            foreach ($ids as $id) {
                $license = owned('license', $id, $publisher);
                $key = licenseKey($license['public_id']);
                if (!hash_equals($license['key_hash'], hash('sha256', $key))) {
                    throw new DomainException('کلید یکی از لایسنس‌ها تغییر کرده است. آن را از فهرست لایسنس‌ها کپی کنید.');
                }
                $results[] = ['name' => $license['label'], 'key' => $key, 'id' => $id];
            }
            return $results;
        }
        $courseIds = [];
        foreach ($preview['entries'] as $entry) {
            foreach ($entry['input']['courses'] as $course) $courseIds[$course['id']] = $course['id'];
        }
        ksort($courseIds, SORT_NUMERIC);
        foreach ($courseIds as $course) {
            if (!row('SELECT id FROM courses WHERE id=? AND publisher_id=? FOR UPDATE', [$course, $publisher])) {
                throw new DomainException('یکی از دوره‌های پیش‌نمایش دیگر در دسترس نیست.');
            }
        }
        requireBalance($publisher, batchCost($preview, (int) wallet($publisher, true)['free_licenses']));
        $results = [];
        foreach ($preview['entries'] as $entry) {
            $entry['input']['device_limits'] = array_intersect_key($limits, PLATFORM_LABELS);
            $entry['input']['total_device_limit'] = $limits['total'];
            $issued = writeLicense($publisher, 0, $entry['input']);
            if ($entry['watermark'] || $entry['voice'] !== null) {
                query('INSERT INTO license_watermarks (license_id,texts,voice,interval_seconds) VALUES (?,?,?,?)',
                    [$issued['id'], json_encode(array_slice($entry['watermark'], 0, 1), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        $entry['voice'], $preview['interval']]);
            }
            $results[] = [
                'name' => $entry['input']['label'], 'key' => $issued['key'], 'id' => $issued['id'],
            ];
        }
        query('UPDATE license_batch_issues SET license_ids=? WHERE publisher_id=? AND token=?',
            [json_encode(array_column($results, 'id'), JSON_THROW_ON_ERROR), ...$reference]);
        return $results;
    });
}

function lessonWatermark(int $lesson): ?array
{
    $watermark = row("SELECT w.texts,w.interval_seconds,o.watermark_options" . VIEWER_LESSON_GRANTS .
        ' JOIN license_watermarks w ON w.license_id=n.id
        WHERE l.id=? AND a.browser_hash=? AND ' . platformAccessSql() . ' AND ' . VIEWER_CAN_PLAY . ' AND ' .
        VIEWER_LICENSE_CURRENT . " AND w.texts<>'[]' ORDER BY n.id DESC LIMIT 1",
        [$lesson, browserHash()]);
    if ($watermark) {
        $watermark['texts'] = json_decode($watermark['texts'], true) ?: [];
        $watermark['appearance'] = json_decode($watermark['watermark_options'] ?? 'null', true);
        unset($watermark['watermark_options']);
    }
    return $watermark;
}

/**
 * Licenses that a course would be added to from its page: all of the publisher's licenses, the ones holding
 * any of some other courses, or the ones carrying a tag; optionally only those a viewer can use right now.
 * Returns the license ids still without the course and how many already have it (those are left as they are).
 * When the course is to be opened, a license that only shows it with a lock doesn't have it yet.
 */
function courseGrantTargets(int $publisher, int $course, array $input): array
{
    owned('course', $course, $publisher);
    $scope = $input['scope'] ?? 'all';
    if (!in_array($scope, ['all', 'courses'], true)) {
        throw new DomainException('گروه لایسنس‌ها معتبر نیست.');
    }
    $filters = ['n.publisher_id=?'];
    $params = [$course, $publisher];
    if (isset($input['active_only'])) {
        $filters[] = 'n.enabled=1 AND ' . VIEWER_LICENSE_CURRENT;
    }
    if ($scope === 'courses') {
        $chosen = is_array($input['courses'] ?? null) ? array_map('intval', $input['courses']) : [];
        $chosen = array_values(array_intersect($chosen, array_keys(batchCourses($publisher))));
        $chosen = array_values(array_diff($chosen, [$course]));
        if (!$chosen) {
            throw new DomainException('حداقل یک دوره انتخاب کنید که دارندگانش این دوره را بگیرند.');
        }
        $filters[] = 'EXISTS (SELECT 1 FROM license_courses f WHERE f.license_id=n.id AND f.course_id IN (' .
            implode(',', array_fill(0, count($chosen), '?')) . ') AND ' . courseOpens('f') . ')';
        array_push($params, ...$chosen);
    }
    if (isset($input['dated'])) {
        // Licenses made between two Persian calendar days, both included (Tehran time).
        $from = persianDay($input['from'] ?? '', 'از تاریخ');
        $to = persianDay($input['to'] ?? '', 'تا تاریخ');
        if ($from === null && $to === null) {
            throw new DomainException('حداقل یکی از تاریخ‌ها را بنویسید.');
        }
        if ($from !== null && $to !== null && $from > $to) {
            throw new DomainException('«از تاریخ» باید قبل از «تا تاریخ» باشد.');
        }
        if ($from !== null) { $filters[] = 'UNIX_TIMESTAMP(n.created_at)>=?'; $params[] = $from; }
        if ($to !== null) { $filters[] = 'UNIX_TIMESTAMP(n.created_at)<?'; $params[] = $to + 86400; }
    }
    $rows = query('SELECT n.id, EXISTS (SELECT 1 FROM license_courses x WHERE x.license_id=n.id AND x.course_id=?' .
        (($input['access'] ?? '') === 'full' ? ' AND ' . courseOpens('x') : '') . ') AS has_course
        FROM licenses n LEFT JOIN license_options o ON o.license_id=n.id WHERE ' . implode(' AND ', $filters), $params)->fetchAll();
    $add = [];
    $already = 0;
    foreach ($rows as $row) {
        if ($row['has_course']) $already++;
        else $add[] = (int) $row['id'];
    }
    return ['add' => $add, 'already' => $already];
}

/** The start of a Persian calendar day such as ۱۴۰۴/۰۹/۱۱ in Tehran, as a Unix time; null when left empty. */
function persianDay(mixed $value, string $label): ?int
{
    $text = is_string($value) ? trim(strtr($value, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6',
        '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6',
        '٧' => '7', '٨' => '8', '٩' => '9'])) : '';
    if ($text === '') return null;
    if (!preg_match('~^(1[34]\d\d)\s*[/\-.]\s*(\d{1,2})\s*[/\-.]\s*(\d{1,2})$~', $text, $m) ||
        (int) $m[2] < 1 || (int) $m[2] > 12 || (int) $m[3] < 1 || (int) $m[3] > ((int) $m[2] <= 6 ? 31 : 30)) {
        throw new DomainException("«{$label}» را مثل ۱۴۰۴/۰۹/۱۱ بنویسید.");
    }
    [$year, $month, $day] = jalaliToGregorian((int) $m[1], (int) $m[2], (int) $m[3]);
    return (new DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $year, $month, $day), new DateTimeZone('Asia/Tehran')))->getTimestamp();
}

function jalaliToGregorian(int $jy, int $jm, int $jd): array
{
    $jy += 1595;
    $days = -355668 + 365 * $jy + intdiv($jy, 33) * 8 + intdiv($jy % 33 + 3, 4) + $jd + ($jm < 7 ? ($jm - 1) * 31 : ($jm - 7) * 30 + 186);
    $gy = 400 * intdiv($days, 146097);
    $days %= 146097;
    if ($days > 36524) {
        $days--;
        $gy += 100 * intdiv($days, 36524);
        $days %= 36524;
        if ($days >= 365) $days++;
    }
    $gy += 4 * intdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $gy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }
    $gd = $days + 1;
    $months = [0, 31, ($gy % 4 === 0 && $gy % 100 !== 0) || $gy % 400 === 0 ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    for ($gm = 0; $gm < 13 && $gd > $months[$gm]; $gm++) $gd -= $months[$gm];
    return [$gy, $gm, $gd];
}

/** Adds a course to many existing licenses at once: locked (seen with the publisher's message) or fully open. */
function grantCourseToLicenses(int $publisher, int $course, array $input): int
{
    $access = $input['access'] ?? 'locked';
    if (!in_array($access, ['locked', 'full'], true)) {
        throw new DomainException('نوع دسترسی معتبر نیست.');
    }
    return transaction(function () use ($publisher, $course, $input, $access) {
        row('SELECT id FROM courses WHERE id=? AND publisher_id=? FOR UPDATE', [$course, $publisher]);
        $ids = courseGrantTargets($publisher, $course, $input)['add'];
        if ($access === 'full') chargeCourseGrant($publisher, $course, $ids);
        foreach (array_chunk($ids, 500) as $chunk) {
            $values = [];
            foreach ($chunk as $id) array_push($values, $id, $course, (int) ($access === 'full'));
            query('INSERT INTO license_courses (license_id,course_id,full_access,locked_visibility) VALUES ' .
                implode(',', array_fill(0, count($chunk), "(?,?,?,'show')")) .
                ' ON DUPLICATE KEY UPDATE full_access=GREATEST(license_courses.full_access,VALUES(full_access))', $values);
        }
        return count($ids);
    });
}
