<?php
declare(strict_types=1);

function licenseIds(mixed $values): array
{
    if (!is_array($values) || array_values($values) !== $values) {
        throw new DomainException('فهرست شناسه‌ها معتبر نیست.');
    }
    $ids = [];
    foreach ($values as $value) {
        $id = (is_int($value) || is_string($value))
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]])
            : false;
        if ($id === false) {
            throw new DomainException('شناسهٔ دوره، فصل یا قسمت معتبر نیست.');
        }
        $ids[$id] = $id;
    }
    ksort($ids, SORT_NUMERIC);
    return array_values($ids);
}

function normalizeLicense(array $input): array
{
    $label = $input['label'] ?? '';
    $contact = $input['viewer_contact'] ?? '';
    $limit = $input['device_limit'] ?? 1;
    $enabled = $input['enabled'] ?? true;
    $courses = $input['courses'] ?? null;
    if (!is_string($label) || ($label = trim($label)) === '' || strlen($label) > 720 ||
        preg_match_all('/./us', $label) > 180) {
        throw new DomainException('عنوان لایسنس را بررسی کنید.');
    }
    if (!is_string($contact) || strlen($contact) > 1016 || preg_match_all('/./us', $contact) > 254 ||
        !is_int($limit) || $limit < 1 || $limit > 9 || !is_bool($enabled)) {
        throw new DomainException('مشخصات بیننده، وضعیت یا سقف فعال‌سازی معتبر نیست.');
    }
    if (!is_array($courses) || array_values($courses) !== $courses || !$courses) {
        throw new DomainException('حداقل یک دوره انتخاب کنید.');
    }
    $grants = [];
    foreach ($courses as $course) {
        if (!is_array($course) || !isset($course['id'])) {
            throw new DomainException('شناسهٔ دوره را مشخص کنید.');
        }
        [$id] = licenseIds([$course['id']]);
        $mode = $course['mode'] ?? 'full';
        $visibility = $course['locked_visibility'] ?? 'show';
        if (isset($grants[$id]) || !in_array($mode, ['full', 'selected'], true) ||
            !in_array($visibility, ['show', 'hide'], true)) {
            throw new DomainException('تنظیمات دسترسی دوره تکراری یا نامعتبر است.');
        }
        $chapters = licenseIds($course['chapters'] ?? []);
        $lessons = licenseIds($course['lessons'] ?? []);
        $excluded = licenseIds($course['excluded_lessons'] ?? []);
        if ($mode === 'full' && ($chapters || $lessons || $excluded)) {
            throw new DomainException('برای استثناها یا قسمت‌های مشخص، حالت انتخابی را انتخاب کنید.');
        }
        $grants[$id] = [
            'id' => $id,
            'mode' => $mode,
            'locked_visibility' => $mode === 'full' ? 'show' : $visibility,
            'chapters' => $chapters,
            'lessons' => array_values(array_diff($lessons, $excluded)),
            'excluded_lessons' => $excluded,
        ];
    }
    ksort($grants, SORT_NUMERIC);
    return [
        'label' => $label, 'viewer_contact' => trim($contact), 'device_limit' => $limit,
        'enabled' => $enabled, 'courses' => array_values($grants),
    ];
}

function licenseForm(): array
{
    $form = $_POST['courses'] ?? [];
    if (!is_array($form)) {
        throw new DomainException('فهرست دوره‌ها معتبر نیست.');
    }
    $courses = [];
    foreach ($form as $id => $course) {
        if (!isset($course['enabled'])) {
            continue;
        }
        $mode = $course['mode'] ?? 'selected';
        $selected = $mode === 'selected';
        $courses[] = [
            'id' => $id, 'mode' => $mode, 'locked_visibility' => $course['locked_visibility'] ?? 'show',
            'chapters' => $selected && is_array($course['chapters'] ?? null) ? array_keys($course['chapters']) : [],
            'lessons' => $selected && is_array($course['lessons'] ?? null) ? array_keys($course['lessons']) : [],
            'excluded_lessons' => $selected && is_array($course['excluded_lessons'] ?? null) ? array_keys($course['excluded_lessons']) : [],
        ];
    }
    $limit = filter_var($_POST['device_limit'] ?? null, FILTER_VALIDATE_INT);
    return normalizeLicense([
        'label' => field('label'), 'viewer_contact' => field('viewer_contact', 254, false),
        'device_limit' => $limit, 'enabled' => isset($_POST['enabled']), 'courses' => $courses,
    ]);
}

// The caller owns the transaction, including checks for duplicate API orders.
function writeLicense(int $publisher, int $id, array $input): array
{
    global $db;
    foreach ($input['courses'] as $grant) {
        $course = $grant['id'];
        if (!row('SELECT id FROM courses WHERE id=? AND publisher_id=? FOR UPDATE', [$course, $publisher])) {
            throw new DomainException('یکی از دوره‌های انتخاب‌شده در حساب شما وجود ندارد.');
        }
        if ($grant['chapters']) {
            $chapterIds = query('SELECT id FROM chapters WHERE course_id=?', [$course])->fetchAll(PDO::FETCH_COLUMN);
            if (array_diff($grant['chapters'], $chapterIds)) {
                throw new DomainException('یکی از فصل‌های انتخاب‌شده به این دوره تعلق ندارد.');
            }
        }
        if ($grant['lessons'] || $grant['excluded_lessons']) {
            $lessonIds = query('SELECT l.id FROM lessons l JOIN chapters h ON h.id=l.chapter_id WHERE h.course_id=?',
                [$course])->fetchAll(PDO::FETCH_COLUMN);
            if (array_diff($grant['lessons'], $lessonIds) || array_diff($grant['excluded_lessons'], $lessonIds)) {
                throw new DomainException('یکی از قسمت‌های انتخاب‌شده به این دوره تعلق ندارد.');
            }
        }
    }
    $values = [$input['label'], $input['viewer_contact'], $input['device_limit'], (int) $input['enabled']];
    if ($id) {
        $license = row('SELECT id,public_id FROM licenses WHERE id=? AND publisher_id=? FOR UPDATE', [$id, $publisher]);
        if (!$license) {
            throw new DomainException('لایسنس یافت نشد.');
        }
        if ($input['device_limit'] < query('SELECT COUNT(*) FROM activations WHERE license_id=?', [$id])->fetchColumn()) {
            throw new DomainException('سقف جدید از تعداد فعال‌سازی‌های ثبت‌شده کمتر است.');
        }
        query('UPDATE licenses SET label=?,viewer_contact=?,device_limit=?,enabled=? WHERE id=?', [...$values, $id]);
        foreach (['license_courses', 'license_chapters', 'license_lessons', 'license_exclusions'] as $table) {
            query("DELETE FROM $table WHERE license_id=?", [$id]);
        }
        $reference = $license['public_id'];
        $key = null;
    } else {
        $reference = bin2hex(random_bytes(12));
        $key = licenseKey($reference, true);
        query('INSERT INTO licenses (label,viewer_contact,device_limit,enabled,publisher_id,key_hash,public_id,copy_ready)
            VALUES (?,?,?,?,?,?,?,1)', [...$values, $publisher, hash('sha256', $key), $reference]);
        $id = (int) $db->lastInsertId();
    }
    foreach ($input['courses'] as $grant) {
        query('INSERT INTO license_courses (license_id,course_id,full_access,locked_visibility) VALUES (?,?,?,?)',
            [$id, $grant['id'], (int) ($grant['mode'] === 'full'), $grant['locked_visibility']]);
        foreach ($grant['chapters'] as $chapter) {
            query('INSERT INTO license_chapters VALUES (?,?)', [$id, $chapter]);
        }
        foreach ($grant['lessons'] as $lesson) {
            query('INSERT INTO license_lessons VALUES (?,?)', [$id, $lesson]);
        }
        foreach ($grant['excluded_lessons'] as $lesson) {
            query('INSERT INTO license_exclusions VALUES (?,?)', [$id, $lesson]);
        }
    }
    return ['id' => $id, 'public_id' => $reference, 'key' => $key];
}

function licensePolicy(int $id): array
{
    $courses = query('SELECT course_id,full_access,locked_visibility FROM license_courses WHERE license_id=?',
        [$id])->fetchAll(PDO::FETCH_UNIQUE);
    $policy = [];
    foreach ($courses as $courseId => $course) {
        $policy[$courseId] = [
            'id' => (int) $courseId,
            'mode' => $course['full_access'] ? 'full' : 'selected',
            'locked_visibility' => $course['locked_visibility'],
            'chapters' => [], 'lessons' => [], 'excluded_lessons' => [],
        ];
    }
    $chapterRows = query('SELECT h.course_id,h.id FROM license_chapters g JOIN chapters h ON h.id=g.chapter_id
        WHERE g.license_id=? ORDER BY h.id', [$id])->fetchAll();
    foreach ($chapterRows as $chapter) {
        if (($policy[$chapter['course_id']]['mode'] ?? '') === 'selected') {
            $policy[$chapter['course_id']]['chapters'][] = (int) $chapter['id'];
        }
    }
    foreach (['lessons' => 'license_lessons', 'excluded_lessons' => 'license_exclusions'] as $field => $table) {
        $rows = query("SELECT h.course_id,l.id FROM $table g JOIN lessons l ON l.id=g.lesson_id
            JOIN chapters h ON h.id=l.chapter_id WHERE g.license_id=? ORDER BY l.id", [$id])->fetchAll();
        foreach ($rows as $lesson) {
            if (($policy[$lesson['course_id']]['mode'] ?? '') === 'selected') {
                $policy[$lesson['course_id']][$field][] = (int) $lesson['id'];
            }
        }
    }
    return $policy;
}

const VIEWER_LESSON_GRANTS = ' FROM lessons l JOIN chapters h ON h.id=l.chapter_id
    JOIN license_courses lc ON lc.course_id=h.course_id
    JOIN licenses n ON n.id=lc.license_id AND n.enabled=1
    JOIN activations a ON a.license_id=n.id
    LEFT JOIN license_chapters ch ON ch.license_id=n.id AND ch.chapter_id=h.id
    LEFT JOIN license_lessons le ON le.license_id=n.id AND le.lesson_id=l.id
    LEFT JOIN license_exclusions ex ON ex.license_id=n.id AND ex.lesson_id=l.id';

const VIEWER_CAN_PLAY = '(lc.full_access=1 OR (ex.lesson_id IS NULL AND (ch.chapter_id IS NOT NULL OR le.lesson_id IS NOT NULL)))';

function playback(int $id): ?array
{
    return row('SELECT l.*,h.course_id' . VIEWER_LESSON_GRANTS .
        ' WHERE l.id=? AND a.browser_hash=? AND ' . VIEWER_CAN_PLAY . ' LIMIT 1', [$id, browserHash()]);
}

function viewerLessonAccess(string $browser): array
{
    return query('SELECT l.id,MAX(' . VIEWER_CAN_PLAY . ') AS can_play,MAX(lc.locked_visibility=\'show\') AS show_locked' .
        VIEWER_LESSON_GRANTS . ' WHERE a.browser_hash=? GROUP BY l.id', [$browser])->fetchAll(PDO::FETCH_UNIQUE);
}
