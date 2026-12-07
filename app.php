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
    $input = $_POST[$name] ?? '';
    $value = is_string($input) ? trim($input) : '';
    $length = strlen($value) <= $max * 4 ? preg_match_all('/./us', $value) : false;
    if (!is_string($input) || ($required && $value === '') || $length === false || $length > $max) {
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
            $chapter['lessons'] = query("SELECT id,title,description,kind,position,CASE WHEN kind='text' THEN source END AS body,
                (kind='upload' AND source LIKE 'hls:%') AS is_hls
                FROM lessons WHERE chapter_id=? ORDER BY position,id", [$chapter['id']])->fetchAll();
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
    $files = transaction(function () use ($type, $id, $publisher) {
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
                query('DELETE FROM license_lessons WHERE lesson_id=?', [$lesson['id']]);
                query('DELETE FROM lessons WHERE id=?', [$lesson['id']]);
                if ($lesson['kind'] === 'upload') {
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
            $reference = bin2hex(random_bytes(12));
            $key = licenseKey($reference, true);
            query('INSERT INTO licenses (publisher_id,label,viewer_contact,key_hash,device_limit,enabled,public_id,copy_ready) VALUES (?,?,?,?,?,?,?,1)',
                [$publisher, $label, $contact, hash('sha256', $key), $limit, $enabled, $reference]);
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
    return row('SELECT l.*,h.course_id FROM lessons l JOIN chapters h ON h.id=l.chapter_id
        JOIN license_courses lc ON lc.course_id=h.course_id
        JOIN licenses n ON n.id=lc.license_id AND n.enabled=1
        JOIN activations a ON a.license_id=n.id
        LEFT JOIN license_chapters ch ON ch.license_id=n.id AND ch.chapter_id=h.id
        LEFT JOIN license_lessons le ON le.license_id=n.id AND le.lesson_id=l.id
        WHERE l.id=? AND a.browser_hash=? AND (lc.full_access=1 OR ch.chapter_id IS NOT NULL OR le.lesson_id IS NOT NULL)
        LIMIT 1', [$id, browserHash()]);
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
