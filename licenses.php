<?php
declare(strict_types=1);

require_once __DIR__ . '/exams.php';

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

function normalizeLicense(array $input, bool $fullOnly = false): array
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
        if ($fullOnly && $mode !== 'full') {
            throw new DomainException('API فقط دسترسی کامل به دوره می‌دهد.');
        }
        $visibility = $course['locked_visibility'] ?? 'show';
        if (isset($grants[$id]) || !in_array($mode, ['full', 'selected'], true) ||
            !in_array($visibility, ['show', 'hide'], true)) {
            throw new DomainException('تنظیمات دسترسی دوره تکراری یا نامعتبر است.');
        }
        $chapters = licenseIds($course['chapters'] ?? []);
        $lessons = licenseIds($course['lessons'] ?? []);
        $excluded = licenseIds($course['excluded_lessons'] ?? []);
        $states = $course['lesson_states'] ?? [];
        if (!is_array($states)) {
            throw new DomainException('وضعیت قسمت‌ها معتبر نیست.');
        }
        licenseIds(array_keys($states));
        foreach ($states as $state) {
            if (!in_array($state, ['play', 'locked', 'hidden'], true)) {
                throw new DomainException('وضعیت قسمت باید play، locked یا hidden باشد.');
            }
        }
        ksort($states, SORT_NUMERIC);
        if ($mode === 'full' && ($chapters || $lessons || $excluded || $states)) {
            throw new DomainException($fullOnly ? 'API فقط دسترسی کامل به دوره می‌دهد.' :
                'برای استثناها یا قسمت‌های مشخص، حالت انتخابی را انتخاب کنید.');
        }
        $grant = [
            'id' => $id,
            'mode' => $mode,
            'locked_visibility' => $mode === 'full' ? 'show' : $visibility,
            'chapters' => $chapters,
            'lessons' => array_values(array_diff($lessons, $excluded)),
            'excluded_lessons' => $excluded,
        ];
        if ($states) {
            $grant['lesson_states'] = $states;
        }
        $grants[$id] = $grant;
    }
    ksort($grants, SORT_NUMERIC);
    $normalized = [
        'label' => $label, 'viewer_contact' => trim($contact), 'device_limit' => $limit,
        'enabled' => $enabled, 'courses' => array_values($grants),
    ];
    if (array_key_exists('device_limits', $input)) {
        $limits = $input['device_limits'];
        if (!is_array($limits) || array_diff(array_keys($limits), array_keys(PLATFORM_LABELS))) {
            throw new DomainException('سقف‌های پلتفرم معتبر نیستند.');
        }
        foreach (array_keys(PLATFORM_LABELS) as $platform) {
            if ($platform === 'windows' && !array_key_exists($platform, $limits)) continue;
            $value = array_key_exists($platform, $limits) ? $limits[$platform] : 1;
            if (!is_int($value) || $value < 0 || $value > 9) {
                throw new DomainException('سقف هر پلتفرم باید بین ۰ تا ۹ باشد.');
            }
            $normalized['device_limits'][$platform] = $value;
        }
    }
    if (array_key_exists('total_device_limit', $input)) {
        $total = $input['total_device_limit'];
        if (!is_int($total) || $total < 1 || $total > 9) {
            throw new DomainException('سقف کل دستگاه‌ها باید بین ۱ تا ۹ باشد.');
        }
        $normalized['total_device_limit'] = $total;
    }
    return $normalized;
}

// What the license form offers for each course: icon, name and what it means for the buyer.
const GRANT_MODES = [
    'none' => ['eye-off', 'نمایش نده', 'خریدار اصلاً نمی‌بیند'],
    'locked' => ['lock', 'فقط نمایش', 'می‌بیند، ولی قفل است'],
    'full' => ['check', 'دسترسی کامل', 'همهٔ قسمت‌ها باز است'],
    'selected' => ['layers', 'بخشی از دوره', 'خودتان انتخاب کنید'],
];

/** Whether a course of licensePolicy() is only shown with a lock (the PHP side of courseOpens()). */
function onlyLocked(array $grant): bool
{
    return $grant['mode'] !== 'full' && !$grant['chapters'] && !$grant['lessons'];
}

function licenseForm(): array
{
    $form = $_POST['courses'] ?? [];
    if (!is_array($form)) {
        throw new DomainException('فهرست دوره‌ها معتبر نیست.');
    }
    $courses = [];
    foreach ($form as $id => $course) {
        $mode = $course['mode'] ?? 'none';
        if ($mode === 'none') {
            continue;
        }
        $selected = $mode === 'selected';
        $courses[] = [
            'id' => $id, 'mode' => $mode === 'locked' ? 'selected' : $mode, // seen with a lock: nothing of it is open
            'locked_visibility' => $selected ? $course['locked_visibility'] ?? 'show' : 'show',
            'chapters' => $selected && is_array($course['chapters'] ?? null) ? array_keys($course['chapters']) : [],
            'lesson_states' => $selected ? ($course['lesson_states'] ?? []) : [],
        ];
    }
    $limits = [];
    foreach (PLATFORM_LABELS as $platform => $label) {
        $limits[$platform] = filter_var($_POST[$platform . '_device_limit'] ?? null, FILTER_VALIDATE_INT);
    }
    return normalizeLicense([
        'label' => field('label'),
        'device_limits' => $limits,
        'total_device_limit' => filter_var($_POST['total_device_limit'] ?? null, FILTER_VALIDATE_INT),
        'enabled' => isset($_POST['enabled']), 'courses' => $courses,
    ]);
}

function platformLimits(array $license): array
{
    $limits = [];
    foreach (PLATFORM_LABELS as $platform => $label) {
        $limits[$platform] = (int) ($license[$platform . '_device_limit'] ?? 1);
    }
    return $limits;
}

function verifyPlatformLimits(int $licenseId, array $limits): void
{
    foreach ($limits as $platform => $limit) {
        if ($limit > 0 && $limit < activationCount($licenseId, $platform)) {
            $name = PLATFORM_LABELS[$platform];
            throw new DomainException("سقف $name از تعداد فعال‌سازی‌های ثبت‌شدهٔ همین پلتفرم کمتر است.");
        }
    }
}

// The caller owns the transaction, including checks for duplicate API orders.
// It also takes the license's price from the wallet. The panel's form passes $form=true: it sets options and settles after them,
// and it names every course. Batches and the shop API name only the courses they open; the ones shown with a lock are added here.
function writeLicense(int $publisher, int $id, array $input, bool $form = false): array
{
    global $db;
    if (!$id) requirePlan($publisher);
    foreach ($input['courses'] as &$grant) {
        $course = $grant['id'];
        if (!row('SELECT id FROM courses WHERE id=? AND publisher_id=? FOR UPDATE', [$course, $publisher])) {
            throw new DomainException('یکی از دوره‌های انتخاب‌شده در حساب شما وجود ندارد.');
        }
        if ($grant['chapters']) {
            $chapterIds = query('SELECT id FROM chapters WHERE course_id=? AND free_token IS NULL', [$course])->fetchAll(PDO::FETCH_COLUMN);
            if (array_diff($grant['chapters'], $chapterIds)) {
                throw new DomainException('یکی از فصل‌های انتخاب‌شده به این دوره تعلق ندارد.');
            }
        }
        $states = $grant['lesson_states'] ?? [];
        $requestedLessons = [...$grant['lessons'], ...$grant['excluded_lessons'], ...array_keys($states)];
        if ($requestedLessons) {
            $lessonChapters = query('SELECT l.id,h.id FROM lessons l JOIN chapters h ON h.id=l.chapter_id WHERE h.course_id=? AND h.free_token IS NULL',
                [$course])->fetchAll(PDO::FETCH_KEY_PAIR);
            if (array_diff($requestedLessons, array_keys($lessonChapters))) {
                throw new DomainException('یکی از قسمت‌های انتخاب‌شده به این دوره تعلق ندارد.');
            }
            $chapterGrants = array_fill_keys($grant['chapters'], true);
            $allowed = array_fill_keys($grant['lessons'], true);
            $excluded = array_fill_keys($grant['excluded_lessons'], true);
            $default = $grant['locked_visibility'] === 'show' ? 'locked' : 'hidden';
            $grant['lesson_states'] = [];
            foreach ($states as $lesson => $state) {
                if (isset($chapterGrants[$lessonChapters[$lesson]])) {
                    continue;
                }
                unset($allowed[$lesson], $excluded[$lesson]);
                if ($state === 'play') {
                    $allowed[$lesson] = true;
                } elseif ($state !== $default) {
                    $grant['lesson_states'][$lesson] = $state;
                }
            }
            $grant['lessons'] = array_keys($allowed);
            $grant['excluded_lessons'] = array_keys($excluded);
        }
    }
    unset($grant);
    if ($id) {
        $license = row('SELECT id,public_id,web_device_limit,android_device_limit,windows_device_limit,total_device_limit
            FROM licenses WHERE id=? AND publisher_id=? FOR UPDATE', [$id, $publisher]);
        if (!$license) {
            throw new DomainException('لایسنس یافت نشد.');
        }
        if (!$form) {
            $named = array_column($input['courses'], 'id');
            foreach (licensePolicy($id) as $grant) {
                if (onlyLocked($grant) && !in_array($grant['id'], $named)) $input['courses'][] = $grant;
            }
        }
        $limits = ($input['device_limits'] ?? ['web' => $input['device_limit']]) + platformLimits($license);
        verifyPlatformLimits($id, $limits);
        $total = $input['total_device_limit'] ?? (int) $license['total_device_limit'];
        if ($total < totalActivationCount($id)) {
            throw new DomainException('سقف کل دستگاه‌ها از تعداد دستگاه‌هایی که همین حالا فعال شده‌اند کمتر است.');
        }
        query('UPDATE licenses SET label=?,device_limit=?,web_device_limit=?,android_device_limit=?,windows_device_limit=?,total_device_limit=?,enabled=? WHERE id=?',
            [$input['label'], max(1, $limits['web']), $limits['web'], $limits['android'], $limits['windows'], $total, (int) $input['enabled'], $id]);
        foreach (['license_courses', 'license_chapters', 'license_lessons', 'license_exclusions', 'license_lesson_visibility'] as $table) {
            query("DELETE FROM $table WHERE license_id=?", [$id]);
        }
        $reference = $license['public_id'];
        $key = null;
    } else {
        $reference = bin2hex(random_bytes(12));
        $key = licenseKey($reference, true);
        // Whatever the request leaves out comes from the publisher's default license settings.
        $defaults = batchDefaults($publisher);
        if (!$form && $defaults['show_other_courses']) {
            array_push($input['courses'], ...lockedCourses($publisher, array_column($input['courses'], 'id')));
        }
        $limits = ($input['device_limits'] ?? ['web' => $input['device_limit']]) + platformLimits($defaults);
        $total = $input['total_device_limit'] ?? (int) $defaults['total_device_limit'];
        query('INSERT INTO licenses (label,viewer_contact,device_limit,web_device_limit,android_device_limit,windows_device_limit,total_device_limit,enabled,publisher_id,key_hash,public_id,copy_ready)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,1)', [$input['label'], '', max(1, $limits['web']),
                $limits['web'], $limits['android'], $limits['windows'], $total, (int) $input['enabled'], $publisher, hash('sha256', $key), $reference]);
        $id = (int) $db->lastInsertId();
        applyLicenseDefaults($id, $defaults);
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
        foreach ($grant['lesson_states'] ?? [] as $lesson => $state) {
            query('INSERT INTO license_lesson_visibility VALUES (?,?,?)', [$id, $lesson, $state]);
        }
    }
    if (!$form) settleLicense($publisher, $id);
    return ['id' => $id, 'public_id' => $reference, 'key' => $key];
}

/** The publisher's other courses as grants that open nothing. A course with no lesson yet, not even in a mini course, is left out. */
function lockedCourses(int $publisher, array $open): array
{
    $courses = query('SELECT c.id FROM courses c WHERE c.publisher_id=? AND EXISTS (SELECT 1 FROM lessons l JOIN chapters h ON h.id=l.chapter_id
        WHERE h.course_id=c.id) ORDER BY c.id', [$publisher])->fetchAll(PDO::FETCH_COLUMN);
    return array_map(static fn($course): array => ['id' => (int) $course, 'mode' => 'selected', 'locked_visibility' => 'show',
        'chapters' => [], 'lessons' => [], 'excluded_lessons' => []], array_values(array_diff($courses, $open)));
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
            'chapters' => [], 'lessons' => [], 'excluded_lessons' => [], 'lesson_states' => [],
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
    foreach (query('SELECT h.course_id,l.id,v.visibility FROM license_lesson_visibility v
        JOIN lessons l ON l.id=v.lesson_id JOIN chapters h ON h.id=l.chapter_id WHERE v.license_id=? ORDER BY l.id', [$id]) as $lesson) {
        if (($policy[$lesson['course_id']]['mode'] ?? '') === 'selected') {
            $policy[$lesson['course_id']]['lesson_states'][(int) $lesson['id']] = $lesson['visibility'];
        }
    }
    return $policy;
}

const VIEWER_LESSON_GRANTS = ' FROM lessons l JOIN chapters h ON h.id=l.chapter_id
    JOIN license_courses lc ON lc.course_id=h.course_id
    JOIN licenses n ON n.id=lc.license_id AND n.enabled=1
    LEFT JOIN license_options o ON o.license_id=n.id
    JOIN activations a ON a.license_id=n.id
    LEFT JOIN license_chapters ch ON ch.license_id=n.id AND ch.chapter_id=h.id
    LEFT JOIN license_lessons le ON le.license_id=n.id AND le.lesson_id=l.id
    LEFT JOIN license_exclusions ex ON ex.license_id=n.id AND ex.lesson_id=l.id
    LEFT JOIN license_lesson_visibility lv ON lv.license_id=n.id AND lv.lesson_id=l.id';

const VIEWER_CAN_PLAY = '(lc.full_access=1 OR (ex.lesson_id IS NULL AND (ch.chapter_id IS NOT NULL OR le.lesson_id IS NOT NULL)))';
const VIEWER_LICENSE_CURRENT = '(o.test_expires_at IS NULL OR o.test_expires_at>UNIX_TIMESTAMP())';

function playback(int $id): ?array
{
    $lesson = grantedLesson($id);
    if ($lesson && courseClosed((int) $lesson['course_id'])) return null;
    // A required exam the viewer has not passed yet keeps the rest of the course closed, on every platform.
    if ($lesson && examGatedCourse((int) $lesson['course_id']) &&
        !empty(viewerLessonAccess(browserHash())[$id]['exam_lock'])) {
        return null;
    }
    return $lesson;
}

/** Whether a lesson this viewer could otherwise open is shut because the teacher's plan ended; $free names its mini course. */
function lessonClosed(int $id, string $free = ''): bool
{
    $course = $free !== '' ? query('SELECT h.course_id FROM lessons l JOIN chapters h ON h.id=l.chapter_id WHERE l.id=? AND h.free_token=?', [$id, $free])->fetchColumn()
        : grantedLesson($id)['course_id'] ?? 0;
    return $course && courseClosed((int) $course);
}

function grantedLesson(int $id): ?array
{
    return row('SELECT l.*,h.course_id,n.id AS grant_license_id,o.offline_days,o.test_expires_at' . VIEWER_LESSON_GRANTS .
        ' WHERE l.id=? AND a.browser_hash=? AND ' . platformAccessSql() . ' AND ' . VIEWER_CAN_PLAY . ' AND ' .
        VIEWER_LICENSE_CURRENT . ' ORDER BY n.id DESC LIMIT 1', [$id, browserHash()]);
}

function viewerLessonAccess(string $browser): array
{
    $access = query('SELECT l.id,MAX(h.course_id) AS course_id,MAX(' . VIEWER_CAN_PLAY . ") AS can_play,
        MAX(COALESCE(lv.visibility='locked',lc.locked_visibility='show')) AS show_locked" .
        VIEWER_LESSON_GRANTS . ' WHERE a.browser_hash=? AND ' . platformAccessSql() . ' AND ' .
        VIEWER_LICENSE_CURRENT . ' GROUP BY l.id', [$browser])->fetchAll(PDO::FETCH_UNIQUE);
    $playable = array_keys(array_filter($access, static fn(array $grant): bool => (bool) $grant['can_play']));
    foreach (examLocks($browser, $playable) as $lesson => $exam) {
        $access[$lesson] = ['can_play' => 0, 'show_locked' => 1, 'exam_lock' => $exam];
    }
    $closed = [];
    foreach ($access as &$grant) {
        // Still listed, so the viewer sees that nothing was lost.
        if ($grant['can_play'] && ($closed[$grant['course_id']] ??= courseClosed((int) $grant['course_id']))) $grant = ['can_play' => 0, 'show_locked' => 1];
    }
    unset($grant);
    return $access;
}

function viewerCourses(string $browser, array $access): array
{
    $courses = query("SELECT c.*,g.show_locked FROM courses c JOIN (
        SELECT lc.course_id, MAX(lc.locked_visibility='show') AS show_locked FROM license_courses lc
        JOIN licenses n ON n.id=lc.license_id AND n.enabled=1 JOIN activations a ON a.license_id=n.id
        LEFT JOIN license_options o ON o.license_id=n.id
        WHERE a.browser_hash=? AND " . platformAccessSql() . " AND " . VIEWER_LICENSE_CURRENT . " GROUP BY lc.course_id
    ) g ON g.course_id=c.id ORDER BY c.id DESC", [$browser])->fetchAll();
    $open = query('SELECT DISTINCT lc.course_id FROM license_courses lc
        JOIN licenses n ON n.id=lc.license_id AND n.enabled=1 JOIN activations a ON a.license_id=n.id
        LEFT JOIN license_options o ON o.license_id=n.id
        WHERE a.browser_hash=? AND ' . platformAccessSql() . ' AND ' . VIEWER_LICENSE_CURRENT . ' AND ' . courseOpens('lc'),
        [$browser])->fetchAll(PDO::FETCH_COLUMN);
    foreach ($courses as &$course) {
        $course['locked'] = !in_array($course['id'], $open); // only shown: the viewer doesn't have this course
        $course['closed'] = !$course['locked'] && teacherClosed((int) $course['publisher_id']); // the teacher's plan ended
        $chapters = query('SELECT * FROM chapters WHERE course_id=? AND free_token IS NULL ORDER BY position,id', [$course['id']])->fetchAll();
        $course['chapters'] = [];
        foreach ($chapters as $chapter) {
            $lessons = query('SELECT id,title,description,kind' . (databaseUpgradeError() ? '' : ',questions') . ' FROM lessons WHERE chapter_id=? ORDER BY position,id',
                [$chapter['id']])->fetchAll();
            $chapter['lessons'] = array_values(array_filter($lessons, static fn(array $lesson): bool =>
                !empty($access[$lesson['id']]['can_play']) || !empty($access[$lesson['id']]['show_locked'])));
            foreach ($chapter['lessons'] as &$lesson) $lesson['exam_lock'] = $course['closed'] ? null : $access[$lesson['id']]['exam_lock'] ?? null;
            unset($lesson);
            if ($chapter['lessons'] || (!$lessons && $course['show_locked'])) $course['chapters'][] = $chapter;
        }
    }
    unset($course);
    usort($courses, static fn(array $a, array $b): int => $a['locked'] <=> $b['locked']); // the viewer's own courses first
    return $courses;
}
