<?php
declare(strict_types=1);

const LICENSE_BATCH_LIMIT = 100;

function batchDefaults(int $publisher): array
{
    $current = row('SELECT web_device_limit,android_device_limit,windows_device_limit,enabled,watermark_interval FROM publisher_license_defaults WHERE publisher_id=?',
        [$publisher]);
    return $current ?? ['web_device_limit' => 1, 'android_device_limit' => 1, 'windows_device_limit' => 1, 'enabled' => 1, 'watermark_interval' => 15];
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
    $interval = batchInt($_POST['watermark_interval'] ?? null, 5, 120);
    query('INSERT INTO publisher_license_defaults (publisher_id,device_limit,web_device_limit,android_device_limit,windows_device_limit,enabled,watermark_interval)
        VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE device_limit=VALUES(device_limit),web_device_limit=VALUES(web_device_limit),
        android_device_limit=VALUES(android_device_limit),windows_device_limit=VALUES(windows_device_limit),
        enabled=VALUES(enabled),watermark_interval=VALUES(watermark_interval)',
        [$publisher, max(1, $web), $web, $android, $windows, (int) isset($_POST['enabled']), $interval]);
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
            $texts = is_string($entry['watermark'] ?? null) ? batchSplit($entry['watermark']) : ($entry['watermark'] ?? []);
            if (!is_array($texts) || count($texts) > 3) {
                throw new DomainException('حداکثر سه واترمارک تصویری مجاز است.');
            }
            $watermarks = [];
            foreach ($texts as $text) {
                if (!is_string($text) || strlen($text) > 720 || preg_match_all('/./us', $text) > 180) {
                    throw new DomainException('متن واترمارک حداکثر ۱۸۰ حرف است.');
                }
                if (trim($text) !== '') $watermarks[] = trim($text);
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
                'viewer_contact' => $entry['contact'] ?? '',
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
        $results = [];
        foreach ($preview['entries'] as $entry) {
            $entry['input']['device_limits'] = $limits;
            $issued = writeLicense($publisher, 0, $entry['input']);
            if ($entry['watermark'] || $entry['voice'] !== null) {
                query('INSERT INTO license_watermarks (license_id,texts,voice,interval_seconds) VALUES (?,?,?,?)',
                    [$issued['id'], json_encode($entry['watermark'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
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

function editLicenseBatch(int $publisher, array $ids, array $limits, ?int $enabled): int
{
    $ids = licenseIds($ids);
    if (!$ids || count($ids) > LICENSE_BATCH_LIMIT || (!$limits && $enabled === null)) {
        throw new DomainException('بین ۱ تا ۱۰۰ لایسنس و دست‌کم یک تغییر انتخاب کنید.');
    }
    return transaction(function () use ($publisher, $ids, $limits, $enabled): int {
        foreach ($ids as $id) {
            $current = row('SELECT web_device_limit,android_device_limit,windows_device_limit,enabled FROM licenses WHERE id=? AND publisher_id=? FOR UPDATE',
                [$id, $publisher]);
            if (!$current) throw new DomainException('یکی از لایسنس‌های انتخابی در حساب شما وجود ندارد.');
            verifyPlatformLimits($id, $limits);
            $updated = $limits + platformLimits($current);
            query('UPDATE licenses SET device_limit=?,web_device_limit=?,android_device_limit=?,windows_device_limit=?,enabled=? WHERE id=?',
                [max(1, $updated['web']), $updated['web'], $updated['android'], $updated['windows'], $enabled ?? $current['enabled'], $id]);
        }
        return count($ids);
    });
}

function lessonWatermark(int $lesson): ?array
{
    $watermark = row("SELECT w.texts,w.interval_seconds" . VIEWER_LESSON_GRANTS .
        ' JOIN license_watermarks w ON w.license_id=n.id
        WHERE l.id=? AND a.browser_hash=? AND ' . platformAccessSql() . ' AND ' . VIEWER_CAN_PLAY . " AND w.texts<>'[]' ORDER BY n.id DESC LIMIT 1",
        [$lesson, browserHash()]);
    if ($watermark) $watermark['texts'] = json_decode($watermark['texts'], true) ?: [];
    return $watermark;
}
