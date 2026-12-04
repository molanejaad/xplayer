<?php
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

function query(string $sql, array $params = []): PDOStatement
{
    global $db;
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function row(string $sql, array $params = []): ?array
{
    return query($sql, $params)->fetch() ?: null;
}

function transaction(callable $work): mixed
{
    global $db;
    $db->beginTransaction();
    try {
        $result = $work();
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function field(string $name, int $max = 180, bool $required = true): string
{
    $value = trim((string) ($_POST[$name] ?? ''));
    if (($required && $value === '') || mb_strlen($value) > $max) {
        throw new DomainException('فیلدهای فرم را بررسی کنید.');
    }
    return $value;
}

function webUrl(string $value): string
{
    if (!filter_var($value, FILTER_VALIDATE_URL) ||
        !in_array(strtolower(parse_url($value, PHP_URL_SCHEME) ?? ''), ['https', 'http'], true)) {
        throw new DomainException('یک آدرس معتبر HTTP یا HTTPS وارد کنید.');
    }
    return $value;
}

function go(string $page): never
{
    header('Location: ?page=' . $page, true, 303);
    exit;
}

function form(string $action, array $values = []): void
{
    echo '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
    foreach (['action' => $action] + $values as $name => $value) {
        echo '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
}

function catalog(int $publisher): array
{
    $courses = query('SELECT * FROM courses WHERE publisher_id=? ORDER BY id DESC', [$publisher])->fetchAll();
    foreach ($courses as &$course) {
        $course['chapters'] = query('SELECT * FROM chapters WHERE course_id=? ORDER BY position,id', [$course['id']])->fetchAll();
        foreach ($course['chapters'] as &$chapter) {
            $chapter['lessons'] = query('SELECT id,title,description,kind,position FROM lessons WHERE chapter_id=? ORDER BY position,id', [$chapter['id']])->fetchAll();
        }
        unset($chapter);
    }
    return $courses;
}

function owned(string $type, int $id, int $publisher): array
{
    $sql = match ($type) {
        'course' => 'SELECT c.* FROM courses c WHERE c.id=? AND c.publisher_id=?',
        'chapter' => 'SELECT h.* FROM chapters h JOIN courses c ON c.id=h.course_id WHERE h.id=? AND c.publisher_id=?',
        'lesson' => 'SELECT l.* FROM lessons l JOIN chapters h ON h.id=l.chapter_id JOIN courses c ON c.id=h.course_id WHERE l.id=? AND c.publisher_id=?',
        'license' => 'SELECT * FROM licenses WHERE id=? AND publisher_id=?',
    };
    return row($sql, [$id, $publisher]) ?? throw new DomainException('مورد انتخاب‌شده یافت نشد.');
}

function browserHash(): string
{
    $token = (string) ($_COOKIE['xp_browser'] ?? '');
    return preg_match('/\A[a-f0-9]{64}\z/', $token) ? hash('sha256', $token) : '';
}

function activate(string $key): void
{
    $browser = browserHash();
    if ($browser === '') {
        throw new DomainException('برای فعال‌سازی، کوکی مرورگر را فعال کنید و صفحه را دوباره باز کنید.');
    }
    transaction(function () use ($key, $browser) {
        $license = row('SELECT * FROM licenses WHERE key_hash=? AND enabled=1 FOR UPDATE', [hash('sha256', $key)]);
        if (!$license) {
            throw new DomainException('کلید معتبر یا فعال نیست.');
        }
        $id = $license['id'];
        if (!row('SELECT 1 FROM activations WHERE license_id=? AND browser_hash=?', [$id, $browser])) {
            $count = query('SELECT COUNT(*) FROM activations WHERE license_id=?', [$id])->fetchColumn();
            if ($count >= $license['device_limit']) {
                throw new DomainException('سهمیهٔ فعال‌سازی این کلید تکمیل شده است.');
            }
            query('INSERT INTO activations (license_id,browser_hash) VALUES (?,?)', [$id, $browser]);
        }
    });
}

function saveLicense(int $publisher, int $id, array $courses): void
{
    $label = field('label');
    $contact = field('viewer_contact', 254, false);
    $limit = filter_var($_POST['device_limit'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 9]]);
    if ($limit === false) {
        throw new DomainException('سقف فعال‌سازی باید بین ۱ تا ۹ باشد.');
    }
    $flags = static fn(string $name): array => is_array($_POST[$name] ?? null) ? $_POST[$name] : [];
    $selected = $flags('courses');
    $fullCourses = $flags('full');
    $chapters = $flags('chapters');
    $lessons = $flags('lessons');
    if (!array_filter($courses, static fn(array $course): bool => isset($selected[$course['id']]))) {
        throw new DomainException('حداقل یک دوره انتخاب کنید.');
    }
    $enabled = isset($_POST['enabled']) ? 1 : 0;
    $newKey = transaction(function () use ($publisher, $id, $courses, $label, $contact, $limit, $enabled, $selected, $fullCourses, $chapters, $lessons) {
        $key = null;
        if ($id) {
            $license = row('SELECT id FROM licenses WHERE id=? AND publisher_id=? FOR UPDATE', [$id, $publisher]);
            if (!$license) {
                throw new DomainException('لایسنس یافت نشد.');
            }
            $count = query('SELECT COUNT(*) FROM activations WHERE license_id=?', [$id])->fetchColumn();
            if ($limit < $count) {
                throw new DomainException('سقف جدید از تعداد فعال‌سازی‌های ثبت‌شده کمتر است.');
            }
            query('UPDATE licenses SET label=?, viewer_contact=?, device_limit=?, enabled=? WHERE id=?', [$label, $contact, $limit, $enabled, $id]);
            query('DELETE FROM license_courses WHERE license_id=?', [$id]);
            query('DELETE FROM license_chapters WHERE license_id=?', [$id]);
            query('DELETE FROM license_lessons WHERE license_id=?', [$id]);
        } else {
            global $db;
            $key = 'XP-' . bin2hex(random_bytes(24));
            query('INSERT INTO licenses (publisher_id,label,viewer_contact,key_hash,device_limit,enabled) VALUES (?,?,?,?,?,?)',
                [$publisher, $label, $contact, hash('sha256', $key), $limit, $enabled]);
            $id = (int) $db->lastInsertId();
        }
        foreach ($courses as $course) {
            $courseId = $course['id'];
            if (!isset($selected[$courseId])) {
                continue;
            }
            query('INSERT INTO license_courses VALUES (?,?,?)', [$id, $courseId, (int) isset($fullCourses[$courseId])]);
            foreach ($course['chapters'] as $chapter) {
                if (isset($chapters[$chapter['id']])) {
                    query('INSERT INTO license_chapters VALUES (?,?)', [$id, $chapter['id']]);
                }
                foreach ($chapter['lessons'] as $lesson) {
                    if (isset($lessons[$lesson['id']])) {
                        query('INSERT INTO license_lessons VALUES (?,?)', [$id, $lesson['id']]);
                    }
                }
            }
        }
        return $key;
    });
    if ($newKey !== null) {
        $_SESSION['new_key'] = $newKey;
    }
}

function playback(int $id): ?array
{
    return row('SELECT l.* FROM lessons l JOIN chapters h ON h.id=l.chapter_id
        JOIN license_courses lc ON lc.course_id=h.course_id
        JOIN licenses n ON n.id=lc.license_id AND n.enabled=1
        JOIN activations a ON a.license_id=n.id
        LEFT JOIN license_chapters ch ON ch.license_id=n.id AND ch.chapter_id=h.id
        LEFT JOIN license_lessons le ON le.license_id=n.id AND le.lesson_id=l.id
        WHERE l.id=? AND a.browser_hash=? AND (lc.full_access=1 OR ch.chapter_id IS NOT NULL OR le.lesson_id IS NOT NULL)
        LIMIT 1', [$id, browserHash()]);
}

function uploadVideo(array $config): string
{
    $file = $_FILES['video'] ?? [];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new DomainException('آپلود کامل نشد. فایل و محدودیت حجم PHP را بررسی کنید.');
    }
    if ((new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) !== 'video/mp4') {
        throw new DomainException('برای آپلود، فایل ویدئویی MP4 انتخاب کنید.');
    }
    $storage = $config['storage'];
    if ((!is_dir($storage) && !mkdir($storage, 0750, true)) ||
        file_put_contents($storage . '/.htaccess', "Require all denied\n", LOCK_EX) === false) {
        throw new DomainException('مسیر ذخیره‌سازی در دسترس نیست.');
    }
    $key = bin2hex(random_bytes(24)) . '.mp4';
    if (!move_uploaded_file($file['tmp_name'], $storage . '/' . $key)) {
        throw new DomainException('ذخیرهٔ ویدئو انجام نشد.');
    }
    return $key;
}

function streamVideo(string $path): never
{
    $file = is_file($path) ? fopen($path, 'rb') : false;
    if (!$file) {
        http_response_code(404);
        exit;
    }
    session_write_close();
    $size = fstat($file)['size'];
    $start = 0;
    $end = $size - 1;
    $range = $_SERVER['HTTP_RANGE'] ?? '';
    if ($range !== '') {
        if (!preg_match('/\Abytes=(\d*)-(\d*)\z/', $range, $parts) || ($parts[1] === '' && $parts[2] === '')) {
            $start = $size;
        } elseif ($parts[1] === '') {
            $start = max(0, $size - (int) $parts[2]);
        } else {
            $start = (int) $parts[1];
            $end = $parts[2] === '' ? $end : min($end, (int) $parts[2]);
        }
        if ($start > $end) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Type: video/mp4');
    header('Accept-Ranges: bytes');
    $remaining = $end - $start + 1;
    header('Content-Length: ' . $remaining);
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        fseek($file, $start);
        while ($remaining > 0 && !connection_aborted()) {
            $chunk = fread($file, min(65536, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
        }
    }
    fclose($file);
    exit;
}
