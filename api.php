<?php
declare(strict_types=1);
require __DIR__ . '/app.php';
require __DIR__ . '/licenses.php';
require __DIR__ . '/bulk-licenses.php';
require __DIR__ . '/otp.php';
require __DIR__ . '/access.php';
require_once __DIR__ . '/license-options.php';

function apiResponse(array $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

/** The watermark text the shop sent, checked; null when it sent none. */
function apiWatermark(array $payload): ?string
{
    if (!array_key_exists('watermark', $payload)) return null;
    $text = $payload['watermark'];
    if (!is_string($text) || strlen($text) > 720 || preg_match_all('/./us', $text) > 180 || preg_match_all('/\S/u', $text) < 3) {
        throw new DomainException('متن واترمارک (watermark) باید بین ۳ تا ۱۸۰ حرف باشد.');
    }
    return trim($text);
}

/** A watermark made from what the shop knows of the buyer: the license title, then the contact, then the order number. */
function apiBuyerWatermark(array $input, mixed $order): string
{
    $text = trim($input['label'] . ' ' . $input['viewer_contact']);
    if (preg_match_all('/\S/u', $text) < 3 && is_string($order)) $text = trim($text . ' ' . trim($order));
    if (preg_match_all('/\S/u', $text) < 3) $text = 'خریدار ' . $text;
    preg_match('/\A.{0,180}/us', $text, $cut);
    return trim($cut[0]);
}

/**
 * Every license from the shop carries a watermark of its own, set once: a later request may repeat the same text ($sent) but not
 * change it. A text another license has gets #2, #3… after it, so a buyer's second purchase never stops.
 */
function apiSaveWatermark(int $publisher, int $license, string $text, bool $sent): void
{
    $texts = licenseMarkTexts($license);
    if ($texts) {
        if ($sent && $texts[0] !== $text && !preg_match('/\A#\d+\z/', str_starts_with($texts[0], $text) ? substr($texts[0], strlen($text)) : '')) {
            throw new DomainException('واترمارک بعد از ساخت لایسنس قابل تغییر نیست. فیلد watermark را از درخواست ویرایش بردارید.');
        }
        return;
    }
    $used = usedMarks($publisher, $license);
    $text = freeMark($text, $used);
    query('INSERT INTO license_watermarks (license_id,texts,interval_seconds) VALUES (?,?,?) ON DUPLICATE KEY UPDATE texts=VALUES(texts)',
        [$license, json_encode([$text], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            (int) batchDefaults($publisher)['watermark_interval']]);
}

function apiLicense(int $publisher, mixed $reference): array
{
    if (!is_string($reference) || !preg_match('/\A[a-f0-9]{24}\z/', $reference)) {
        apiResponse(['error' => 'license_not_found'], 404);
    }
    return row('SELECT * FROM licenses WHERE publisher_id=? AND public_id=?', [$publisher, $reference])
        ?? apiResponse(['error' => 'license_not_found'], 404);
}

function apiLicenseKey(array $license): ?string
{
    if (!$license['copy_ready']) {
        return null;
    }
    $key = licenseKey($license['public_id']);
    if (!hash_equals($license['key_hash'], hash('sha256', $key))) {
        throw new RuntimeException('License key hash mismatch');
    }
    return $key;
}

function apiCourses(int $publisher): array
{
    $courses = query('SELECT id,title FROM courses WHERE publisher_id=? ORDER BY id', [$publisher])->fetchAll(PDO::FETCH_UNIQUE);
    foreach ($courses as $id => &$course) {
        $course['id'] = (int) $id;
        $course['chapters'] = [];
    }
    unset($course);
    $chapters = query('SELECT h.id,h.course_id,h.title FROM chapters h JOIN courses c ON c.id=h.course_id
        WHERE c.publisher_id=? AND h.free_token IS NULL ORDER BY h.position,h.id', [$publisher])->fetchAll(PDO::FETCH_UNIQUE);
    foreach ($chapters as $id => &$chapter) {
        $chapter['id'] = (int) $id;
        $chapter['lessons'] = [];
    }
    unset($chapter);
    $lessons = query('SELECT l.id,l.chapter_id,l.title FROM lessons l JOIN chapters h ON h.id=l.chapter_id
        JOIN courses c ON c.id=h.course_id WHERE c.publisher_id=? ORDER BY l.position,l.id', [$publisher]);
    foreach ($lessons as $lesson) {
        $chapterId = $lesson['chapter_id'];
        if (isset($chapters[$chapterId])) {
            $chapters[$chapterId]['lessons'][] = ['id' => (int) $lesson['id'], 'title' => $lesson['title']];
        }
    }
    foreach ($chapters as $chapter) {
        $courseId = $chapter['course_id'];
        if (isset($courses[$courseId])) {
            unset($chapter['course_id']);
            $courses[$courseId]['chapters'][] = $chapter;
        }
    }
    return array_values($courses);
}

/** Who the key belongs to, what a buyer needs besides the key, and what stops or will soon stop new licenses. */
function apiAccount(int $publisher, array $config): array
{
    $wallet = wallet($publisher);
    $problem = $warning = null;
    try {
        requirePlan($publisher);
    } catch (WalletException $exception) {
        $problem = $exception->getMessage();
    }
    if (!$wallet['exempt']) {
        $licenses = (int) $wallet['free_licenses'] + max(0, intdiv((int) $wallet['balance'], LICENSE_FEE));
        if ($problem === null && $licenses === 0) $problem = 'موجودی کیف پول ویدرو برای ساخت لایسنس کافی نیست. آن را شارژ کنید.';
        if ($problem === null && $licenses < 10) $warning = 'موجودی کیف پول ویدرو فقط برای چند لایسنس دیگر کافی است.';
        if ($problem === null && planActive($wallet) && !$wallet['auto_renew'] && daysLeft((int) $wallet['plan_expires']) <= 7) {
            $warning = 'پلن فضای ویدرو تا ' . persianDigits((string) daysLeft((int) $wallet['plan_expires'])) . ' روز دیگر تمام می‌شود.';
        }
    }
    $site = ($config['site_origin'] ?? null) ?: 'https://videro.ir';
    return [
        'name' => (string) query('SELECT name FROM publishers WHERE id=?', [$publisher])->fetchColumn(),
        'problem' => $problem, 'warning' => $warning, 'panel_url' => $site . '/?page=wallet',
        'links' => ['web' => (playerOrigin($config) ?? 'https://app.videro.ir') . '/', 'apps' => $site . '/?page=home#downloads'],
    ];
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? null;
$token = $_SERVER['HTTP_X_VIDERO_KEY'] ?? $_SERVER['HTTP_X_XPLAYER_KEY'] ?? '';
if ($authorization !== null) {
    $token = preg_match('/\ABearer (xpa_[a-f0-9]{64})\z/i', $authorization, $matches) ? $matches[1] : '';
}
if (!preg_match('/\Axpa_[a-f0-9]{64}\z/', $token)) {
    header('WWW-Authenticate: Bearer');
    apiResponse(['error' => 'invalid_api_key'], 401);
}

try {
    $local = __DIR__ . '/config.local.php';
    $config = require is_file($local) ? $local : __DIR__ . '/config.example.php';
    $db = openDatabase($config);
    $hash = hash('sha256', $token);
    $publisher = (int) query('SELECT publisher_id FROM publisher_api_keys WHERE token_hash=?', [$hash])->fetchColumn();
    if (!$publisher) {
        header('WWW-Authenticate: Bearer');
        apiResponse(['error' => 'invalid_api_key'], 401);
    }
    if (query('SELECT blocked FROM publishers WHERE id=?', [$publisher])->fetchColumn()) {
        apiResponse(['error' => 'account_disabled', 'message' => 'این حساب مدرس غیرفعال شده است.'], 403);
    }
    renewPlan($publisher);
    $method = $_SERVER['REQUEST_METHOD'];
    $resource = $_GET['resource'] ?? '';
    $reference = $_GET['id'] ?? null;
    if ($resource === 'account' && $method === 'GET') {
        apiResponse(apiAccount($publisher, $config));
    }
    if ($resource === 'courses' && $method === 'GET') {
        apiResponse(['courses' => apiCourses($publisher)]);
    }
    if (!in_array($resource, ['licenses', 'courses', 'account'], true)) {
        apiResponse(['error' => 'resource_not_found'], 404);
    }
    if ($resource === 'licenses' && $method === 'GET') {
        $license = apiLicense($publisher, $reference);
        // The courses the buyer has; the ones only shown with a lock are the publisher's own advertising.
        $courses = array_values(array_filter(licensePolicy((int) $license['id']), static fn(array $grant): bool => !onlyLocked($grant)));
        foreach ($courses as &$grant) {
            $grant['lesson_states'] = (object) array_replace(
                array_fill_keys($grant['lessons'], 'play'), $grant['lesson_states']
            );
        }
        unset($grant);
        apiResponse([
            'id' => $license['public_id'],
            'key' => apiLicenseKey($license),
            'label' => $license['label'],
            'device_limit' => (int) $license['device_limit'],
            'device_limits' => platformLimits($license),
            'total_device_limit' => (int) $license['total_device_limit'],
            'enabled' => (bool) $license['enabled'],
            'watermark' => (json_decode(row('SELECT texts FROM license_watermarks WHERE license_id=?', [$license['id']])['texts'] ?? '[]', true) ?: [null])[0],
            'courses' => $courses,
        ]);
    }
    if ($resource !== 'licenses' || !in_array($method, ['POST', 'PUT'], true)) {
        header('Allow: ' . ($resource !== 'licenses' ? 'GET' : 'GET, POST, PUT'));
        apiResponse(['error' => 'method_not_allowed'], 405);
    }
    if ($method === 'PUT' && $reference === null) {
        apiResponse(['error' => 'license_id_required'], 400);
    }
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
        apiResponse(['error' => 'expected_json'], 415);
    }
    $body = file_get_contents('php://input', false, null, 0, 1048577);
    if ($body === false || strlen($body) > 1048576) {
        apiResponse(['error' => 'body_too_large'], 413);
    }
    $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($payload)) {
        apiResponse(['error' => 'invalid_json'], 400);
    }
    if ($reference !== null && array_keys($payload) === ['enabled']) { // only switches the license on or off
        if (!is_bool($payload['enabled'])) throw new DomainException('مقدار enabled باید true یا false باشد.');
        $license = apiLicense($publisher, $reference);
        query('UPDATE licenses SET enabled=? WHERE id=?', [(int) $payload['enabled'], $license['id']]);
        apiResponse(['id' => $license['public_id'], 'enabled' => $payload['enabled']]);
    }
    // Keep the normalized legacy field in the order fingerprint for existing integrations.
    $input = normalizeLicense($payload, true);
    $id = $reference === null ? 0 : (int) apiLicense($publisher, $reference)['id'];
    $order = $payload['order_id'] ?? null;
    if ((!$id && (!is_string($order) || trim($order) === '' || strlen($order) > 128))
        || ($id && $order !== null)) {
        throw new DomainException('برای صدور لایسنس شمارهٔ سفارش ثابت وارد کنید. برای ویرایش آن را حذف کنید.');
    }
    $watermark = apiWatermark($payload);
    // A sent watermark is part of the order; shops that send none keep the fingerprints their old orders had.
    $fingerprint = hash('sha256', json_encode($watermark === null ? $input : $input + ['watermark' => $watermark], JSON_THROW_ON_ERROR));
    // Device limits the shop left out come from the publisher's default settings, or stay as they are on an edit.
    if (array_key_exists('device_limits', $payload)) {
        $input['device_limits'] = array_intersect_key($input['device_limits'], $payload['device_limits']);
    } elseif (!array_key_exists('device_limit', $payload)) {
        $input['device_limits'] = [];
    }
    $result = transaction(function () use ($publisher, $hash, $id, $order, $fingerprint, $input, $watermark) {
        if (!row('SELECT k.publisher_id FROM publisher_api_keys k JOIN publishers p ON p.id=k.publisher_id WHERE k.publisher_id=? AND k.token_hash=? FOR UPDATE', [$publisher, $hash])) {
            return ['status' => 401, 'body' => ['error' => 'invalid_api_key']];
        }
        if (!$id) {
            $previous = row('SELECT o.request_hash,n.id,n.public_id,n.key_hash,n.copy_ready FROM api_license_orders o
                JOIN licenses n ON n.id=o.license_id WHERE o.publisher_id=? AND o.order_id=?', [$publisher, $order]);
            if ($previous) {
                if (!hash_equals($previous['request_hash'], $fingerprint)) {
                    return ['status' => 409, 'body' => ['error' => 'order_already_used']];
                }
                return ['status' => 200, 'body' => [
                    'id' => $previous['public_id'], 'key' => apiLicenseKey($previous), 'replayed' => true,
                    'watermark' => licenseMarkTexts((int) $previous['id'])[0] ?? null,
                ]];
            }
        }
        $issued = writeLicense($publisher, $id, $input);
        apiSaveWatermark($publisher, (int) $issued['id'], $watermark ?? apiBuyerWatermark($input, $order), $watermark !== null);
        if (!$id) {
            query('INSERT INTO api_license_orders (publisher_id,order_id,request_hash,license_id) VALUES (?,?,?,?)',
                [$publisher, $order, $fingerprint, $issued['id']]);
        }
        $key = $issued['key'] ?? apiLicenseKey(row('SELECT public_id,key_hash,copy_ready FROM licenses WHERE id=?', [$issued['id']]));
        return ['status' => $id ? 200 : 201, 'body' => ['id' => $issued['public_id'], 'key' => $key, 'replayed' => false,
            'watermark' => licenseMarkTexts((int) $issued['id'])[0] ?? null]];
    });
    apiResponse($result['body'], $result['status']);
} catch (JsonException $exception) {
    apiResponse(['error' => 'invalid_json'], 400);
} catch (WalletException $exception) {
    // The order was not saved: the shop can send the same one again once the publisher has charged the wallet.
    apiResponse(['error' => 'wallet_payment_required', 'message' => $exception->getMessage()], 402);
} catch (DomainException $exception) {
    apiResponse(['error' => 'validation_error', 'message' => $exception->getMessage()], 422);
} catch (Throwable $exception) {
    error_log('Videro API: ' . get_class($exception) . ' (' . $exception->getCode() . ')');
    apiResponse(['error' => 'service_error'], 500);
}
