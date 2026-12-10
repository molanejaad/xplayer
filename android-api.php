<?php
declare(strict_types=1);
require __DIR__ . '/app.php';
require __DIR__ . '/licenses.php';
require __DIR__ . '/bulk-licenses.php';
require __DIR__ . '/media-hls.php';
require __DIR__ . '/app-releases.php';

function androidResponse(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$device = $_SERVER['HTTP_X_VIDERO_DEVICE'] ?? $_SERVER['HTTP_X_XPLAYER_DEVICE'] ?? '';
$nativePlatform = defined('XPLAYER_NATIVE_PLATFORM') ? XPLAYER_NATIVE_PLATFORM : 'android';
if (viewerPlatform() !== $nativePlatform || !preg_match('/\A[a-f0-9]{64}\z/', $device)) {
    androidResponse(['error' => 'شناسهٔ اپ معتبر نیست.'], 401);
}
$_COOKIE['xp_browser'] = $device;

try {
    $local = __DIR__ . '/config.local.php';
    $config = require is_file($local) ? $local : __DIR__ . '/config.example.php';
    if (nativeUpdateRequired($config, $nativePlatform)) {
        androidResponse(['error' => APP_UPDATE_MESSAGE], 426);
    }
    $db = openDatabase($config);
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? 'catalog';
    if ($action === 'activate' && $method === 'POST') {
        $body = json_decode(file_get_contents('php://input', false, null, 0, 2048), true);
        $key = $body['key'] ?? null;
        if (!is_string($key) || strlen($key) > 160 || trim($key) === '') {
            androidResponse(['error' => 'کلید لایسنس را وارد کنید.'], 400);
        }
        activate(trim($key));
        androidResponse(['ok' => true]);
    }
    if ($method !== 'GET') {
        androidResponse(['error' => 'روش درخواست پشتیبانی نمی‌شود.'], 405);
    }
    $browser = browserHash();
    claimLegacyAndroid($browser);
    if ($action === 'catalog') {
        $courses = [];
        $allowed = viewerLessonAccess($browser);
        foreach (viewerCourses($browser, $allowed) as $course) {
            $chapters = [];
            foreach ($course['chapters'] as $chapter) {
                $lessons = [];
                foreach ($chapter['lessons'] as $lesson) {
                    $lessons[] = [
                        'id' => (int) $lesson['id'], 'title' => $lesson['title'], 'description' => $lesson['description'],
                        'kind' => $lesson['kind'], 'allowed' => !empty($allowed[$lesson['id']]['can_play']),
                    ];
                }
                $chapters[] = ['id' => (int) $chapter['id'], 'title' => $chapter['title'], 'lessons' => $lessons];
            }
            $courses[] = [
                'id' => (int) $course['id'], 'title' => $course['title'], 'description' => $course['description'],
                'contact' => $course['contact'], 'chapters' => $chapters,
            ];
        }
        androidResponse(['courses' => $courses]);
    }
    if ($action !== 'lesson') androidResponse(['error' => 'درخواست پیدا نشد.'], 404);
    $lessonId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $lesson = $lessonId ? playback($lessonId) : null;
    if (!$lesson) androidResponse(['error' => 'دسترسی این جلسه فعال نیست.'], 403);
    $type = $lesson['kind'];
    if ($type === 'text') androidResponse(['kind' => 'text', 'body' => lessonText($lesson['source'])]);
    if ($type === 'link') androidResponse(['kind' => 'link', 'url' => $lesson['source']]);
    if ($type === 'video') androidResponse(['error' => 'ناشر باید این ویدئو را برای پخش محافظت‌شده دوباره آپلود کند.'], 422);
    $mark = lessonWatermark($lessonId);
    $allowRecording = (bool) ($lesson['allow_recording'] ?? false);
    if ($type === 'upload' && ($asset = hlsAsset($lesson['source']))) {
        $state = hlsRequest($config, 'GET', $asset)['state'] ?? 'failed';
        if (!in_array($state, ['ready', 'processing'], true)) $state = 'failed';
        $response = ['kind' => 'hls', 'state' => $state, 'watermark' => $mark, 'allow_recording' => $allowRecording];
        if ($state === 'ready') {
            $response += hlsPlaybackSession($config, $asset, isset($lesson['test_expires_at']) ? (int) $lesson['test_expires_at'] : null);
            $days = (int) ($lesson['offline_days'] ?? 0);
            if ($days > 0 && empty($lesson['test_expires_at'])) {
                $response['offline_checked_at'] = time();
                $response['offline_until'] = $response['offline_checked_at'] + $days * 86400;
            }
        }
        androidResponse($response);
    }
    androidResponse(['kind' => 'video', 'url' => '/?page=media&id=' . $lessonId,
        'watermark' => $mark, 'allow_recording' => $allowRecording]);
} catch (DomainException $error) {
    androidResponse(['error' => $error->getMessage()], 422);
} catch (Throwable $error) {
    error_log('Videro ' . $nativePlatform . ' API: ' . get_class($error) . ' (' . $error->getCode() . ')');
    androidResponse(['error' => 'سرویس فعلاً در دسترس نیست.'], 503);
}
