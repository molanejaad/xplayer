<?php
declare(strict_types=1);
require __DIR__ . '/app.php';
require __DIR__ . '/view-helpers.php';
require __DIR__ . '/otp.php';
require __DIR__ . '/media-ftps.php';
require __DIR__ . '/media-hls.php';
require __DIR__ . '/access.php';
require __DIR__ . '/licenses.php';
require __DIR__ . '/bulk-licenses.php';
require __DIR__ . '/license-workbook.php';
require __DIR__ . '/batch-issue.php';
require_once __DIR__ . '/license-options.php';
require __DIR__ . '/app-releases.php';
require __DIR__ . '/announcements.php';
require __DIR__ . '/announcement-view.php';
require __DIR__ . '/terms.php';
require __DIR__ . '/questions.php';
require __DIR__ . '/tickets.php';
require __DIR__ . '/chats.php';

$local = __DIR__ . '/config.local.php';
$dev = __DIR__ . '/config.dev.php'; // git-ignored, local development only
$config = require is_file($dev) ? $dev : (is_file($local) ? $local : __DIR__ . '/config.example.php');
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
// Short mini course link, /m/CODE (IIS rewrites it to ?short=CODE): forward to the player page.
$short = $_GET['short'] ?? (preg_match('#\A/m/([^/?]+)/?(?:\?|\z)#', $_SERVER['REQUEST_URI'] ?? '', $match) ? $match[1] : null);
if ($short !== null) {
    if (!is_string($short) || !preg_match(MINI_TOKEN_PATTERN, $short)) {
        http_response_code(404);
        exit('لینک مینی‌دوره معتبر نیست.');
    }
    header('Location: ' . miniPlayUrl($config, $short), true, 302);
    exit;
}
$publisher = 0;
$playerHost = onPlayerHost($config);
$legacyPlayerHost = $config['legacy_player_host'] ?? '';
$legacyPlayer = is_string($legacyPlayerHost) && $legacyPlayerHost !== '' &&
    strcasecmp($_SERVER['HTTP_HOST'] ?? '', $legacyPlayerHost) === 0;
$page = (string) ($_GET['page'] ?? ($playerHost || $legacyPlayer ? 'watch' : 'home'));
if ($page === 'wallet') {
    // ZarinPal opens the payment page only for visitors it can see coming from this site. Only the site's address is sent.
    header('Referrer-Policy: strict-origin-when-cross-origin');
}
if (in_array($page, ['media', 'hls-session', 'hls-status'], true) &&
    nativeUpdateRequired($config, viewerPlatform())) {
    http_response_code(426);
    header('Content-Type: text/plain; charset=utf-8');
    exit(APP_UPDATE_MESSAGE);
}
if ($page === 'license-test' && !is_file(__DIR__ . '/licenceTest.php')) {
    http_response_code(404);
    exit;
}
$id = max(0, (int) ($_GET['id'] ?? 0));
$error = '';
$signup = $config['publisher_signup'];
$db = null;
try {
    if ($page !== 'home' || $_SERVER['REQUEST_METHOD'] === 'POST' ||
        isset($_SESSION['publisher']) || isset($_COOKIE['xp_publisher'])) {
        $db = openDatabase($config);
        $publisher = currentPublisher($config);
    }
    if ($page === 'contact' && $playerHost && $_SERVER['REQUEST_METHOD'] === 'GET') {
        header('Location: ' . siteUrl($config, '?page=contact'), true, 302);
        exit;
    }
    if ($page === 'chat' && !$playerHost && playerOrigin($config) !== null && $_SERVER['REQUEST_METHOD'] === 'GET') {
        // The viewer's key lives on the player's own address; the player hands it over.
        header('Location: ?page=watch&course=' . max(0, (int) ($_GET['course'] ?? 0)), true, 302);
        exit;
    }
    if ($page === 'watch') {
        redirectPlayer($config, $playerHost);
    }
    if ($page === 'free' && !$playerHost && playerOrigin($config) !== null && $_SERVER['REQUEST_METHOD'] === 'GET') {
        header('Location: ' . miniPlayUrl($config, freeTokenParam()) . ($id ? "&id=$id#lesson" : ''), true, 302);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && in_array($page, ['watch', 'media', 'hls-session', 'hls-status'], true)) {
        claimLegacyAndroid(browserHash());
    }
    if ($page === 'wallet-return') {
        // Back from the bank. ZarinPal itself is asked whether it was paid, so nothing in this address is trusted.
        $authority = $_GET['Authority'] ?? '';
        $payment = is_string($authority) && preg_match('/\A[A-Za-z0-9]{10,64}\z/', $authority)
            ? row('SELECT * FROM wallet_payments WHERE authority=?', [$authority]) : null;
        if ($payment) {
            $state = settleWalletPayment($config, $payment, true);
            if ((int) $payment['publisher_id'] === $publisher) {
                $_SESSION['wallet_notice'] = match ($state) {
                    'paid' => ['success', toman((int) $payment['amount']) . ' به کیف پول شما اضافه شد.'],
                    'failed' => ['error', 'پرداخت انجام نشد و مبلغی به کیف پول اضافه نشد. اگر پولی از حسابتان کم شده، بانک آن را برمی‌گرداند.'],
                    default => ['', 'هنوز تأیید پرداخت را از زرین‌پال نگرفته‌ایم. چند دقیقهٔ دیگر همین صفحه را تازه کنید؛ اگر پرداخت شده باشد خودکار اضافه می‌شود.'],
                };
            }
        }
        go('wallet');
    }
    if ($publisher && !in_array($page, ['home', 'watch', 'media', 'hls-session', 'hls-status', 'cover', 'free', 'exam-image', 'ticket-image', 'chat', 'message-image', 'lesson-progress'], true)) {
        renewPlan($publisher);
    }
    if ($page === 'license-bulk' && $publisher && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['template'])) {
        sendWorkbook('videro-sample', [['نام', 'واترمارک', 'کلید قبلی (اختیاری)'], ['علی رضایی', '09123456789', '']]);
    }
    if ($page === 'license-bulk' && $publisher && $_SERVER['REQUEST_METHOD'] === 'GET' && is_string($_GET['keys'] ?? null)) {
        sendBatchKeys($publisher, $_GET['keys']);
    }
    if ($page === 'cover') {
        // Course covers are public pictures, like a shop thumbnail.
        $file = coverFile($config, max(0, (int) ($_GET['id'] ?? 0)));
        session_write_close();
        if (!$file) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . array_search(pathinfo($file, PATHINFO_EXTENSION), COVER_TYPES, true));
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }
    if ($page === 'ticket-image') {
        $person = contactPerson($publisher);
        if ($person) sendTicketImage($config, $id, max(0, (int) ($_GET['n'] ?? 0)), $person);
        http_response_code(404);
        exit;
    }
    if ($page === 'message-image') {
        sendChatImage($config, $id, max(0, (int) ($_GET['n'] ?? 0)), $publisher);
    }
    if ($page === 'exam-image') {
        sendExamImage($config, $id, max(0, (int) ($_GET['q'] ?? 0)), $publisher ?: null);
    }
    if ($page === 'lesson-progress') {
        $token = $_GET['token'] ?? '';
        if (!$publisher || $_SERVER['REQUEST_METHOD'] !== 'GET' ||
            !is_string($token) || !preg_match('/\A[a-f0-9]{32}\z/', $token)) {
            http_response_code(404);
            exit;
        }
        $upload = $_SESSION[ini_get('session.upload_progress.prefix') . $token] ?? null;
        session_write_close();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($upload ? [
            'total' => (int) $upload['content_length'],
            'uploaded' => (int) $upload['bytes_processed'],
            'done' => (bool) $upload['done'],
        ] : null);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (in_array($page, ['contact', 'chat', 'messages'], true)) refuseOversizedTicket();
        if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $limit = ini_get('post_max_size');
            throw new DomainException("PHP فرم را دریافت نکرد. اگر اندازهٔ درخواست از post_max_size ($limit) بیشتر است، این مقدار را افزایش دهید.");
        }
        if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
            throw new DomainException('فرم منقضی شده است. دوباره تلاش کنید.');
        }
        $action = $_POST['action'] ?? '';
        $target = (int) ($_POST['id'] ?? 0);
        // A form that creates something is saved once: the same form sent again (a double click while the server
        // was busy, a resend) opens the page it came from instead of making a second license, lesson or course.
        // PHP holds the session while a request runs, so a second click waits here until the first has finished.
        $once = is_string($_POST['once'] ?? null) && preg_match('/^[0-9a-f]{24}$/', $_POST['once']) ? $_POST['once'] : '';
        $creates = ($target === 0 && in_array($action, ['license', 'lesson', 'chapter', 'course', 'mini_create', 'mini_announce'], true)) ||
            in_array($action, ['batch_confirm', 'course_grant', 'chat_send', 'chat_answer'], true);
        if ($creates && $once !== '') {
            $sent = $_SESSION['sent_forms'] ?? [];
            if (in_array($once, $sent, true)) {
                if ($action === 'license') go('licenses');
                if ($page === 'chat' || $page === 'messages') { // these forms are sent to their own address
                    header('Location: ?' . $_SERVER['QUERY_STRING'], true, 303);
                    exit;
                }
                $back = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''));
                $backHost = ($back['host'] ?? '') . (isset($back['port']) ? ':' . $back['port'] : '');
                header('Location: ' . ($backHost === ($_SERVER['HTTP_HOST'] ?? '') && isset($back['query']) ? '?' . $back['query'] : '?page=dashboard'), true, 303);
                exit;
            }
            $_SESSION['sent_forms'] = array_slice([...$sent, $once], -100);
            $sentForm = $once;
        }
        if ($action === 'activate') {
            activate(field('key', 200));
            go('watch');
        }
        if ($action === 'exam_start' || $action === 'exam_submit') {
            $action === 'exam_start' ? startExam($target, browserHash())
                : submitExam($target, browserHash(), (int) ($_POST['attempt'] ?? 0), is_array($_POST['answer'] ?? null) ? $_POST['answer'] : []);
            header('Location: ?page=watch&id=' . $target . '#lesson', true, 303);
            exit;
        }
        if ($action === 'watch_ping') {
            session_write_close();
            $media = playback($target);
            $seconds = max(0, min(65, (int) ($_POST['seconds'] ?? 0)));
            $plays = empty($_POST['start']) ? 0 : 1;
            if ($media && $media['grant_license_id'] && ($seconds || $plays)) {
                query('INSERT INTO lesson_views (license_id,lesson_id,day,platform,plays,seconds) VALUES (?,?,CURDATE(),?,?,?)
                    ON DUPLICATE KEY UPDATE plays=plays+VALUES(plays),seconds=seconds+VALUES(seconds)',
                    [(int) $media['grant_license_id'], $target, viewerPlatform(), $plays, $seconds]);
            }
            http_response_code(204);
            exit;
        }
        if ($action === 'question_seen') {
            session_write_close();
            markAnswersSeen($target, browserHash());
            http_response_code(204);
            exit;
        }
        if ($action === 'question_ask') {
            // The page script sends this in the background, so the video keeps playing; without it, the page opens again.
            $inPage = ($_SERVER['HTTP_X_VIDERO_QUESTION'] ?? '') === '1';
            try {
                askQuestion($target, browserHash());
            } catch (DomainException $exception) {
                if (!$inPage) throw $exception;
                // Status 200 on purpose: IIS replaces an error status's body with its own HTML page.
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => $exception->getMessage()], JSON_THROW_ON_ERROR);
                exit;
            }
            if ($inPage) {
                ob_start();
                questionsList(lessonQuestions($target, browserHash()));
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['list' => ob_get_clean()], JSON_THROW_ON_ERROR);
                exit;
            }
            header('Location: ?page=watch&id=' . $target . '&asked=1#lesson', true, 303);
            exit;
        }
        if ($page === 'chat' && $action === 'chat_send') {
            $course = max(0, (int) ($_GET['course'] ?? 0));
            sendToTeacher($config, $course, browserHash());
            $_SESSION['chat_notice'] = 'پیامتان رسید. جواب مدرس همین‌جا نمایش داده می‌شود.';
            header('Location: ?page=chat&course=' . $course . ($id ? '&id=' . $id : ''), true, 303);
            exit;
        }
        if ($action === 'announcement_seen' || $action === 'announcement_opened') {
            session_write_close();
            markAnnouncement(browserHash(), $target, $action === 'announcement_opened');
            http_response_code(204);
            exit;
        }
        if (in_array($action, ['otp_request', 'otp_resend', 'otp_verify', 'otp_restart'], true) &&
            in_array($page, ['login', 'signup'], true)) {
            if ($page === 'signup' && !$signup) {
                go('login');
            }
            if ($action === 'otp_restart') {
                unset($_SESSION['publisher_otp']);
                go($page);
            }
            $settings = smsSettings();
            $pending = $_SESSION['publisher_otp'] ?? null;
            if ($action === 'otp_request') {
                $mobile = normalizeMobile(field('mobile', 32));
                $name = $page === 'signup' ? field('name', 120) : null;
                if ($page === 'login' && !row('SELECT id FROM publishers WHERE mobile=?', [$mobile])) {
                    throw new DomainException(PUBLISHER_UNKNOWN);
                }
                requestPublisherOtp($mobile, $name, $page, $settings);
                go($page);
            }
            if (!$pending || $pending['page'] !== $page) {
                throw new DomainException('ابتدا کد تأیید را درخواست کنید.');
            }
            if ($action === 'otp_resend') {
                requestPublisherOtp($pending['mobile'], $pending['name'], $page, $settings, true);
                go($page);
            }
            confirmPublisherOtp($pending, $settings);
            unset($_SESSION['publisher_otp']);
            $account = row('SELECT id,blocked FROM publishers WHERE mobile=?', [$pending['mobile']]);
            if (!$account && $page === 'signup') {
                query('INSERT INTO publishers (name,mobile,created_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE mobile=mobile',
                    [$pending['name'], $pending['mobile'], time()]);
                $account = row('SELECT id,blocked FROM publishers WHERE mobile=?', [$pending['mobile']]);
            }
            if (!$account) {
                throw new DomainException('برای این شماره حساب مدرس پیدا نشد.');
            }
            if ($account['blocked']) {
                throw new DomainException('این حساب مدرس غیرفعال شده است. با پشتیبانی ویدرو تماس بگیرید.');
            }
            rememberPublisher((int) $account['id'], $config);
            try { // the login history must never block a login
                query('INSERT INTO publisher_login_log (publisher_id,ip,user_agent) VALUES (?,?,?)',
                    [(int) $account['id'], substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), textStart((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 255)]);
            } catch (Throwable) {
                // ignored on purpose: on IIS, writing to the error log turns the response into a 500
            }
            go('dashboard');
        }
        if ($page === 'contact' && is_string($action) && str_starts_with($action, 'contact_')) {
            contactAction($config, $publisher, $action, $target);
        }
        if (!$publisher) {
            go('login');
        }
        if ($action === 'logout') {
            forgetPublisher($config);
            go($playerHost ? 'watch' : 'home');
        }
        if ($action === 'logout_others') {
            query('DELETE FROM publisher_logins WHERE publisher_id=? AND token_hash<>?',
                [$publisher, hash('sha256', accessToken($_COOKIE['xp_publisher'] ?? null))]);
            $_SESSION['flash'] = 'از همهٔ دستگاه‌های دیگر خارج شدید.';
            go('dashboard');
        }
        if ($page === 'publisher-api' && in_array($action, ['rotate_api_key', 'revoke_api_key'], true)) {
            $token = $action === 'rotate_api_key' ? 'xpa_' . bin2hex(random_bytes(32)) : null;
            if ($token === null) {
                query('DELETE FROM publisher_api_keys WHERE publisher_id=?', [$publisher]);
            } else {
                query('INSERT INTO publisher_api_keys (publisher_id,token_hash,prefix) VALUES (?,?,?)
                    ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),prefix=VALUES(prefix),created_at=CURRENT_TIMESTAMP',
                    [$publisher, hash('sha256', $token), substr($token, 0, 12)]);
            }
            $_SESSION['new_api_key'] = $token;
            go('publisher-api');
        }
        if ($page === 'wallet' && $action === 'wallet_charge') {
            requireTerms($publisher);
            $amount = preg_replace('/[^0-9]/', '', strtr(field('amount', 60), array_combine(
                ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
                [...range(0, 9), ...range(0, 9)])));
            header('Location: ' . startWalletPayment($config, $publisher, strlen($amount) > 12 ? 0 : (int) $amount), true, 303);
            exit;
        }
        if ($page === 'dashboard' && $action === 'trial_start') {
            requireTerms($publisher);
            startTrial($publisher);
            $_SESSION['flash'] = 'شروع رایگان فعال شد. اولین دوره‌تان را بسازید و ویدئوهایش را آپلود کنید.';
            go('dashboard');
        }
        if ($page === 'plan' && $action === 'wallet_plan') {
            $_SESSION['wallet_notice'] = ['success', buyPlan($publisher, (int) ($_POST['plan'] ?? 0), (int) ($_POST['months'] ?? 0), isset($_POST['auto_renew']))];
            go('plan');
        }
        if ($page === 'plan' && $action === 'wallet_auto_renew') {
            query('UPDATE wallets SET auto_renew=? WHERE publisher_id=?', [isset($_POST['auto_renew']) ? 1 : 0, $publisher]);
            $_SESSION['wallet_notice'] = ['success', isset($_POST['auto_renew']) ? 'تمدید خودکار روشن شد.' : 'تمدید خودکار خاموش شد.'];
            go('plan');
        }
        if ($action === 'copy_license') {
            if (($_SERVER['HTTP_X_VIDERO_COPY'] ?? '') !== '1') {
                // Pressed without the page script (not loaded yet, or not at all): the same list again, with the key above it.
                $_SESSION['new_key'] = copyLicense($publisher, $target, false);
                $_SESSION['copied_license'] = row('SELECT label FROM licenses WHERE id=? AND publisher_id=?', [$target, $publisher])['label'];
                $back = array_filter(array_intersect_key($_GET, ['q' => 1, 'course' => 1, 'state' => 1]), 'is_string');
                header('Location: ?' . http_build_query(['page' => 'licenses'] + $back), true, 303);
                exit;
            }
            header('Content-Type: application/json; charset=utf-8');
            try {
                echo json_encode(['key' => copyLicense($publisher, $target, isset($_POST['replace_legacy']))], JSON_THROW_ON_ERROR);
            } catch (DomainException $exception) {
                // Status 200 on purpose: IIS replaces an error status's body with its own HTML page.
                echo json_encode(['error' => $exception->getMessage()], JSON_THROW_ON_ERROR);
            }
            exit;
        }
        if ($action === 'course_grant_preview') {
            header('Content-Type: application/json; charset=utf-8');
            try {
                $targets = courseGrantTargets($publisher, $target, $_POST);
                $cost = ($_POST['access'] ?? '') !== 'full' || wallet($publisher)['exempt'] ? 0
                    : count(courseGrantDue($target, $targets['add'])) * (LICENSE_COURSE_FEE + courseSizeFee($target));
                echo json_encode(['add' => count($targets['add']), 'already' => $targets['already'],
                    'cost' => $cost > 0 ? toman($cost) : ''], JSON_THROW_ON_ERROR);
            } catch (DomainException $exception) {
                // Status 200 on purpose: IIS replaces an error status's body with its own HTML page.
                echo json_encode(['error' => $exception->getMessage()], JSON_THROW_ON_ERROR);
            }
            exit;
        }
        if ($action === 'course_grant') {
            $added = grantCourseToLicenses($publisher, $target, $_POST);
            $_SESSION['course_grant_notice'] = $added
                ? 'این دوره به ' . fa($added) . ' لایسنس اضافه شد.' . (($_POST['access'] ?? '') === 'full' ? '' : ' خریدارها این دوره را با قفل و پیام شما می‌بینند؛ دسترسی به آن ندارند.')
                : 'لایسنس تازه‌ای پیدا نشد؛ همهٔ لایسنس‌های این گروه از قبل این دوره را داشتند.';
            backToCourse($target);
        }
        if ($action === 'delete_content') {
            $type = field('type', 10);
            if (!in_array($type, ['course', 'chapter', 'lesson'], true)) {
                throw new DomainException('نوع محتوا معتبر نیست.');
            }
            if ($type === 'course') {
                // Deleting a course also cuts every license's access to it: ask for its exact title first.
                $title = (string) query('SELECT title FROM courses WHERE id=? AND publisher_id=?', [$target, $publisher])->fetchColumn();
                if ($title === '' || trim((string) ($_POST['confirm_title'] ?? '')) !== trim($title)) {
                    throw new DomainException('برای حذف دوره، نام آن را دقیقاً همان‌طور که نوشته شده وارد کنید.');
                }
            }
            $pictures = $type === 'course' ? chatPictures('course', $target) : [];
            deleteContent($type, $target, $publisher, $config);
            removeTicketImages($config, $pictures);
            if ($type === 'course') {
                removeCover($config, $target);
            }
            backToCourse($type === 'course' ? 0 : (int) ($_POST['return_course'] ?? 0));
        }
        if ($action === 'course') {
            $values = [field('title'), field('description', 12000, false), field('contact', 2000, false), field('support', 2000, false)];
            $cover = uploadedCover();
            if ($target) {
                owned('course', $target, $publisher);
                query('UPDATE courses SET title=?,description=?,contact=?,support=? WHERE id=?', [...$values, $target]);
                if (!$cover && ($_POST['remove_cover'] ?? '') === '1') {
                    removeCover($config, $target);
                }
            } else {
                query('INSERT INTO courses (title,description,contact,support,publisher_id) VALUES (?,?,?,?,?)', [...$values, $publisher]);
                $target = (int) $db->lastInsertId();
            }
            saveChatField($target);
            if ($cover) {
                storeCover($config, $target, $cover);
            }
            backToCourse($target);
        }
        if ($action === 'announce_send' || $action === 'announce_choose') {
            $sent = sendAnnouncement($publisher, $target, (int) ($_POST['mini'] ?? 0), isset($_POST['outline']), $action === 'announce_send');
            $_SESSION['course_grant_notice'] = $action === 'announce_choose' ? 'تغییرات اعلان ذخیره شد.'
                : ($sent ? 'اعلان برای ' . fa($sent) . ' لایسنس ارسال شد. هر مخاطب با ورود بعدی آن را می‌بیند.' : 'لایسنس جدیدی نبود؛ اعلان قبلاً برای همه ارسال شده است.');
            backToCourse($target);
        }
        if ($action === 'announce_stop' || $action === 'announce_start') {
            owned('course', $target, $publisher);
            query('UPDATE course_announcements SET active=? WHERE course_id=?', [$action === 'announce_start' ? 1 : 0, $target]);
            $_SESSION['course_grant_notice'] = $action === 'announce_start'
                ? 'اعلان دوباره روشن شد. کسی که قبلاً آن را دیده، دوباره پنجره‌اش را نمی‌بیند.' : 'اعلان متوقف شد و دیگر به کسی نشان داده نمی‌شود.';
            backToCourse($target);
        }
        if ($action === 'mini_create' || $action === 'mini_announce') {
            // mini_announce: a second mini course, only for the course's announcement. It starts with the first one's outline and button.
            $course = (int) ($_POST['course'] ?? 0);
            $forAnnouncement = $action === 'mini_announce' ? 1 : 0;
            requirePlan($publisher, true);
            transaction(function () use ($course, $publisher, $forAnnouncement) {
                $owner = row('SELECT * FROM courses WHERE id=? AND publisher_id=? FOR UPDATE', [$course, $publisher]);
                if (!$owner) {
                    throw new DomainException('دوره یافت نشد.');
                }
                if (!row('SELECT id FROM chapters WHERE course_id=? AND free_token IS NOT NULL AND free_announce=?', [$course, $forAnnouncement])) {
                    $first = row('SELECT * FROM chapters WHERE course_id=? AND free_token IS NOT NULL', [$course]);
                    query('INSERT INTO chapters (course_id,title,position,free_token,free_announce,free_listed,free_outline,free_button_label,free_button_url)
                        VALUES (?,?,0,?,?,?,?,?,?)', [$course, textStart('مینی‌دورهٔ ' . $owner['title'], 180), newMiniToken(), $forAnnouncement, 1 - $forAnnouncement,
                        $first['free_outline'] ?? null, $first['free_button_label'] ?? null, $first['free_button_url'] ?? null]);
                }
            });
            header("Location: ?page=courses&course=$course#" . ($forAnnouncement ? 'mini-announce' : 'mini-course'), true, 303);
            exit;
        }
        if ($action === 'mini_outline') {
            $chapter = owned('chapter', $target, $publisher);
            if ($chapter['free_token'] === null) {
                throw new DomainException('مینی‌دوره یافت نشد.');
            }
            $titles = $_POST['outline_title'] ?? [];
            $lists = $_POST['outline_items'] ?? [];
            if (!is_array($titles) || !is_array($lists)) {
                throw new DomainException('فیلدهای فرم را بررسی کنید.');
            }
            $outline = [];
            foreach (array_values($titles) as $index => $sectionTitle) {
                $sectionTitle = is_string($sectionTitle) ? trim($sectionTitle) : '';
                $list = $lists[$index] ?? '';
                $items = array_values(array_filter(array_map('trim', preg_split('/\R/u', is_string($list) ? $list : '') ?: []), 'strlen'));
                if ($sectionTitle === '' && !$items) {
                    continue;
                }
                if ($sectionTitle === '') {
                    throw new DomainException('برای هر فصل سرفصل‌ها یک عنوان بنویسید.');
                }
                if (count($items) > MINI_OUTLINE_ITEMS || preg_match_all('/./us', $sectionTitle) > 180) {
                    throw new DomainException('عنوان یا تعداد قسمت‌های یکی از فصل‌ها بیش از حد مجاز است.');
                }
                foreach ($items as $item) {
                    if (preg_match_all('/./us', $item) > 180) {
                        throw new DomainException('عنوان هر قسمت در سرفصل‌ها حداکثر ۱۸۰ حرف است.');
                    }
                }
                $outline[] = ['title' => $sectionTitle, 'items' => $items];
            }
            if (count($outline) > MINI_OUTLINE_SECTIONS) {
                throw new DomainException('سرفصل‌ها حداکثر ۶۰ فصل دارند.');
            }
            query('UPDATE chapters SET free_outline=? WHERE id=?',
                [$outline ? json_encode($outline, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null, $target]);
            header('Location: ?page=courses&course=' . (int) $chapter['course_id'] . (empty($chapter['free_announce']) ? '#mini-course' : '#mini-announce'), true, 303);
            exit;
        }
        if ($action === 'mini_settings' || $action === 'mini_relink') {
            $chapter = owned('chapter', $target, $publisher);
            if ($chapter['free_token'] === null) {
                throw new DomainException('مینی‌دوره یافت نشد.');
            }
            if ($action === 'mini_relink') {
                query('UPDATE chapters SET free_token=? WHERE id=?', [newMiniToken(), $target]);
            } else {
                $title = field('title');
                $label = $url = null;
                if (($_POST['button'] ?? '') === '1') {
                    $label = field('button_label', 60);
                    $url = webUrl(field('button_url', 2000));
                }
                query('UPDATE chapters SET title=?,free_button_label=?,free_button_url=?,free_listed=? WHERE id=?',
                    [$title, $label, $url, isset($_POST['listed']) ? 1 : 0, $target]);
            }
            header('Location: ?page=courses&course=' . (int) $chapter['course_id'] . (empty($chapter['free_announce']) ? '#mini-course' : '#mini-announce'), true, 303);
            exit;
        }
        if ($action === 'reorder') {
            // Drag-and-drop order of the chapters of a course, or of the lessons of a chapter.
            $ids = array_map('intval', explode(',', (string) ($_POST['order'] ?? '')));
            $parent = owned($target ? 'chapter' : 'course', $target ?: (int) ($_POST['course'] ?? 0), $publisher);
            $current = $target
                ? query('SELECT id FROM lessons WHERE chapter_id=?', [$target])->fetchAll(PDO::FETCH_COLUMN)
                : query('SELECT id FROM chapters WHERE course_id=? AND free_token IS NULL', [$parent['id']])->fetchAll(PDO::FETCH_COLUMN);
            $sorted = $ids;
            sort($sorted);
            $current = array_map('intval', $current);
            sort($current);
            if ($sorted !== $current) {
                throw new DomainException('فهرست تغییر کرده است. صفحه را تازه کنید و دوباره جابه‌جا کنید.');
            }
            transaction(function () use ($ids, $target) {
                foreach ($ids as $index => $item) {
                    query($target ? 'UPDATE lessons SET position=? WHERE id=?' : 'UPDATE chapters SET position=? WHERE id=?', [$index + 1, $item]);
                }
            });
            backToCourse((int) ($_POST['return_course'] ?? 0));
        }
        if ($action === 'move_lessons') {
            // Drag-and-drop of the lessons of a whole course: their order, and the chapter each one sits in.
            // order is "chapter:lesson,lesson|chapter:|chapter:lesson" and must name every paid chapter and lesson once.
            $course = owned('course', (int) ($_POST['course'] ?? 0), $publisher);
            $chapters = array_map('intval', query('SELECT id FROM chapters WHERE course_id=? AND free_token IS NULL', [$course['id']])
                ->fetchAll(PDO::FETCH_COLUMN));
            $current = array_map('intval', query('SELECT l.id,l.chapter_id FROM lessons l JOIN chapters h ON h.id=l.chapter_id
                WHERE h.course_id=? AND h.free_token IS NULL', [$course['id']])->fetchAll(PDO::FETCH_KEY_PAIR));
            $placed = [];
            $seen = [];
            foreach (explode('|', (string) ($_POST['order'] ?? '')) as $part) {
                if (!preg_match('/\A(\d+):((?:\d+(?:,\d+)*)?)\z/', $part, $match) || isset($seen[(int) $match[1]])) {
                    $placed = null;
                    break;
                }
                $seen[(int) $match[1]] = true;
                foreach ($match[2] === '' ? [] : explode(',', $match[2]) as $index => $lesson) {
                    if (isset($placed[(int) $lesson])) { $placed = null; break 2; }
                    $placed[(int) $lesson] = [(int) $match[1], $index + 1];
                }
            }
            $seenIds = array_keys($seen);
            sort($seenIds);
            sort($chapters);
            $placedIds = array_keys($placed ?? []);
            sort($placedIds);
            $currentIds = array_keys($current);
            sort($currentIds);
            if ($placed === null || $seenIds !== $chapters || $placedIds !== $currentIds) {
                throw new DomainException('فهرست تغییر کرده است. صفحه را تازه کنید و دوباره جابه‌جا کنید.');
            }
            transaction(function () use ($placed, $current) {
                $moved = [];
                foreach ($placed as $lesson => [$chapter, $position]) {
                    query('UPDATE lessons SET chapter_id=?,position=? WHERE id=?', [$chapter, $position, $lesson]);
                    if ($current[$lesson] !== $chapter) $moved[] = $lesson;
                }
                lessonsLeftChapter($moved);
            });
            backToCourse((int) $course['id']);
        }
        if ($action === 'chapter') {
            $title = field('title');
            if ($target) {
                owned('chapter', $target, $publisher);
                query('UPDATE chapters SET title=? WHERE id=?', [$title, $target]);
            } else {
                $course = (int) ($_POST['course'] ?? 0);
                owned('course', $course, $publisher);
                query('INSERT INTO chapters (course_id,title,position) VALUES (?,?,(SELECT n FROM (SELECT COALESCE(MAX(position),0)+1 AS n FROM chapters WHERE course_id=?) t))',
                    [$course, $title, $course]);
            }
            backToCourse((int) ($_POST['return_course'] ?? 0));
        }
        if ($page === 'questions' && ($action === 'question_answer' || $action === 'question_delete')) {
            if ($action === 'question_answer') {
                $_SESSION['question_notice'] = saveAnswer($target, $publisher);
            } else {
                ownedQuestion($target, $publisher);
                query('DELETE FROM lesson_questions WHERE id=?', [$target]);
                $_SESSION['question_notice'] = 'سؤال حذف شد.';
            }
            header('Location: ?' . http_build_query(array_filter(['page' => 'questions', 'state' => ($_GET['state'] ?? '') === 'answered' ? 'answered' : '',
                'course' => (int) ($_GET['course'] ?? 0), 'p' => (int) ($_GET['p'] ?? 0)])), true, 303);
            exit;
        }
        if ($page === 'messages' && in_array($action, ['chat_answer', 'chat_done', 'chat_delete'], true)) {
            [$_SESSION['chat_notice'], $open] = teacherChatAction($config, $action, $target, $publisher);
            header('Location: ?page=messages' . ($open ? '&id=' . $open : ''), true, 303);
            exit;
        }
        if ($action === 'chapter_questions') {
            $on = ($_POST['on'] ?? '') === '1';
            $count = saveChapterQuestions($target, $publisher, $on);
            $_SESSION['course_grant_notice'] = 'سؤال و جواب برای ' . fa($count) . ' قسمت این فصل ' . ($on ? 'روشن شد.' : 'خاموش شد.');
            backToCourse((int) ($_POST['return_course'] ?? 0));
        }
        if ($action === 'upload_permit') {
            header('Content-Type: application/json; charset=utf-8');
            try {
                owned('chapter', (int) ($_POST['chapter'] ?? 0), $publisher);
                $size = (int) ($_POST['size'] ?? 0);
                if ($size < 1) throw new DomainException('فایل ویدئو خالی است.');
                requireStorage($publisher, $size);
                echo json_encode(hlsUploadPermit($config, $size), JSON_THROW_ON_ERROR);
            } catch (DomainException $exception) {
                // Status 200 on purpose: IIS replaces an error status's body with its own HTML page.
                echo json_encode(['error' => $exception->getMessage()], JSON_THROW_ON_ERROR);
            }
            exit;
        }
        if ($action === 'lesson') {
            $title = field('title');
            $description = field('description', 12000, false);
            $lesson = $target ? owned('lesson', $target, $publisher) : null;
            $replaceVideo = ($lesson['kind'] ?? '') === 'video' &&
                ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            $moveTo = $lesson ? (int) ($_POST['move_to'] ?? 0) : 0;
            if ($moveTo && $moveTo !== (int) $lesson['chapter_id']) {
                // The chapter picker of the edit form: the lesson goes to the end of the chosen chapter of the same course.
                $from = owned('chapter', (int) $lesson['chapter_id'], $publisher);
                $to = owned('chapter', $moveTo, $publisher);
                if ($from['free_token'] !== null || $to['free_token'] !== null || (int) $to['course_id'] !== (int) $from['course_id']) {
                    throw new DomainException('قسمت فقط بین فصل‌های همین دوره جابه‌جا می‌شود.');
                }
                transaction(function () use ($moveTo, $target) {
                    query('UPDATE lessons SET chapter_id=?,position=(SELECT n FROM (SELECT COALESCE(MAX(position),0)+1 AS n FROM lessons WHERE chapter_id=?) t) WHERE id=?',
                        [$moveTo, $moveTo, $target]);
                    lessonsLeftChapter([$target]);
                });
                $lesson['chapter_id'] = $moveTo;
            }
            if ($lesson && !$replaceVideo) {
                if ($lesson['kind'] === 'text') {
                    query('UPDATE lessons SET title=?,description=?,source=? WHERE id=?', [$title, $description, readLessonText(), $target]);
                } elseif ($lesson['kind'] === 'exam') {
                    query('UPDATE lessons SET title=?,description=?,source=? WHERE id=?', [$title, $description, readExam($config, $lesson['source']), $target]);
                } else {
                    query('UPDATE lessons SET title=?,description=? WHERE id=?', [$title, $description, $target]);
                }
                saveLessonQuestions($target, $lesson['kind'], owned('chapter', (int) $lesson['chapter_id'], $publisher)['free_token'] !== null);
            } else {
                $chapter = $replaceVideo ? (int) $lesson['chapter_id'] : (int) ($_POST['chapter'] ?? 0);
                $parent = owned('chapter', $chapter, $publisher);
                if (!$replaceVideo && $parent['free_token'] !== null &&
                    (int) query('SELECT COUNT(*) FROM lessons WHERE chapter_id=?', [$chapter])->fetchColumn() >= MINI_LESSON_LIMIT) {
                    throw new DomainException('مینی‌دوره حداکثر ۳ قسمت دارد. برای قسمت تازه، اول یکی از قسمت‌ها را حذف کنید.');
                }
                $kind = $replaceVideo ? 'upload' : ($_POST['kind'] ?? '');
                $upload = $_FILES['video']['tmp_name'] ?? '';
                $duration = $kind === 'upload' && is_string($upload) && is_uploaded_file($upload) ? mp4Duration($upload) : null;
                $source = null;
                $direct = $kind === 'upload' ? hlsUploadedAsset($config) : null;
                $size = $direct !== null ? hlsPermitSize() : ($duration !== null ? (int) filesize($upload) : 0);
                if ($kind === 'upload') requireStorage($publisher, $size);
                if ($direct !== null) {
                    $duration = hlsFinishUpload($config, $direct);
                    $source = 'hls:' . $direct;
                }
                $checkMini = function () use ($kind, $parent, $duration, $chapter, $replaceVideo, $target): void {
                    if ($kind !== 'upload' || $parent['free_token'] === null) return;
                    if ($duration === null) {
                        throw new DomainException('مدت این ویدئو خوانده نشد. ویدئو را با Videro Optimizer خروجی بگیرید و دوباره آپلود کنید.');
                    }
                    $used = (int) query('SELECT COALESCE(SUM(duration_seconds),0) FROM lessons WHERE chapter_id=? AND id<>?',
                        [$chapter, $replaceVideo ? $target : 0])->fetchColumn();
                    if ($used + $duration > MINI_MAX_SECONDS + 59) { // up to a minute of slack, since lengths are shown in whole minutes
                        throw new DomainException('مجموع ویدئوهای مینی‌دوره حداکثر ۶۰ دقیقه است. این ویدئو ' . faMinutes($duration) .
                            ' دقیقه است و فقط ' . faMinutes(MINI_MAX_SECONDS - $used, false) . ' دقیقه جا مانده.');
                    }
                };
                // A new lesson goes to the end of its chapter; the publisher reorders by dragging.
                $position = (int) query('SELECT COALESCE(MAX(position),0)+1 FROM lessons WHERE chapter_id=?', [$chapter])->fetchColumn();
                $create = function () use ($chapter, $parent, $title, $description, $position, $kind, $config, &$source, $db, $replaceVideo, $target): int {
                    $source = match ($kind) {
                        'upload' => $source ?? uploadVideo($config, $source),
                        'link' => webUrl(field('source', 2000)),
                        'video' => throw new DomainException('برای پخش محافظت‌شده، ویدئو را آپلود کنید.'),
                        'text' => readLessonText(),
                        'exam' => $parent['free_token'] === null ? readExam($config)
                            : throw new DomainException('مینی‌دوره آزمون ندارد؛ آزمون را در فصل‌های دوره بسازید.'),
                        default => throw new DomainException('نوع محتوا را انتخاب کنید.'),
                    };
                    if ($replaceVideo) {
                        $updated = query("UPDATE lessons SET title=?,description=?,kind='upload',source=?,video_status=?
                            WHERE id=? AND chapter_id=? AND kind='video'",
                            [$title, $description, $source, hlsAsset($source) ? 'processing' : null, $target, $chapter]);
                        if ($updated->rowCount() !== 1) throw new DomainException('جلسه تغییر کرده است. صفحه را تازه کنید.');
                        return $target;
                    }
                    if ($kind === 'upload' && hlsAsset($source)) {
                        query("INSERT INTO lessons (chapter_id,title,description,position,kind,source,video_status) VALUES (?,?,?,?,?,?,'processing')",
                            [$chapter, $title, $description, $position, $kind, $source]);
                    } else {
                        query('INSERT INTO lessons (chapter_id,title,description,position,kind,source) VALUES (?,?,?,?,?,?)',
                            [$chapter, $title, $description, $position, $kind, $source]);
                    }
                    return (int) $db->lastInsertId();
                };
                try {
                    $checkMini();
                    $lessonId = $create();
                } catch (Throwable $exception) {
                    if ($kind === 'upload' && $source !== null) {
                        if ($asset = hlsAsset($source)) {
                            try {
                                queueHlsDeletion($asset);
                                finishHlsDeletion($config, $asset);
                            } catch (Throwable $cleanupError) {
                                error_log('Videro HLS cleanup failed for ' . $asset);
                                try {
                                    hlsRequest($config, 'DELETE', $asset);
                                } catch (DomainException $remoteError) {
                                    error_log('Videro HLS remote deletion failed for ' . $asset);
                                }
                            }
                        } else {
                            removeVideo($source, $config);
                        }
                    }
                    throw $exception;
                }
                saveLessonQuestions($lessonId, (string) $kind, $parent['free_token'] !== null);
                if ($kind === 'upload' && $duration !== null) {
                    query('UPDATE lessons SET duration_seconds=? WHERE id=?', [$duration, $lessonId]);
                }
                if ($size > 0) {
                    query('UPDATE lessons SET size_bytes=? WHERE id=?', [$size, $lessonId]);
                }
                if ($kind === 'upload') {
                    $_SESSION['upload_result'] = [
                        'chapter' => $chapter, 'lesson' => $lessonId,
                        'processing' => hlsAsset($source) !== null,
                    ];
                    $returnCourse = (int) ($_POST['return_course'] ?? 0);
                    $next = "?page=courses&course=$returnCourse&chapter=$chapter&lesson=$lessonId#upload-result";
                    if (($_SERVER['HTTP_X_VIDERO_UPLOAD'] ?? '') === '1') {
                        // The upload page script opens the next page itself (see ui.js), so the result notice is kept for it.
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['next' => $next], JSON_THROW_ON_ERROR);
                        exit;
                    }
                    header("Location: $next", true, 303);
                    exit;
                }
            }
            backToCourse((int) ($_POST['return_course'] ?? 0));
        }
        if ($action === 'license') {
            if (($_POST['complete'] ?? '') !== '1') {
                throw new DomainException('فرم کامل دریافت نشد. محدودیت max_input_vars را در PHP بررسی کنید.');
            }
            $input = licenseForm();
            $opened = array_filter($input['courses'], static fn(array $grant): bool => !onlyLocked($grant) || in_array('play', $grant['lesson_states'] ?? [], true));
            if (!$target && !$opened) {
                throw new DomainException('حداقل یک دوره را برای خریدار باز کنید. دوره‌های «فقط نمایش» قفل‌اند و خریدار با آن‌ها چیزی نمی‌بیند.');
            }
            $licenseResult = transaction(function () use ($publisher, $target, $input): array {
                $settings = null;
                if (isset($_POST['license_options'])) {
                    row('SELECT id FROM publishers WHERE id=? FOR UPDATE', [$publisher]);
                    $previous = $target ? row('SELECT o.tag FROM license_options o JOIN licenses n ON n.id=o.license_id
                        WHERE n.id=? AND n.publisher_id=?', [$target, $publisher]) : null;
                    $settings = readLicenseOptions($previous['tag'] ?? '', $target && licenseMarkTexts($target));
                }
                $result = writeLicense($publisher, $target, $input, true);
                if ($settings !== null) saveLicenseOptions($publisher, $result['id'], $settings);
                settleLicense($publisher, (int) $result['id']);
                return $result;
            });
            if ($licenseResult['key'] !== null) {
                $_SESSION['new_key'] = $licenseResult['key'];
            }
            go('licenses');
        }
        if ($page === 'licenses' && $action === 'license_defaults') {
            saveLicenseDefaults($publisher);
            $_SESSION['licenses_notice'] = 'تنظیمات پیش‌فرض ذخیره شد. از این به بعد هر لایسنس تازه با همین تنظیمات ساخته می‌شود.';
            go('licenses');
        }
        if ($page === 'license-bulk') {
            $batch = $_SESSION['batch'] ?? null;
            if (($batch['publisher'] ?? 0) !== $publisher) $batch = null;
            if ($action === 'batch_reset') {
                unset($_SESSION['batch']);
                go('license-bulk');
            }
            if ($action === 'batch_start') {
                $_SESSION['batch'] = batchStart($publisher, $_POST['courses'] ?? null, $_FILES['workbook'] ?? []);
                go('license-bulk');
            }
            if ($action === 'batch_issue' && !$batch && preg_match('/\A[a-f0-9]{48}\z/', $token = field('batch', 48)) &&
                row('SELECT 1 FROM license_batch_issues WHERE publisher_id=? AND token=?', [$publisher, $token])) {
                go('license-bulk&batch=' . $token); // sent twice: the first one issued it
            }
            if (!$batch) throw new DomainException('فایل اکسل را دوباره انتخاب کنید.');
            if ($action === 'batch_answer') $_SESSION['batch'] = batchAnswer($batch);
            if ($action === 'batch_fix') $_SESSION['batch'] = batchFix($batch);
            if ($action === 'batch_issue') {
                if (!$batch['ready'] || !hash_equals($batch['token'], field('batch', 48))) throw new DomainException('این صفحه قدیمی است. فایل اکسل را دوباره بررسی کنید.');
                $token = issueBatch($publisher, $batch, (int) field('total', 20));
                unset($_SESSION['batch']);
                go('license-bulk&batch=' . $token);
            }
            if (in_array($action, ['batch_answer', 'batch_fix'], true)) go('license-bulk');
        }
        throw new DomainException('درخواست ناشناخته است.');
    }

    if ($page === 'hls-session' || $page === 'hls-status') {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $free = freeTokenParam();
            $media = $page === 'hls-status' && $publisher ? owned('lesson', $id, $publisher)
                : ($free !== '' ? freePlayback($id, $free) : playback($id));
            $asset = $media && $media['kind'] === 'upload' ? hlsAsset($media['source']) : null;
            if ($asset === null) {
                http_response_code(404);
                exit;
            }
            session_write_close();
            $state = hlsRequest($config, 'GET', $asset)['state'] ?? '';
            if (!in_array($state, ['ready', 'processing', 'failed'], true)) {
                throw new DomainException('وضعیت پردازش ویدئو در دسترس نیست.');
            }
            if ($state !== $media['video_status']) {
                query('UPDATE lessons SET video_status=? WHERE id=? AND source=?', [$state, $id, $media['source']]);
            }
            $result = ['state' => $state];
            if ($state === 'ready' && $page === 'hls-session') {
                $result += hlsPlaybackSession($config, $asset, isset($media['test_expires_at']) ? (int) $media['test_expires_at'] : null);
            }
            echo json_encode($result, JSON_THROW_ON_ERROR);
        } catch (DomainException $exception) {
            http_response_code(503);
            echo json_encode(['error' => $exception->getMessage()], JSON_THROW_ON_ERROR);
        }
        exit;
    }

    if ($page === 'media') {
        $free = freeTokenParam();
        $media = $free !== '' ? freePlayback($id, $free) : playback($id);
        if (!$media || !in_array($media['kind'], ['upload', 'link'], true)) {
            http_response_code(404);
            exit;
        }
        if ($media['kind'] === 'upload') {
            header('Cross-Origin-Resource-Policy: same-origin');
            if (hlsAsset($media['source'])) {
                http_response_code(404);
                exit;
            }
            if (str_starts_with($media['source'], 'ftps:')) {
                try {
                    streamFtpsVideo(substr($media['source'], 5), $config);
                } catch (DomainException $exception) {
                    error_log('Videro FTPS playback unavailable: ' . $exception->getMessage());
                    http_response_code(502);
                    exit;
                }
            }
            streamVideo($config['storage'] . '/' . $media['source']);
        }
        header('Location: ' . $media['source'], true, 302);
        exit;
    }
} catch (DomainException $exception) {
    $error = $exception->getMessage();
    // The form was not saved: the same form may be sent again once it's corrected.
    if (isset($sentForm)) $_SESSION['sent_forms'] = array_values(array_diff($_SESSION['sent_forms'] ?? [], [$sentForm]));
    $walletShortage = $exception instanceof WalletException ? $exception->shortage : null;
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    if (isset($sentForm)) $_SESSION['sent_forms'] = array_values(array_diff($_SESSION['sent_forms'] ?? [], [$sentForm]));
    http_response_code(databaseUpgradeError() ? 200 : 503); // IIS hides the body of an error status, and with it the code to report
    $page = 'setup';
}

if (in_array($page, ['dashboard', 'courses', 'licenses', 'license', 'publisher-api', 'license-test', 'license-bulk', 'wallet', 'plan', 'questions', 'messages'], true) && !$publisher) {
    go('login');
}
if ($page === 'watch' && browserHash() === '') {
    accessCookie('xp_browser', bin2hex(random_bytes(32)), time() + 400 * 86400, $config);
}
try {
    $publisherName = $publisher ? (string) query('SELECT name FROM publishers WHERE id=?', [$publisher])->fetchColumn() : '';
    if ($page === 'courses' || $page === 'license') {
        $courses = catalog($publisher);
    }
    if ($publisher && !in_array($page, ['home', 'watch', 'free', 'chat'], true)) {
        $wallet = wallet($publisher);
    }
    $questionsWaiting = $publisher && !in_array($page, ['home', 'watch', 'free', 'chat'], true) ? waitingQuestions($publisher) : 0;
    $chatsWaiting = $publisher && !in_array($page, ['home', 'watch', 'free', 'chat'], true) ? waitingChats($publisher) : 0;
    $contactUnread = $publisher && !in_array($page, ['home', 'watch', 'free', 'chat', 'contact'], true) ? unreadAnswers($publisher) : 0;
    if ($page === 'contact') {
        $contact = contactPage($publisher, $id);
        $contactUnread = $publisher ? unreadAnswers($publisher) : 0; // after the open one was marked as read
    }
    if ($page === 'chat') {
        $studentChat = studentChatPage(max(0, (int) ($_GET['course'] ?? 0)), browserHash());
        $hasCourses = true;
    }
    if ($page === 'messages') {
        $chats = teacherChatPage($publisher, $id);
    }
    if ($page === 'questions') {
        $questions = teacherQuestions($publisher);
        if (!$questions['rows'] && $questions['number'] > 1) { // the last one on this page was just answered
            $_GET['p'] = $questions['number'] - 1;
            $questions = teacherQuestions($publisher);
        }
        $questionNotice = (string) ($_SESSION['question_notice'] ?? '');
        unset($_SESSION['question_notice']);
    }
    if ($page === 'wallet' || $page === 'plan') {
        $walletNotice = $_SESSION['wallet_notice'] ?? null;
        unset($_SESSION['wallet_notice']);
        if ($page === 'wallet') settleOpenPayments($config, $publisher, 2);
        $wallet = wallet($publisher);
    }
    if (in_array($page, ['wallet', 'plan', 'dashboard'], true)) {
        $walletUsed = storageUsed($publisher);
    }
    if ($page === 'wallet') {
        $termsAccepted = termsAccepted($publisher);
        $entryPage = max(1, min(100000, (int) ($_GET['p'] ?? 1)));
        $walletEntries = query('SELECT * FROM wallet_entries WHERE publisher_id=? ORDER BY id DESC LIMIT 31 OFFSET ' . ($entryPage - 1) * 30, [$publisher])->fetchAll();
    }
    if ($page === 'dashboard') {
        $flash = (string) ($_SESSION['flash'] ?? '');
        unset($_SESSION['flash']);
        $stats = row('SELECT
            (SELECT COUNT(*) FROM courses WHERE publisher_id=?) AS courses,
            (SELECT COUNT(*) FROM lessons l JOIN chapters h ON h.id=l.chapter_id JOIN courses c ON c.id=h.course_id WHERE c.publisher_id=?) AS lessons,
            (SELECT COUNT(*) FROM licenses WHERE publisher_id=?) AS licenses,
            (SELECT COUNT(*) FROM licenses WHERE publisher_id=? AND enabled=1) AS active_licenses,
            (SELECT COUNT(*) FROM activations a JOIN licenses n ON n.id=a.license_id WHERE n.publisher_id=?) AS devices',
            array_fill(0, 5, $publisher));
        // 60 days of daily numbers: the last 30 are shown, the 30 before them give the change.
        $start = new DateTimeImmutable('today -59 days');
        $daily = [];
        for ($day = $start, $i = 0; $i < 60; $day = $day->modify('+1 day'), $i++) {
            $daily[$day->format('Y-m-d')] = ['licenses' => 0, 'activations' => 0, 'plays' => 0, 'seconds' => 0];
        }
        $from = $start->format('Y-m-d');
        foreach ([
            'licenses' => 'SELECT DATE(created_at) d, COUNT(*) v FROM licenses WHERE publisher_id=? AND created_at>=? GROUP BY d',
            'activations' => 'SELECT DATE(a.activated_at) d, COUNT(*) v FROM activations a JOIN licenses n ON n.id=a.license_id
                WHERE n.publisher_id=? AND a.activated_at>=? GROUP BY d',
            'plays' => 'SELECT v.day d, SUM(v.plays) v FROM lesson_views v JOIN licenses n ON n.id=v.license_id
                WHERE n.publisher_id=? AND v.day>=? GROUP BY d',
            'seconds' => 'SELECT v.day d, SUM(v.seconds) v FROM lesson_views v JOIN licenses n ON n.id=v.license_id
                WHERE n.publisher_id=? AND v.day>=? GROUP BY d',
        ] as $metric => $sql) {
            foreach (query($sql, [$publisher, $from])->fetchAll(PDO::FETCH_KEY_PAIR) as $date => $value) {
                if (isset($daily[$date])) $daily[$date][$metric] = (int) $value;
            }
        }
        $previous = array_slice($daily, 0, 30, true);
        $daily = array_slice($daily, 30, 30, true);
        $trend = ['days' => array_keys($daily)];
        $kpi = [];
        foreach (['licenses', 'activations', 'plays', 'seconds'] as $metric) {
            $trend[$metric] = array_column(array_values($daily), $metric);
            $kpi[$metric] = ['now' => array_sum($trend[$metric]), 'before' => array_sum(array_column($previous, $metric))];
        }
        $platforms = query('SELECT a.platform, COUNT(*) FROM activations a JOIN licenses n ON n.id=a.license_id
            WHERE n.publisher_id=? GROUP BY a.platform', [$publisher])->fetchAll(PDO::FETCH_KEY_PAIR);
        $platforms['web'] = (int) ($platforms['web'] ?? 0) + (int) ($platforms['legacy'] ?? 0);
        unset($platforms['legacy']);
        $topCourses = query('SELECT c.id,c.title,SUM(v.seconds) seconds,SUM(v.plays) plays FROM lesson_views v
            JOIN lessons l ON l.id=v.lesson_id JOIN chapters h ON h.id=l.chapter_id JOIN courses c ON c.id=h.course_id
            WHERE c.publisher_id=? AND v.day>=CURDATE()-INTERVAL 29 DAY GROUP BY c.id ORDER BY seconds DESC,plays DESC LIMIT 5',
            [$publisher])->fetchAll();
        $topLessons = query('SELECT l.id,l.title,c.title course,SUM(v.plays) plays,SUM(v.seconds) seconds FROM lesson_views v
            JOIN lessons l ON l.id=v.lesson_id JOIN chapters h ON h.id=l.chapter_id JOIN courses c ON c.id=h.course_id
            WHERE c.publisher_id=? AND v.day>=CURDATE()-INTERVAL 29 DAY GROUP BY l.id ORDER BY plays DESC,seconds DESC LIMIT 5',
            [$publisher])->fetchAll();
        $logins = query('SELECT logged_at,ip,user_agent FROM publisher_login_log WHERE publisher_id=? ORDER BY id DESC LIMIT 5',
            [$publisher])->fetchAll();
        $otherSessions = (int) query('SELECT COUNT(*) FROM publisher_logins WHERE publisher_id=? AND expires_at>? AND token_hash<>?',
            [$publisher, time(), hash('sha256', accessToken($_COOKIE['xp_publisher'] ?? null))])->fetchColumn();
    }
    if ($page === 'courses') {
        $courseLicenses = query('SELECT lc.course_id, COUNT(*) FROM license_courses lc JOIN licenses n ON n.id=lc.license_id WHERE n.publisher_id=? AND ' . courseOpens('lc') . ' GROUP BY lc.course_id', [$publisher])->fetchAll(PDO::FETCH_KEY_PAIR);
        $courseLocked = query('SELECT lc.course_id, COUNT(*) FROM license_courses lc JOIN licenses n ON n.id=lc.license_id WHERE n.publisher_id=? AND NOT ' . courseOpens('lc') . ' GROUP BY lc.course_id', [$publisher])->fetchAll(PDO::FETCH_KEY_PAIR);
        $uploadResult = $_SESSION['upload_result'] ?? null;
        unset($_SESSION['upload_result']);
        $courseGrantNotice = (string) ($_SESSION['course_grant_notice'] ?? '');
        unset($_SESSION['course_grant_notice']);
        $announcement = null; // of the open course, for its page
        foreach ($courses as $course) {
            if ((int) $course['id'] === (int) ($_GET['course'] ?? 0) && !databaseUpgradeError()) $announcement = announcementState($publisher, $course);
        }
        $openChapter = max(0, (int) ($_GET['chapter'] ?? 0));
        $openLesson = max(0, (int) ($_GET['lesson'] ?? 0));
    }
    if ($page === 'publisher-api') {
        $apiKey = row('SELECT prefix,created_at FROM publisher_api_keys WHERE publisher_id=?', [$publisher]);
        $showOtherCourses = (bool) batchDefaults($publisher)['show_other_courses'];
        $newApiKey = $_SESSION['new_api_key'] ?? null;
        unset($_SESSION['new_api_key']);
    }
    if ($page === 'license-test') {
        $testCourses = query('SELECT id,title FROM courses WHERE publisher_id=? ORDER BY title,id', [$publisher])->fetchAll();
        $testOrder = 'api-test-' . bin2hex(random_bytes(12));
    }
    if ($page === 'license') {
        $license = $id ? owned('license', $id, $publisher) : null;
        $licenseDefaults = batchDefaults($publisher);
        $licenseMark = $license ? row('SELECT texts,interval_seconds FROM license_watermarks WHERE license_id=?', [$id]) : null;
        $licenseMarkTexts = json_decode($licenseMark['texts'] ?? '[]', true) ?: [];
        $licenseOptions = $license ? row('SELECT * FROM license_options WHERE license_id=?', [$id]) : null;
        $markAppearance = json_decode($licenseOptions['watermark_options'] ?? 'null', true) ?? [];
        // A new license's form starts from the default settings; a new watermark text takes the default look.
        $markStyleDefault = $licenseDefaults['appearance']['style'];
        if (!$license) {
            $licenseMark = ['interval_seconds' => $licenseDefaults['watermark_interval']];
            $licenseOptions = ['offline_days' => $licenseDefaults['offline_days']];
            $markAppearance = ['positions' => $licenseDefaults['appearance']['positions'], 'margin' => $licenseDefaults['appearance']['margin']];
        }
        $courseGrants = $id ? licensePolicy($id) : [];
        if (!$license && $licenseDefaults['show_other_courses']) $courseGrants = array_column(lockedCourses($publisher, []), null, 'id');
    }
    if ($page === 'license-bulk') {
        $bulkCourses = batchCourses($publisher);
        $bulkDefaults = batchDefaults($publisher);
        $batch = $_SESSION['batch'] ?? null;
        if (($batch['publisher'] ?? 0) !== $publisher || array_diff($batch['courses'], array_keys($bulkCourses))) $batch = null;
        $batchDone = is_string($_GET['batch'] ?? null) ? batchKeys($publisher, $_GET['batch']) : null;
        if ($batch && $batch['ready']) {
            $batchBuyers = batchBuyers($batch);
            $batchPlan = batchPlan($publisher, $batch, $batchBuyers['buyers']);
        }
        $batchHistory = $batch || $batchDone ? [] : batchHistory($publisher);
    }
    if ($page === 'licenses') {
        $licenseDefaults = batchDefaults($publisher);
        $licensesNotice = $_SESSION['licenses_notice'] ?? '';
        unset($_SESSION['licenses_notice']);
        $filterCourses = batchCourses($publisher);
        // The first 200 letters, whole; the live server has no mbstring, so no mb_substr.
        $search = is_string($_GET['q'] ?? null) && preg_match('/\A.{0,200}/us', $_GET['q'], $searchMatch) ? trim($searchMatch[0]) : '';
        $courseFilter = (int) ($_GET['course'] ?? 0);
        $stateFilter = $_GET['state'] ?? '';
        $filters = ['n.publisher_id=?'];
        $params = [$publisher];
        if ($search !== '') {
            // Name, tag and watermark text, typed with Persian or English digits alike.
            $latinDigits = ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'];
            $persianDigits = array_flip(array_slice($latinDigits, 0, 10, true));
            $latinSearch = strtr($search, $latinDigits);
            $searchParts = [];
            foreach (array_unique([$search, $latinSearch, strtr($latinSearch, $persianDigits)]) as $term) {
                $like = '%' . addcslashes($term, '%_\\') . '%';
                $searchParts[] = 'n.label LIKE ? OR o.tag LIKE ? OR w.texts LIKE ?';
                array_push($params, $like, $like, $like);
            }
            // A phone number matches however it was written: 0912…, +98 912 …, with spaces or dashes.
            $phone = preg_replace('/[\s\-+()]+/u', '', $latinSearch);
            if (preg_match('/\A\d{4,}\z/', $phone)) {
                $phone = preg_replace('/\A(?:0098|98(?=\d{10}\z)|0)/', '', $phone);
                $bare = static fn(string $column): string => "REPLACE(REPLACE(REPLACE(REPLACE($column,' ',''),'-',''),'(',''),')','')";
                foreach (array_unique([$phone, strtr($phone, $persianDigits)]) as $digits) {
                    $searchParts[] = $bare('n.label') . ' LIKE ? OR ' . $bare('w.texts') . ' LIKE ?';
                    array_push($params, "%$digits%", "%$digits%");
                }
            }
            // The license id is an English-only column: on the server's MySQL comparing it with Persian text is an error,
            // so it joins the search only when what was typed looks like an id.
            if (preg_match('/\A[a-fA-F0-9]{24}\z/', $search)) {
                $searchParts[] = 'n.public_id=?';
                $params[] = strtolower($search);
            }
            $filters[] = '(' . implode(' OR ', $searchParts) . ')';
        }
        if (isset($filterCourses[$courseFilter])) {
            $filters[] = 'EXISTS (SELECT 1 FROM license_courses cf WHERE cf.license_id=n.id AND cf.course_id=? AND ' . courseOpens('cf') . ')';
            $params[] = $courseFilter;
        }
        if (in_array($stateFilter, ['0', '1'], true)) {
            $filters[] = '(n.enabled=1 AND ' . VIEWER_LICENSE_CURRENT . ')=?';
            $params[] = (int) $stateFilter;
        }
        $licenses = query('SELECT n.*, o.tag,o.test_expires_at, (n.enabled=1 AND ' . VIEWER_LICENSE_CURRENT . ') AS active_now,
            (SELECT ' . WEB_ACTIVATION_COUNT . ' FROM activations a WHERE a.license_id=n.id) AS web_used,
            (SELECT ' . ANDROID_ACTIVATION_COUNT . ' FROM activations a WHERE a.license_id=n.id) AS android_used,
            (SELECT ' . WINDOWS_ACTIVATION_COUNT . ' FROM activations a WHERE a.license_id=n.id) AS windows_used,
            (SELECT COUNT(*) FROM license_courses lc WHERE lc.license_id=n.id AND ' . courseOpens('lc') . ') AS course_count,
            (SELECT COUNT(*) FROM license_courses lc WHERE lc.license_id=n.id AND NOT ' . courseOpens('lc') . ') AS locked_count
            FROM licenses n LEFT JOIN license_options o ON o.license_id=n.id LEFT JOIN license_watermarks w ON w.license_id=n.id
            WHERE ' . implode(' AND ', $filters) . ' ORDER BY id DESC', $params)->fetchAll();
        $newKey = $_SESSION['new_key'] ?? null;
        $copiedLicense = $_SESSION['copied_license'] ?? null;
        unset($_SESSION['new_key'], $_SESSION['copied_license']);
    }
    if ($page === 'free') {
        $freeToken = freeTokenParam();
        $mini = $freeToken === '' ? null : row('SELECT h.*,c.title AS course_title,c.publisher_id FROM chapters h JOIN courses c ON c.id=h.course_id
            WHERE h.free_token=?', [$freeToken]);
        if (!$mini) {
            throw new DomainException('این لینک مینی‌دوره معتبر نیست یا مدرس آن را عوض کرده است.');
        }
        $miniLessons = query('SELECT id,title,description,kind FROM lessons WHERE chapter_id=? ORDER BY position,id', [$mini['id']])->fetchAll();
        $id = $id ?: (int) ($miniLessons[0]['id'] ?? 0);
        $playing = $id ? freePlayback($id, $freeToken) : null;
        $miniClosed = teacherClosed((int) $mini['publisher_id']);
        $otherMinis = $miniClosed ? [] : otherMiniCourses((int) $mini['id'], (int) $mini['publisher_id']);
        $hasCourses = viewerLicenseIds(browserHash()) !== []; // a buyer who came from an announcement gets a way back
    }
    if ($page === 'watch') {
        $browser = browserHash();
        $access = viewerLessonAccess($browser);
        $watchCourses = viewerCourses($browser, $access);
        $allowed = array_filter($access, static fn(array $grant): bool => (bool) $grant['can_play']);
        $playing = $id ? playback($id) : null;
        $playingWatermark = $playing && in_array($playing['kind'], ['upload', 'video'], true)
            ? lessonWatermark($id) : null;
        $examState = $playing && $playing['kind'] === 'exam' ? examState($playing, $browser) : null;
        $activeCourseId = (int) ($playing['course_id'] ?? $_GET['course'] ?? 0);
        if ($id && !$playing && lessonClosed($id)) $activeCourseId = (int) grantedLesson($id)['course_id'];
        $activeCourse = null;
        foreach ($watchCourses as $course) {
            if ($activeCourseId === (int) $course['id']) {
                $activeCourse = $course;
                break;
            }
        }
        $announcements = viewerAnnouncements($browser);
        $freshAnswers = array_intersect_key(freshAnswers($browser), $allowed);
        $freshChats = freshChats($browser);
        $courseChat = $activeCourse && !$activeCourse['locked'] ? studentChat($activeCourseId, $browser) : null;
        $lessonQuestions = $playing && lessonTakesQuestions($playing) ? lessonQuestions($id, $browser) : null;
    }
} catch (DomainException $exception) {
    http_response_code(404);
    $error = $exception->getMessage();
    $page = 'missing';
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    http_response_code(databaseUpgradeError() ? 200 : 503); // IIS hides the body of an error status, and with it the code to report
    $page = 'setup';
}

require __DIR__ . '/views.php';
