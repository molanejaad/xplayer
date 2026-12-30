<?php
declare(strict_types=1);
require_once __DIR__ . '/billing.php';
require_once __DIR__ . '/database-upgrades.php';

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

function openDatabase(array $config): PDO
{
    $db = new PDO($config['dsn'], $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    try {
        upgradeDatabase($db);
    } catch (Throwable $exception) {
        error_log('Videro database upgrade: ' . $exception->getMessage());
        databaseUpgradeError($exception instanceof PDOException ? 'MySQL ' . ($exception->errorInfo[1] ?? '') : $exception->getMessage());
    }
    return $db;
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
    $input = $_POST[$name] ?? '';
    $value = is_string($input) ? trim($input) : '';
    $length = strlen($value) <= $max * 4 ? preg_match_all('/./us', $value) : false;
    if (!is_string($input) || ($required && $value === '') || $length === false || $length > $max) {
        throw new DomainException('فیلدهای فرم را بررسی کنید.');
    }
    return $value;
}

/** Text of a form field, with line ends counted once, as the browser's own limit does. */
function longField(string $name, int $max, string $empty): string
{
    $_POST[$name] = str_replace("\r\n", "\n", is_string($_POST[$name] ?? null) ? $_POST[$name] : '');
    if (trim($_POST[$name]) === '') throw new DomainException($empty);
    try {
        return field($name, $max);
    } catch (DomainException) {
        throw new DomainException('متن طولانی است؛ حداکثر ' . fa($max) . ' حرف بنویسید.');
    }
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

/** First $length characters of a UTF-8 string. The server has no mbstring, so this uses PCRE. */
function textStart(string $text, int $length): string
{
    return preg_match('/\A.{0,' . max(0, $length) . '}/us', $text, $match) ? $match[0] : '';
}

const COVER_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

/** Course cover images live in storage/covers/<course id>.<ext>, so no database column is needed. */
function coverFile(array $config, int $course): ?string
{
    foreach (COVER_TYPES as $extension) {
        $path = $config['storage'] . "/covers/$course.$extension";
        if (is_file($path)) {
            return $path;
        }
    }
    return null;
}

function coverUrl(array $config, int $course): ?string
{
    $file = coverFile($config, $course);
    return $file ? "?page=cover&id=$course&v=" . filemtime($file) : null;
}

/** Checks the uploaded cover before anything is saved. Returns [temporary file, extension] or null when none was sent. */
function uploadedCover(): ?array
{
    $file = $_FILES['cover'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > 5 * 1048576) {
        throw new DomainException('حجم تصویر کاور باید کمتر از ۵ مگابایت باشد.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new DomainException('آپلود تصویر کاور کامل نشد. دوباره امتحان کنید.');
    }
    $extension = COVER_TYPES[(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])] ?? null;
    if (!$extension || !@getimagesize($file['tmp_name'])) {
        throw new DomainException('برای کاور یک تصویر JPG، PNG یا WebP انتخاب کنید.');
    }
    return [$file['tmp_name'], $extension];
}

function removeCover(array $config, int $course): void
{
    foreach (COVER_TYPES as $extension) {
        $path = $config['storage'] . "/covers/$course.$extension";
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

function storeCover(array $config, int $course, array $cover): void
{
    $directory = privateStorage($config) . '/covers';
    if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new DomainException('پوشهٔ تصویرهای کاور ساخته نشد.');
    }
    removeCover($config, $course);
    if (!move_uploaded_file($cover[0], "$directory/$course.{$cover[1]}")) {
        throw new DomainException('ذخیرهٔ تصویر کاور ممکن نشد.');
    }
}


const MINI_LESSON_LIMIT = 3;
const MINI_MAX_SECONDS = 3600; // all mini course videos together, so nobody hands out a whole course for free
const MINI_OUTLINE_SECTIONS = 60;
const MINI_OUTLINE_ITEMS = 120;

/** Length of an MP4 file in whole seconds, read from its moov/mvhd box, so the server needs no ffprobe. */
function mp4Duration(string $path): ?int
{
    $file = @fopen($path, 'rb');
    if (!$file) {
        return null;
    }
    try {
        $find = function (int $start, int $end, string $type) use ($file): ?array {
            for ($offset = $start; $offset + 8 <= $end;) {
                fseek($file, $offset);
                $header = fread($file, 8);
                if (strlen($header) < 8) {
                    return null;
                }
                $length = unpack('N', $header)[1];
                $headerLength = 8;
                if ($length === 1) {
                    $large = fread($file, 8);
                    if (strlen($large) < 8) {
                        return null;
                    }
                    $length = unpack('J', $large)[1];
                    $headerLength = 16;
                } elseif ($length === 0) {
                    $length = $end - $offset;
                }
                if ($length < $headerLength) {
                    return null;
                }
                if (substr($header, 4, 4) === $type) {
                    return [$offset + $headerLength, min($end, $offset + $length)];
                }
                $offset += $length;
            }
            return null;
        };
        $moov = $find(0, (int) filesize($path), 'moov');
        $mvhd = $moov ? $find($moov[0], $moov[1], 'mvhd') : null;
        if (!$mvhd) {
            return null;
        }
        fseek($file, $mvhd[0]);
        $data = (string) fread($file, 32);
        $long = ord($data[0] ?? "\0") === 1;
        if (strlen($data) < ($long ? 32 : 20)) {
            return null;
        }
        $scale = unpack('N', substr($data, $long ? 20 : 12, 4))[1];
        $length = $long ? unpack('J', substr($data, 24, 8))[1] : unpack('N', substr($data, 16, 4))[1];
        return $scale > 0 && $length > 0 ? (int) ceil($length / $scale) : null;
    } finally {
        fclose($file);
    }
}

/** The full course outline a teacher writes under a mini course: [['title' => ..., 'items' => [...]], ...]. */
function miniOutline(?string $json): array
{
    $outline = $json ? json_decode($json, true) : null;
    return is_array($outline) ? $outline : [];
}

/** Minutes for messages, in Persian digits. */
function faMinutes(int $seconds, bool $up = true): string
{
    $minutes = $up ? (int) ceil($seconds / 60) : intdiv(max(0, $seconds), 60);
    return strtr((string) $minutes, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

/** The ?c= token of a free mini course link, or '' when the request has none. */
const MINI_TOKEN_PATTERN = '/\A(?:[a-z0-9]{8}|[a-f0-9]{24})\z/'; // short codes, and the long ones made before them

function freeTokenParam(): string
{
    $token = $_GET['c'] ?? '';
    return is_string($token) && preg_match(MINI_TOKEN_PATTERN, $token) ? $token : '';
}

/** A short mini course code for its link: 8 letters and digits, without look-alikes such as 0/o and 1/l. */
function newMiniToken(): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
    $token = '';
    for ($i = 0; $i < 8; $i++) {
        $token .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $token;
}

/** A lesson of a free mini course, for anyone who has the link. */
function freePlayback(int $id, string $token): ?array
{
    $lesson = row('SELECT l.*,h.course_id FROM lessons l JOIN chapters h ON h.id=l.chapter_id WHERE l.id=? AND h.free_token=?', [$id, $token]);
    return $lesson && !courseClosed((int) $lesson['course_id']) ? $lesson : null;
}

/** The teacher's other mini courses that a visitor can watch now, newest first. The teacher can keep one out of this list. */
function otherMiniCourses(int $chapter, int $publisher): array
{
    if (databaseUpgradeError()) return []; // the page itself still plays
    return query("SELECT h.title,h.free_token,c.id AS course_id,c.title AS course_title,COUNT(*) AS lessons,COALESCE(SUM(l.duration_seconds),0) AS seconds
        FROM courses c JOIN chapters h ON h.course_id=c.id JOIN lessons l ON l.chapter_id=h.id
        WHERE c.publisher_id=? AND h.free_token IS NOT NULL AND h.free_listed=1 AND h.id<>?
            AND l.kind<>'video' AND (l.kind<>'upload' OR l.video_status IS NULL OR l.video_status='ready')
        GROUP BY h.id,h.title,h.free_token,c.id,c.title ORDER BY h.id DESC LIMIT 60", [$publisher, $chapter])->fetchAll();
}

/** A link to the main site, absolute when the main site has its own host (the mini course page runs on the player host). */
function siteUrl(array $config, string $query): string
{
    $origin = $config['site_origin'] ?? null;
    return is_string($origin) && $origin !== '' ? rtrim($origin, '/') . '/' . $query : $query;
}

/** Public address of a mini course. It lives on the player host, where the protected stream is allowed. */
/** The link a teacher shares: short, on the main site, e.g. https://videro.ir/m/k7mq2xpa. It forwards to the player page. */
function miniCourseUrl(array $config, string $token): string
{
    $origin = $config['site_origin'] ?? null;
    if (!is_string($origin) || $origin === '') {
        $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
        $origin = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    return rtrim($origin, '/') . '/m/' . $token;
}

/** Where a mini course actually plays: the player host. */
function miniPlayUrl(array $config, string $token): string
{
    $origin = playerOrigin($config);
    if ($origin === null) {
        $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
        $origin = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    return rtrim($origin, '/') . '/?page=free&c=' . $token;
}


const PUBLISHER_UNKNOWN = 'این شماره در ویدرو حساب مدرس ندارد.';

// A lesson that moved to another chapter leaves its individual grants behind: licenses that had only that
// lesson ticked stop seeing it, and access to it now follows the new chapter. An exclusion meant "this
// chapter, without this lesson", so it goes too. Moving inside the same chapter changes none of this.
function lessonsLeftChapter(array $lessons): void
{
    if (!$lessons) return;
    $marks = implode(',', array_fill(0, count($lessons), '?'));
    query("DELETE FROM license_lessons WHERE lesson_id IN ($marks)", array_values($lessons));
    query("DELETE FROM license_exclusions WHERE lesson_id IN ($marks)", array_values($lessons));
}

function backToCourse(int $course): never
{
    header('Location: ?page=courses' . ($course > 0 ? '&course=' . $course : ''), true, 303);
    exit;
}

function form(string $action, array $values = []): void
{
    echo '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
    // Each rendered form gets its own id, so the server can tell a second send of the same form (see index.php).
    echo '<input type="hidden" name="once" value="' . bin2hex(random_bytes(12)) . '">';
    foreach (['action' => $action] + $values as $name => $value) {
        echo '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
}

function catalog(int $publisher): array
{
    $courses = query('SELECT * FROM courses WHERE publisher_id=? ORDER BY id DESC', [$publisher])->fetchAll();
    foreach ($courses as &$course) {
        $chapters = query('SELECT * FROM chapters WHERE course_id=? ORDER BY position,id', [$course['id']])->fetchAll();
        foreach ($chapters as &$chapter) {
            $chapter['lessons'] = query("SELECT id,title,description,kind,position,duration_seconds,size_bytes,video_status,CASE WHEN kind IN ('text','exam') THEN source END AS body,
                (kind='upload' AND source LIKE 'hls:%') AS is_hls,
                (SELECT COUNT(*) FROM license_lessons t WHERE t.lesson_id=lessons.id) AS ticked,
                questions,(SELECT COUNT(*) FROM lesson_questions q WHERE q.lesson_id=lessons.id) AS asked
                FROM lessons WHERE chapter_id=? ORDER BY position,id", [$chapter['id']])->fetchAll();
        }
        unset($chapter);
        // The free mini course is a chapter of its own; it never shows among the paid chapters.
        $course['mini'] = array_values(array_filter($chapters, fn ($chapter) => $chapter['free_token'] !== null && empty($chapter['free_announce'])))[0] ?? null;
        // A second one, made only for the course's announcement (announcements.php).
        $course['announce_mini'] = array_values(array_filter($chapters, fn ($chapter) => $chapter['free_token'] !== null && !empty($chapter['free_announce'])))[0] ?? null;
        $course['chapters'] = array_values(array_filter($chapters, fn ($chapter) => $chapter['free_token'] === null));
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

function privateStorage(array $config): string
{
    $path = $config['storage'];
    if ((!is_dir($path) && !@mkdir($path, 0750, true) && !is_dir($path)) ||
        (!is_file($path . '/.htaccess') && file_put_contents($path . '/.htaccess', "Require all denied\n", LOCK_EX) === false)) {
        throw new DomainException('مسیر ذخیره‌سازی در دسترس نیست.');
    }
    return $path;
}

function licenseKey(string $reference, bool $initialize = false): string
{
    global $config;
    $secret = $config['key_secret'] ?? null;
    if ($secret === null) {
        $path = privateStorage($config) . '/.license-secret.php';
        $file = @fopen($path, $initialize ? 'c+b' : 'rb');
        if (!$file) {
            throw new DomainException('راز صدور کلید در دسترس نیست.');
        }
        try {
            if (!flock($file, $initialize ? LOCK_EX : LOCK_SH)) {
                throw new DomainException('خواندن راز صدور کلید ممکن نیست.');
            }
            $stored = stream_get_contents($file);
            $prefix = '<?php http_response_code(404); exit; ?>' . "\n";
            if ($stored === '' && $initialize) {
                $secret = bin2hex(random_bytes(32));
                $contents = $prefix . $secret;
                if (fwrite($file, $contents) !== strlen($contents) || !fflush($file)) {
                    throw new DomainException('ذخیرهٔ راز صدور کلید ممکن نیست.');
                }
            } elseif (is_string($stored) && str_starts_with($stored, $prefix)) {
                $secret = substr($stored, strlen($prefix));
            }
        } finally {
            fclose($file);
        }
    }
    if (!is_string($secret) || !preg_match('/\A[a-f0-9]{64}\z/i', $secret)) {
        throw new DomainException('راز صدور کلید معتبر نیست.');
    }
    return 'XP-' . substr(hash_hmac('sha256', 'xplayer-license:' . $reference, hex2bin($secret)), 0, 48);
}

function copyLicense(int $publisher, int $id, bool $replaceLegacy): string
{
    return transaction(function () use ($publisher, $id, $replaceLegacy) {
        $license = row('SELECT * FROM licenses WHERE id=? AND publisher_id=? FOR UPDATE', [$id, $publisher]);
        if (!$license) {
            throw new DomainException('لایسنس یافت نشد.');
        }
        if (!$license['copy_ready'] && !$replaceLegacy) {
            throw new DomainException('برای لایسنس قدیمی ابتدا کلید قابل کپی صادر کنید.');
        }
        $key = licenseKey($license['public_id'], !$license['copy_ready']);
        $hash = hash('sha256', $key);
        if (!$license['copy_ready']) {
            query('UPDATE licenses SET key_hash=?,copy_ready=1 WHERE id=?', [$hash, $id]);
        } elseif (!hash_equals($license['key_hash'], $hash)) {
            throw new DomainException('راز صدور کلید با تنظیمات زمان ساخت لایسنس مطابقت ندارد.');
        }
        return $key;
    });
}

function deleteContent(string $type, int $id, int $publisher, array $config): void
{
    $exams = [];
    $files = transaction(function () use ($type, $id, $publisher, &$exams) {
        $content = owned($type, $id, $publisher);
        $courseId = match ($type) {
            'course' => $id,
            'chapter' => $content['course_id'],
            'lesson' => query('SELECT course_id FROM chapters WHERE id=?', [$content['chapter_id']])->fetchColumn(),
        };
        row('SELECT id FROM courses WHERE id=? AND publisher_id=? FOR UPDATE', [$courseId, $publisher]);
        $content = owned($type, $id, $publisher);
        $chapters = match ($type) {
            'course' => query('SELECT id FROM chapters WHERE course_id=? FOR UPDATE', [$id])->fetchAll(PDO::FETCH_COLUMN),
            'chapter' => [$id],
            'lesson' => [$content['chapter_id']],
        };
        $files = [];
        foreach ($chapters as $chapterId) {
            row('SELECT id FROM chapters WHERE id=? FOR UPDATE', [$chapterId]);
            $lessons = $type === 'lesson'
                ? query('SELECT * FROM lessons WHERE id=? FOR UPDATE', [$id])->fetchAll()
                : query('SELECT * FROM lessons WHERE chapter_id=? FOR UPDATE', [$chapterId])->fetchAll();
            foreach ($lessons as $lesson) {
                if ($lesson['kind'] === 'exam') $exams[] = $lesson['source'];
                query('DELETE FROM license_lessons WHERE lesson_id=?', [$lesson['id']]);
                query('DELETE FROM lessons WHERE id=?', [$lesson['id']]);
                if ($lesson['kind'] === 'upload') {
                    if ((int) $lesson['size_bytes'] > 0 && $lesson['video_status'] !== 'failed') {
                        query('INSERT INTO storage_deletions (publisher_id,bytes,deleted_at) VALUES (?,?,?)', [$publisher, $lesson['size_bytes'], time()]);
                    }
                    $files[] = $lesson['source'];
                    if ($asset = hlsAsset($lesson['source'])) {
                        queueHlsDeletion($asset);
                    }
                }
            }
            if ($type !== 'lesson') {
                query('DELETE FROM license_chapters WHERE chapter_id=?', [$chapterId]);
                query('DELETE FROM chapters WHERE id=?', [$chapterId]);
            }
        }
        if ($type === 'course') {
            query('DELETE FROM license_courses WHERE course_id=?', [$id]);
            query('DELETE FROM courses WHERE id=?', [$id]);
        }
        return $files;
    });
    foreach ($exams as $exam) {
        removeExamImages($config, $exam);
    }
    foreach ($files as $file) {
        if ($asset = hlsAsset($file)) {
            finishHlsDeletion($config, $asset);
        } else {
            removeVideo($file, $config);
        }
    }
}

function lessonText(string $html): string
{
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $body = $document->getElementsByTagName('body')->item(0);
    $render = static function (DOMNode $node) use (&$render): string {
        if ($node instanceof DOMText) {
            return e($node->nodeValue);
        }
        if (!$node instanceof DOMElement || in_array($node->tagName, ['script', 'style', 'iframe', 'object', 'template', 'svg', 'math'], true)) {
            return '';
        }
        $content = '';
        foreach ($node->childNodes as $child) {
            $content .= $render($child);
        }
        $tag = $node->tagName;
        if ($tag === 'br') {
            return '<br>';
        }
        if (!in_array($tag, ['body', 'div', 'p', 'span', 'font', 'h2', 'h3', 'h4', 'b', 'strong', 'i', 'em', 'u', 'ol', 'ul', 'li', 'blockquote'], true)) {
            return $content;
        }
        $style = [];
        $direction = strtolower($node->getAttribute('dir'));
        $align = strtolower($node->getAttribute('align'));
        $color = $node->getAttribute('color');
        $size = ['', '12px', '14px', '16px', '18px', '22px', '28px', '36px'][(int) $node->getAttribute('size')] ?? '';
        foreach (explode(';', $node->getAttribute('style')) as $declaration) {
            [$property, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            $value = strtolower(trim($value));
            switch (strtolower(trim($property))) {
                case 'text-align': $align = $value; break;
                case 'direction': $direction = $value; break;
                case 'color': $color = $value; break;
                case 'font-size': $size = $value; break;
                case 'font-weight':
                    if (in_array($value, ['bold', '700'], true)) $style[] = 'font-weight:bold';
                    break;
                case 'font-style':
                    if ($value === 'italic') $style[] = 'font-style:italic';
                    break;
                case 'text-decoration':
                case 'text-decoration-line':
                    if ($value === 'underline') $style[] = 'text-decoration:underline';
                    break;
            }
        }
        if (in_array($align, ['left', 'right', 'center', 'justify'], true)) $style[] = 'text-align:' . $align;
        if (in_array($direction, ['rtl', 'ltr'], true)) $style[] = 'direction:' . $direction;
        if (preg_match('/\A(?:#[a-f0-9]{6}|rgb\(\d{1,3},\s*\d{1,3},\s*\d{1,3}\))\z/i', $color)) $style[] = 'color:' . $color;
        if (preg_match('/\A(?:1[2-9]|[23][0-9]|4[0-8])px\z/', $size)) $style[] = 'font-size:' . $size;
        if ($tag === 'body') {
            return $content;
        }
        $tag = $tag === 'font' ? 'span' : $tag;
        $attributes = $style ? ' style="' . e(implode(';', $style)) . '"' : '';
        return "<$tag$attributes>$content</$tag>";
    };
    return $body ? $render($body) : '';
}

function readLessonText(): string
{
    $text = lessonText(field('body', 40000));
    if (trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\r\n\xc2\xa0") === '') {
        throw new DomainException('متن جلسه را وارد کنید.');
    }
    return $text;
}

function browserHash(): string
{
    $token = (string) ($_COOKIE['xp_browser'] ?? '');
    return preg_match('/\A[a-f0-9]{64}\z/', $token) ? hash('sha256', $token) : '';
}

function viewerPlatform(): string
{
    $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if (preg_match('~(?:^|\s)(?:Videro|XPlayer)Windows/[0-9]+(?:\s|$)~', $agent)) return 'windows';
    if (preg_match('~(?:^|\s)(?:Videro|XPlayer)Android/[0-9]+(?:\s|$)~', $agent)) return 'android';
    return 'web';
}

const PLATFORM_LABELS = ['web' => 'وب', 'android' => 'اندروید', 'windows' => 'ویندوز'];

function platformAccessSql(): string
{
    $platform = viewerPlatform();
    return $platform === 'web' ? "(a.platform IN ('web','legacy') AND n.web_device_limit>0)"
        : "(a.platform='$platform' AND n." . $platform . "_device_limit>0)";
}

const WEB_ACTIVATION_COUNT = "COUNT(DISTINCT CASE WHEN a.platform IN ('web','legacy') THEN a.browser_hash END)";
const ANDROID_ACTIVATION_COUNT = "COUNT(DISTINCT CASE WHEN a.platform='android' THEN a.browser_hash END)";
const WINDOWS_ACTIVATION_COUNT = "COUNT(DISTINCT CASE WHEN a.platform='windows' THEN a.browser_hash END)";

function activationCount(int $licenseId, string $platform): int
{
    $scope = $platform === 'web' ? "platform IN ('web','legacy')" : 'platform=?';
    $params = $platform === 'web' ? [$licenseId] : [$licenseId, $platform];
    $hashes = query("SELECT browser_hash FROM activations WHERE license_id=? AND $scope FOR UPDATE", $params)->fetchAll(PDO::FETCH_COLUMN);
    return count(array_unique($hashes));
}

/** Devices of a license on every platform together; a legacy activation counts as web. */
function totalActivationCount(int $licenseId): int
{
    $devices = [];
    foreach (query('SELECT platform,browser_hash FROM activations WHERE license_id=? FOR UPDATE', [$licenseId])->fetchAll() as $row) {
        $devices[($row['platform'] === 'legacy' ? 'web' : $row['platform']) . ':' . $row['browser_hash']] = true;
    }
    return count($devices);
}

function claimLegacyAndroid(string $browser): void
{
    if ($browser === '' || viewerPlatform() !== 'android') return;
    $ids = query("SELECT license_id FROM activations WHERE browser_hash=? AND platform='legacy' ORDER BY license_id",
        [$browser])->fetchAll(PDO::FETCH_COLUMN);
    if (!$ids) return;
    transaction(function () use ($ids, $browser): void {
        foreach ($ids as $id) {
            $license = row('SELECT android_device_limit,enabled FROM licenses WHERE id=? FOR UPDATE', [$id]);
            if (!$license || !$license['enabled'] || !$license['android_device_limit'] ||
                row("SELECT 1 FROM activations WHERE license_id=? AND browser_hash=? AND platform='android'", [$id, $browser]) ||
                activationCount((int) $id, 'android') >= (int) $license['android_device_limit']) continue;
            query("UPDATE activations SET platform='android' WHERE license_id=? AND browser_hash=? AND platform='legacy'",
                [$id, $browser]);
        }
    });
}

/** Keys of other platforms are kept only as a hash. Their letters mean the same in either case. */
function oldKeyHash(string $key): string
{
    return hash('sha256', ctype_xdigit($key) ? strtolower($key) : $key);
}

/** The license a buyer's key from another platform was moved to, or 0. */
function oldKeyLicense(string $key): int
{
    return (int) query('SELECT license_id FROM license_old_keys WHERE key_hash=?', [oldKeyHash($key)])->fetchColumn();
}

function activate(string $key): void
{
    $browser = browserHash();
    if ($browser === '') {
        throw new DomainException('برای فعال‌سازی، کوکی مرورگر را فعال کنید و صفحه را دوباره باز کنید.');
    }
    $platform = viewerPlatform();
    $name = PLATFORM_LABELS[$platform];
    transaction(function () use ($key, $browser, $platform, $name) {
        $current = 'SELECT n.* FROM licenses n LEFT JOIN license_options o ON o.license_id=n.id
            WHERE n.enabled=1 AND (o.test_expires_at IS NULL OR o.test_expires_at>UNIX_TIMESTAMP())';
        $license = row($current . ' AND n.key_hash=? FOR UPDATE', [hash('sha256', $key)]);
        $moved = $license || databaseUpgradeError() ? false : oldKeyLicense($key);
        if ($moved) $license = row($current . ' AND n.id=? FOR UPDATE', [$moved]);
        if (!$license) {
            if (!$moved && preg_match('/\A[0-9a-f]{100,200}\z/i', $key)) { // how another platform's keys look
                throw new DomainException('این کلید هنوز به ویدرو منتقل نشده است. به پشتیبان دوره‌تان پیام بدهید.');
            }
            throw new DomainException('کلید معتبر یا فعال نیست.');
        }
        $id = (int) $license['id'];
        $limit = (int) $license[$platform . '_device_limit'];
        if ($limit === 0) {
            throw new DomainException("این لایسنس برای $name فعال نیست.");
        }
        $platforms = $platform === 'web' ? "platform IN ('web','legacy')" : "platform='$platform'";
        if (row("SELECT 1 FROM activations WHERE license_id=? AND browser_hash=? AND $platforms", [$id, $browser])) {
            return;
        }
        if (activationCount($id, $platform) >= $limit) {
            throw new DomainException("سهمیهٔ فعال‌سازی این کلید برای $name تکمیل شده است.");
        }
        if ($platform === 'android' &&
            query("UPDATE activations SET platform='android' WHERE license_id=? AND browser_hash=? AND platform='legacy'",
                [$id, $browser])->rowCount() > 0) {
            return;
        }
        $total = max(1, (int) $license['total_device_limit']);
        if ($total > LICENSE_DEVICES && devicesHeld((int) $license['publisher_id'])) $total = LICENSE_DEVICES;
        if (totalActivationCount($id) >= $total) {
            throw new DomainException('این کلید به سقف کل دستگاه‌هایش رسیده و روی دستگاه دیگری فعال است.');
        }
        query('INSERT INTO activations (license_id,browser_hash,platform) VALUES (?,?,?)', [$id, $browser, $platform]);
        chargeDevice((int) $license['publisher_id'], $id);
    });
}

function uploadVideo(array $config, ?string &$source): string
{
    $file = $_FILES['video'] ?? [];
    $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($uploadError !== UPLOAD_ERR_OK) {
        $limit = ini_get('upload_max_filesize');
        $message = match ($uploadError) {
            UPLOAD_ERR_INI_SIZE => "حجم فایل از سقف آپلود PHP بیشتر است (upload_max_filesize: $limit).",
            UPLOAD_ERR_FORM_SIZE => 'حجم فایل از سقف مجاز فرم بیشتر است.',
            UPLOAD_ERR_PARTIAL => 'انتقال فایل کامل نشد. دوباره تلاش کنید.',
            UPLOAD_ERR_NO_FILE => 'فایل ویدئو را انتخاب کنید.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'PHP نتوانست فایل را در مسیر موقت ذخیره کند. دسترسی نوشتن upload_tmp_dir را بررسی کنید.',
            default => 'PHP آپلود فایل را متوقف کرد.',
        };
        throw new DomainException($message);
    }
    if ((new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) !== 'video/mp4') {
        throw new DomainException('برای آپلود، فایل ویدئویی MP4 انتخاب کنید.');
    }
    $key = bin2hex(random_bytes(24)) . '.mp4';
    if (!empty($config['media_hls'])) {
        $asset = substr($key, 0, -4);
        $source = 'hls:' . $asset;
        hlsRequest($config, 'PUT', $asset, $file['tmp_name']);
        return $source;
    }
    if (!empty($config['media_ftps'])) {
        return storeFtpsVideo($file['tmp_name'], $key, $config);
    }
    $storage = privateStorage($config);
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
    [$start, $end] = videoRange($size);
    $remaining = $end - $start + 1;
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

function videoRange(int $size): array
{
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
    header('Content-Length: ' . ($end - $start + 1));
    return [$start, $end];
}
