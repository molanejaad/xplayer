<?php
declare(strict_types=1);
require __DIR__ . '/app.php';

$local = __DIR__ . '/config.local.php';
$config = require is_file($local) ? $local : __DIR__ . '/config.example.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
session_start([
    'use_strict_mode' => 1,
    'cookie_path' => '/',
    'cookie_secure' => $config['secure_cookies'],
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$publisher = (int) ($_SESSION['publisher'] ?? 0);
$page = (string) ($_GET['page'] ?? 'home');
$id = max(0, (int) ($_GET['id'] ?? 0));
$error = '';
$signup = $config['publisher_signup'];
$db = null;
try {
    if ($page !== 'home' || $_SERVER['REQUEST_METHOD'] === 'POST') {
        $db = new PDO($config['dsn'], $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            throw new DomainException('فرم دریافت نشد. برای آپلودهای بزرگ، محدودیت post_max_size را بررسی کنید.');
        }
        if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
            throw new DomainException('فرم منقضی شده است. دوباره تلاش کنید.');
        }
        $action = $_POST['action'] ?? '';
        $target = (int) ($_POST['id'] ?? 0);
        if ($action === 'activate') {
            activate(field('key', 128));
            go('watch');
        }
        if (in_array($action, ['login', 'signup'], true)) {
            $email = strtolower(field('email', 254));
            $password = (string) ($_POST['password'] ?? '');
            if ($action === 'signup') {
                if (!$signup || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10 || strlen($password) > 72) {
                    throw new DomainException('ثبت‌نام فعال باشد، ایمیل معتبر و رمز عبور بین ۱۰ تا ۷۲ بایت باشد.');
                }
                try {
                    query('INSERT INTO publishers (name,email,password_hash) VALUES (?,?,?)',
                        [field('name', 120), $email, password_hash($password, PASSWORD_DEFAULT)]);
                } catch (PDOException $exception) {
                    if ($exception->getCode() !== '23000') {
                        throw $exception;
                    }
                    throw new DomainException('این ایمیل قبلاً ثبت شده است.');
                }
            }
            $account = row('SELECT * FROM publishers WHERE email=?', [$email]);
            if (!$account || strlen($password) > 72 || !password_verify($password, $account['password_hash'])) {
                throw new DomainException('ایمیل یا رمز عبور صحیح نیست.');
            }
            session_regenerate_id(true);
            $_SESSION = ['publisher' => $account['id'], 'csrf' => bin2hex(random_bytes(32))];
            go('courses');
        }
        if (!$publisher) {
            go('login');
        }
        if ($action === 'logout') {
            $_SESSION = [];
            session_regenerate_id(true);
            go('home');
        }
        if ($action === 'course') {
            $contact = field('contact', 2000, false);
            $values = [field('title'), field('description', 12000, false), $contact];
            if ($target) {
                owned('course', $target, $publisher);
                query('UPDATE courses SET title=?,description=?,contact=? WHERE id=?', [...$values, $target]);
            } else {
                query('INSERT INTO courses (title,description,contact,publisher_id) VALUES (?,?,?,?)', [...$values, $publisher]);
            }
            go('courses');
        }
        if ($action === 'chapter') {
            $title = field('title');
            $position = max(0, min(999999, (int) ($_POST['position'] ?? 0)));
            if ($target) {
                owned('chapter', $target, $publisher);
                query('UPDATE chapters SET title=?,position=? WHERE id=?', [$title, $position, $target]);
            } else {
                $course = (int) ($_POST['course'] ?? 0);
                owned('course', $course, $publisher);
                query('INSERT INTO chapters (course_id,title,position) VALUES (?,?,?)', [$course, $title, $position]);
            }
            go('courses');
        }
        if ($action === 'lesson') {
            $title = field('title');
            $description = field('description', 12000, false);
            $position = max(0, min(999999, (int) ($_POST['position'] ?? 0)));
            if ($target) {
                owned('lesson', $target, $publisher);
                query('UPDATE lessons SET title=?,description=?,position=? WHERE id=?', [$title, $description, $position, $target]);
            } else {
                $chapter = (int) ($_POST['chapter'] ?? 0);
                owned('chapter', $chapter, $publisher);
                $kind = $_POST['kind'] ?? '';
                $source = match ($kind) {
                    'upload' => uploadVideo($config),
                    'video', 'link' => webUrl(field('source', 2000)),
                    default => throw new DomainException('نوع محتوا را انتخاب کنید.'),
                };
                try {
                    query('INSERT INTO lessons (chapter_id,title,description,position,kind,source) VALUES (?,?,?,?,?,?)',
                        [$chapter, $title, $description, $position, $kind, $source]);
                } catch (Throwable $exception) {
                    if ($kind === 'upload') {
                        unlink($config['storage'] . '/' . $source);
                    }
                    throw $exception;
                }
            }
            go('courses');
        }
        if ($action === 'license') {
            if (($_POST['complete'] ?? '') !== '1') {
                throw new DomainException('فرم کامل دریافت نشد. محدودیت max_input_vars را در PHP بررسی کنید.');
            }
            saveLicense($publisher, $target, catalog($publisher));
            go('licenses');
        }
        throw new DomainException('درخواست ناشناخته است.');
    }

    if ($page === 'media') {
        $media = playback($id);
        if (!$media) {
            http_response_code(404);
            exit;
        }
        if ($media['kind'] === 'upload') {
            streamVideo($config['storage'] . '/' . $media['source']);
        }
        header('Location: ' . $media['source'], true, 302);
        exit;
    }
} catch (DomainException $exception) {
    $error = $exception->getMessage();
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    http_response_code(503);
    $page = 'setup';
}

if (in_array($page, ['courses', 'licenses', 'license'], true) && !$publisher) {
    go('login');
}
if ($page === 'watch' && browserHash() === '') {
    setcookie('xp_browser', bin2hex(random_bytes(32)), [
        'expires' => time() + 400 * 86400, 'path' => '/', 'secure' => $config['secure_cookies'],
        'httponly' => true, 'samesite' => 'Lax',
    ]);
}
try {
    if ($page === 'courses' || $page === 'license') {
        $courses = catalog($publisher);
    }
    if ($page === 'license') {
        $license = $id ? owned('license', $id, $publisher) : null;
        $courseGrants = $id ? query('SELECT course_id,full_access FROM license_courses WHERE license_id=?', [$id])->fetchAll(PDO::FETCH_KEY_PAIR) : [];
        $chapterGrants = $id ? query('SELECT chapter_id FROM license_chapters WHERE license_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN) : [];
        $lessonGrants = $id ? query('SELECT lesson_id FROM license_lessons WHERE license_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN) : [];
    }
    if ($page === 'licenses') {
        $licenses = query('SELECT n.*, (SELECT COUNT(*) FROM activations a WHERE a.license_id=n.id) AS used
            FROM licenses n WHERE publisher_id=? ORDER BY id DESC', [$publisher])->fetchAll();
        $newKey = $_SESSION['new_key'] ?? null;
        unset($_SESSION['new_key']);
    }
    if ($page === 'watch') {
        $browser = browserHash();
        $watchCourses = query('SELECT DISTINCT c.* FROM courses c JOIN license_courses lc ON lc.course_id=c.id
            JOIN licenses n ON n.id=lc.license_id AND n.enabled=1 JOIN activations a ON a.license_id=n.id
            WHERE a.browser_hash=? ORDER BY c.id DESC', [$browser])->fetchAll();
        $allowedIds = query('SELECT DISTINCT l.id FROM lessons l JOIN chapters h ON h.id=l.chapter_id
            JOIN license_courses lc ON lc.course_id=h.course_id
            JOIN licenses n ON n.id=lc.license_id AND n.enabled=1 JOIN activations a ON a.license_id=n.id
            LEFT JOIN license_chapters ch ON ch.license_id=n.id AND ch.chapter_id=h.id
            LEFT JOIN license_lessons le ON le.license_id=n.id AND le.lesson_id=l.id
            WHERE a.browser_hash=? AND (lc.full_access=1 OR ch.chapter_id IS NOT NULL OR le.lesson_id IS NOT NULL)', [$browser])->fetchAll(PDO::FETCH_COLUMN);
        $allowed = array_fill_keys($allowedIds, true);
        $playing = $id ? playback($id) : null;
    }
} catch (DomainException $exception) {
    http_response_code(404);
    $error = $exception->getMessage();
    $page = 'missing';
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    http_response_code(503);
    $page = 'setup';
}

require __DIR__ . '/views.php';
