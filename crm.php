<?php
declare(strict_types=1);

// The site owner's CRM, at /crm (web.config sends that address here). It has its own user, password and session:
// a teacher's login never opens it. The first visit asks for `crm_setup_code` from config.local.php and lets the owner
// choose a username and password; a new code in that file opens the same form again, for a forgotten password.
require __DIR__ . '/app.php';
require __DIR__ . '/view-helpers.php';
require __DIR__ . '/otp.php';
require __DIR__ . '/access.php';
require __DIR__ . '/bulk-licenses.php';
require __DIR__ . '/media-ftps.php';
require __DIR__ . '/media-hls.php';
require __DIR__ . '/crm-data.php';
require __DIR__ . '/tickets.php';

$local = __DIR__ . '/config.local.php';
$dev = __DIR__ . '/config.dev.php'; // git-ignored, local development only, as in index.php
$config = require is_file($dev) ? $dev : (is_file($local) ? $local : __DIR__ . '/config.example.php');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
if (onPlayerHost($config)) {
    http_response_code(404);
    exit;
}
if (str_ends_with((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/')) {
    header('Location: /crm', true, 302); // relative links on the page need the address without the slash
    exit;
}
date_default_timezone_set('Asia/Tehran');
session_name('xp_crm_session');
session_start([
    'use_strict_mode' => 1, 'cookie_path' => '/', 'cookie_secure' => $config['secure_cookies'],
    'cookie_httponly' => true, 'cookie_samesite' => 'Strict',
]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

const CRM_PAGES = ['overview' => 'نمای کلی', 'teachers' => 'مدرس‌ها', 'teacher' => 'مدرس', 'tickets' => 'تیکت‌ها', 'ticket' => 'تیکت', 'contacts' => 'فهرست شماره‌ها', 'finance' => 'مالی', 'security' => 'امنیت و گزارش کارها'];
const CRM_SESSION_SECONDS = 14 * 86400;
const CRM_PASSWORD_MIN = 6;

$page = is_string($_GET['page'] ?? null) && isset(CRM_PAGES[$_GET['page']]) ? $_GET['page'] : 'overview';
$error = '';
$user = null;
$setup = false;
$broken = null;
try {
    $db = openDatabase($config);
    $broken = databaseUpgradeError();
    if ($broken === null) {
        $user = crmUser();
        $setup = !$user && crmSetupOpen($config);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($page === 'ticket') refuseOversizedTicket();
            if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
                throw new DomainException('فرم منقضی شده است. دوباره تلاش کنید.');
            }
            $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
            $user ? crmAction($config, $user, $action, max(0, (int) ($_POST['id'] ?? 0))) : crmEnter($config, $action, $setup);
        }
        if ($user && $page === 'finance' && isset($_GET['export'])) crmExport();
        if ($user && isset($_GET['image'])) sendTicketImage($config, max(0, (int) $_GET['image']), max(0, (int) ($_GET['n'] ?? 0)), null);
        if ($user && $page === 'contacts' && isset($_GET['export'])) crmContactsExport();
    }
} catch (DomainException $exception) {
    $error = $exception->getMessage();
    if (isset($crmSentForm)) $_SESSION['sent_forms'] = array_values(array_diff($_SESSION['sent_forms'] ?? [], [$crmSentForm]));
} catch (PDOException $exception) {
    // Status 200 on purpose, here and below: IIS replaces an error status's body with its own HTML page.
    error_log('Videro CRM: ' . $exception->getMessage());
    $broken = 'MySQL ' . ($exception->errorInfo[1] ?? $exception->getCode());
}

/** The signed-in owner, or null. */
function crmUser(): ?array
{
    $token = accessToken($_COOKIE['xp_crm'] ?? null);
    return $token === '' ? null : row('SELECT u.id,u.username,l.token_hash FROM crm_logins l JOIN crm_users u ON u.id=l.user_id
        WHERE l.token_hash=? AND l.expires_at>?', [hash('sha256', $token), time()]);
}

function crmCookie(string $token, int $expires, array $config): void
{
    setcookie('xp_crm', $token, ['expires' => $expires, 'path' => '/', 'secure' => $config['secure_cookies'], 'httponly' => true, 'samesite' => 'Strict']);
}

function crmSetupCode(array $config): string
{
    $code = $config['crm_setup_code'] ?? '';
    return is_string($code) && strlen($code) >= 20 ? $code : '';
}

/** A setup code works once: the user it made or changed remembers it. */
function crmSetupOpen(array $config): bool
{
    $code = crmSetupCode($config);
    return $code !== '' && !row('SELECT 1 FROM crm_users WHERE setup_hash=?', [hash('sha256', $code)]);
}

function crmPassword(string $name): string
{
    $value = $_POST[$name] ?? '';
    return is_string($value) && strlen($value) <= 200 ? $value : '';
}

/** The new password from a form that asks for it twice. */
function crmNewPassword(): string
{
    $password = crmPassword('new_password');
    if (strlen($password) < CRM_PASSWORD_MIN || strlen($password) > 72) {
        throw new DomainException('رمز باید حداقل ' . fa(CRM_PASSWORD_MIN) . ' نویسه باشد.');
    }
    if (!hash_equals($password, crmPassword('repeat_password'))) throw new DomainException('تکرار رمز با خود رمز یکی نیست.');
    return $password;
}

function crmIp(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/** Sign-in and first setup. Every try counts before it is checked, so tries sent together are limited too. */
function crmEnter(array $config, string $action, bool $setup): never
{
    if (!in_array($action, ['crm_login', 'crm_setup'], true)) crmGo();
    query('DELETE FROM crm_attempts WHERE tried_at<?', [time() - 86400]);
    query('INSERT INTO crm_attempts (ip,tried_at) VALUES (?,?)', [crmIp(), time()]);
    if ((int) query('SELECT COUNT(*) FROM crm_attempts WHERE ip=? AND tried_at>?', [crmIp(), time() - 900])->fetchColumn() > 8) {
        throw new DomainException('تلاش‌ها زیاد بود. ۱۵ دقیقهٔ دیگر دوباره امتحان کنید.');
    }
    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $valid = (bool) preg_match('/\A[A-Za-z0-9._-]{3,40}\z/', $username);
    if ($action === 'crm_setup') {
        if (!$setup || !hash_equals(crmSetupCode($config), trim(crmPassword('code')))) throw new DomainException('کد راه‌اندازی درست نیست.');
        if (!$valid) throw new DomainException('نام کاربری باید ۳ تا ۴۰ نویسه و فقط حروف انگلیسی، عدد، نقطه، خط تیره یا زیرخط باشد.');
        $values = [$username, password_hash(crmNewPassword(), PASSWORD_DEFAULT), hash('sha256', crmSetupCode($config))];
        $id = transaction(function () use ($values): int {
            $id = (int) query('SELECT id FROM crm_users ORDER BY id LIMIT 1 FOR UPDATE')->fetchColumn();
            if ($id) {
                query('UPDATE crm_users SET username=?,password_hash=?,setup_hash=? WHERE id=?', [...$values, $id]);
                query('DELETE FROM crm_logins WHERE user_id=?', [$id]);
            } else {
                query('INSERT INTO crm_users (username,password_hash,setup_hash,created_at) VALUES (?,?,?,?)', [...$values, time()]);
                $id = (int) $GLOBALS['db']->lastInsertId();
            }
            crmLog(null, 'نام کاربری و رمز CRM با کد راه‌اندازی تنظیم شد.');
            return $id;
        });
    } else {
        $account = $valid ? row('SELECT id,password_hash FROM crm_users WHERE username=?', [$username]) : null;
        // An unknown username takes as long as a wrong password.
        $known = password_verify(crmPassword('password'), $account['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuIVxFNZnpNoe0m0Xg8.o3yNvT2bVDXkO');
        if (!$account || !$known) throw new DomainException('نام کاربری یا رمز درست نیست.');
        $id = (int) $account['id'];
        crmLog(null, 'ورود به CRM');
    }
    query('DELETE FROM crm_attempts WHERE ip=?', [crmIp()]);
    query('DELETE FROM crm_logins WHERE expires_at<=?', [time()]);
    $token = bin2hex(random_bytes(32));
    $expires = time() + CRM_SESSION_SECONDS;
    query('INSERT INTO crm_logins (token_hash,user_id,ip,user_agent,created_at,expires_at) VALUES (?,?,?,?,?,?)',
        [hash('sha256', $token), $id, crmIp(), textStart((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 255), time(), $expires]);
    crmCookie($token, $expires, $config);
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    crmGo();
}

function crmGo(string $address = 'overview', string $notice = ''): never
{
    if ($notice !== '') $_SESSION['crm_notice'] = $notice;
    header('Location: ?page=' . $address, true, 303);
    exit;
}

function crmLog(?int $publisher, string $note): void
{
    query('INSERT INTO crm_log (publisher_id,note,ip,created_at) VALUES (?,?,?,?)', [$publisher, textStart($note, 500), crmIp(), time()]);
}

/** A whole number typed with Persian or Latin digits and separators; an empty field is 0. */
function crmNumber(string $name, int $max, string $label): int
{
    $digits = str_replace(['٬', ',', '،', ' ', "\u{200c}"], '', otpDigits(field($name, 40, false)));
    if ($digits === '') return 0;
    if (!ctype_digit($digits) || strlen($digits) > 12 || (int) $digits > $max) {
        throw new DomainException("«{$label}» باید عددی بین ۰ و " . persianDigits(number_format($max, 0, '', '٬')) . ' باشد.');
    }
    return (int) $digits;
}

/** Everything the signed-in owner can do. Each change and its line in the report are saved together. */
function crmAction(array $config, array $user, string $action, int $id): never
{
    global $crmSentForm;
    if ($action === 'crm_logout') {
        query('DELETE FROM crm_logins WHERE token_hash=?', [$user['token_hash']]);
        crmCookie('', time() - 3600, $config);
        $_SESSION = [];
        session_regenerate_id(true);
        crmGo();
    }
    // A form sent twice (a double click) changes a wallet once.
    $once = $_POST['once'] ?? '';
    if (is_string($once) && preg_match('/\A[0-9a-f]{24}\z/', $once)) {
        $sent = $_SESSION['sent_forms'] ?? [];
        if (in_array($once, $sent, true)) crmGo(str_starts_with($action, 'contact_') ? 'contacts' : ($id ? (str_starts_with($action, 'ticket_') ? 'ticket' : 'teacher') . "&id=$id" : 'overview'));
        $_SESSION['sent_forms'] = array_slice([...$sent, $once], -100);
        $crmSentForm = $once;
    }
    if ($action === 'crm_password') {
        $current = (string) query('SELECT password_hash FROM crm_users WHERE id=?', [$user['id']])->fetchColumn();
        if (!password_verify(crmPassword('password'), $current)) throw new DomainException('رمز فعلی درست نیست.');
        $hash = password_hash(crmNewPassword(), PASSWORD_DEFAULT);
        transaction(function () use ($user, $hash): void {
            query('UPDATE crm_users SET password_hash=? WHERE id=?', [$hash, $user['id']]);
            query('DELETE FROM crm_logins WHERE user_id=? AND token_hash<>?', [$user['id'], $user['token_hash']]);
            crmLog(null, 'رمز CRM عوض شد.');
        });
        crmGo('security', 'رمز عوض شد و بقیهٔ دستگاه‌ها از CRM خارج شدند.');
    }
    if ($action === 'crm_logout_others') {
        query('DELETE FROM crm_logins WHERE user_id=? AND token_hash<>?', [$user['id'], $user['token_hash']]);
        crmGo('security', 'بقیهٔ دستگاه‌ها از CRM خارج شدند.');
    }
    if ($action === 'teacher_new') {
        [$id, $notice] = transaction(function (): array {
            $name = field('name', 120);
            $mobile = normalizeMobile(field('mobile', 32));
            if (row('SELECT 1 FROM publishers WHERE mobile=?', [$mobile])) throw new DomainException('این شماره از قبل حساب مدرس دارد. در فهرست مدرس‌ها جست‌وجویش کنید.');
            query('INSERT INTO publishers (name,mobile,created_at) VALUES (?,?,?)', [$name, $mobile, time()]);
            $id = (int) $GLOBALS['db']->lastInsertId();
            wallet($id);
            $done = ['حساب مدرس ساخته شد'];
            if ($amount = crmNumber('amount', WALLET_MAX_CHARGE, 'مبلغ شارژ')) {
                $cash = ($_POST['source'] ?? '') === 'cash';
                adjustWallet($id, $amount, $cash, '');
                $done[] = toman($amount) . ($cash ? ' شارژ با پرداخت مستقیم' : ' اعتبار هدیه');
            }
            if ($gb = crmNumber('gb', 60000, 'حجم پلن')) $done[] = givePlan($id, $gb, crmMonths());
            if ($free = crmNumber('free_licenses', 1000000, 'لایسنس رایگان')) {
                query('UPDATE wallets SET free_licenses=? WHERE publisher_id=?', [$free, $id]);
                $done[] = fa($free) . ' لایسنس رایگان';
            }
            crmLog($id, implode(' · ', $done));
            return [$id, implode(' · ', $done)];
        });
        crmGo("teacher&id=$id", $notice . ' · مدرس با همین شماره و کد پیامکی وارد پنلش می‌شود.');
    }
    if ($action === 'site_free_start') {
        $on = ($_POST['on'] ?? '') === '1';
        $notice = $on ? 'شروع رایگان برای مدرس‌های تازه روشن شد.' : 'شروع رایگان خاموش شد. کسانی که قبلاً فعالش کرده‌اند تا آخر زمانشان دارند.';
        transaction(function () use ($on, $notice): void {
            saveSiteSetting('free_start', $on ? '1' : '0');
            crmLog(null, $notice);
        });
        crmGo('overview', $notice);
    }
    if (str_starts_with($action, 'ticket_') || str_starts_with($action, 'contact_')) crmGo(...crmTicketAction($config, $action, $id));
    $teacher = row('SELECT id,name,mobile,blocked FROM publishers WHERE id=?', [$id]);
    if (!$teacher) throw new DomainException('این مدرس پیدا نشد.');
    if ($action === 'teacher_purge') {
        if (trim((string) ($_POST['confirm'] ?? '')) !== 'حذف') throw new DomainException('برای تأیید، کلمهٔ «حذف» را بنویسید. چیزی حذف نشد.');
        renewPlan($id); // a teacher who asked for automatic renewal and has the money keeps the videos
        [$sources, $notice] = transaction(function () use ($id): array {
            $lessons = purgeVideos($id);
            $notice = fa(count($lessons)) . ' ویدئو (' . gigabytes((int) array_sum(array_column($lessons, 'size_bytes'))) . ') بعد از پایان مهلت پلن حذف شد.';
            crmLog($id, $notice);
            return [array_column($lessons, 'source'), $notice];
        });
        removePurgedFiles($config, $sources);
        crmGo("teacher&id=$id", $notice);
    }
    $notice = transaction(function () use ($action, $id, $teacher): string {
        $wallet = wallet($id, true);
        switch ($action) {
            case 'teacher_charge':
                $amount = crmNumber('amount', WALLET_MAX_CHARGE, 'مبلغ');
                if (!$amount) throw new DomainException('مبلغ را وارد کنید.');
                $minus = ($_POST['direction'] ?? '') === 'minus';
                $cash = ($_POST['source'] ?? '') === 'cash';
                adjustWallet($id, $minus ? -$amount : $amount, $cash, field('note', 120, false));
                return toman($amount) . ($minus ? ' از کیف پول کم شد' : ' به کیف پول اضافه شد') . ($cash ? ' (پول واقعی)' : ' (اعتبار هدیه)');
            case 'teacher_plan':
                $gb = crmNumber('gb', 60000, 'حجم پلن');
                if (!$gb) throw new DomainException('حجم پلن را وارد کنید.');
                return givePlan($id, $gb, crmMonths());
            case 'teacher_plan_end':
                endPlan($id);
                return 'پلن فضا پایان یافت.';
            case 'teacher_free_licenses':
                $count = crmNumber('free_licenses', 1000000, 'لایسنس رایگان');
                query('UPDATE wallets SET free_licenses=? WHERE publisher_id=?', [$count, $id]);
                return 'لایسنس رایگان باقی‌مانده: ' . fa($count);
            case 'teacher_batch_sale':
                query('UPDATE wallets SET batch_sale_started=NULL WHERE publisher_id=?', [$id]);
                return 'تخفیف صدور با اکسل دوباره باز شد؛ ۲۴ ساعتش از صدور بعدی شروع می‌شود.';
            case 'teacher_exempt':
                $exempt = ($_POST['exempt'] ?? '') === '1';
                query('UPDATE wallets SET exempt=? WHERE publisher_id=?', [(int) $exempt, $id]);
                return $exempt ? 'حساب رایگان شد؛ چیزی از کیف پولش کم نمی‌شود.' : 'حساب عادی شد؛ هزینه‌ها از کیف پولش کم می‌شوند.';
            case 'teacher_blocked':
                $blocked = ($_POST['blocked'] ?? '') === '1';
                query('UPDATE publishers SET blocked=? WHERE id=?', [(int) $blocked, $id]);
                if ($blocked) query('DELETE FROM publisher_logins WHERE publisher_id=?', [$id]);
                return $blocked ? 'حساب غیرفعال شد و مدرس از پنل خارج شد.' : 'حساب دوباره فعال شد.';
            case 'teacher_profile':
                $name = field('name', 120);
                $mobile = normalizeMobile(field('mobile', 32));
                if (row('SELECT 1 FROM publishers WHERE mobile=? AND id<>?', [$mobile, $id])) throw new DomainException('این شماره برای مدرس دیگری ثبت شده است.');
                query('UPDATE publishers SET name=?,mobile=? WHERE id=?', [$name, $mobile, $id]);
                if ($mobile === $teacher['mobile']) return 'نام مدرس ذخیره شد: ' . $name;
                query('DELETE FROM publisher_logins WHERE publisher_id=?', [$id]); // the old number must not stay signed in
                return 'شمارهٔ مدرس از ' . fa($teacher['mobile']) . ' به ' . fa($mobile) . ' عوض شد و از پنل خارج شد.';
            case 'teacher_note':
                query('UPDATE publishers SET crm_note=? WHERE id=?', [field('crm_note', 2000, false), $id]);
                return 'یادداشت ذخیره شد.';
        }
        throw new DomainException('این کار شناخته نشد.');
    });
    crmLog($id, $notice);
    crmGo("teacher&id=$id", $notice);
}

function crmMonths(): int
{
    $months = crmNumber('months', 36, 'مدت پلن');
    if ($months < 1) throw new DomainException('مدت پلن را به ماه وارد کنید.');
    return $months;
}

if ($broken === null && $user) {
    try {
        $data = match ($page) {
            'overview' => crmOverview(), 'teachers' => crmTeachers(), 'teacher' => crmTeacher(max(0, (int) ($_GET['id'] ?? 0))),
            'tickets' => crmTickets(), 'ticket' => crmTicket(max(0, (int) ($_GET['id'] ?? 0))), 'contacts' => crmContacts(),
            'finance' => crmFinance(), 'security' => crmSecurity($user),
        };
        $purgeDue = crmPurgeDue();
        $badges = crmTicketBadges();
        if ($data === null) {
            [$page, $error, $data] = $page === 'ticket' ? ['tickets', 'این تیکت پیدا نشد.', crmTickets()] : ['teachers', 'این مدرس پیدا نشد.', crmTeachers()];
        }
    } catch (PDOException $exception) {
        error_log('Videro CRM: ' . $exception->getMessage());
        $broken = 'MySQL ' . ($exception->errorInfo[1] ?? $exception->getCode());
    }
}
$notice = (string) ($_SESSION['crm_notice'] ?? '');
unset($_SESSION['crm_notice']);
require __DIR__ . '/crm-view.php';
