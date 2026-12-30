<?php
declare(strict_types=1);
require __DIR__ . '/app.php';
require __DIR__ . '/view-helpers.php';
require __DIR__ . '/licenses.php';
require __DIR__ . '/bulk-licenses.php';
require __DIR__ . '/media-hls.php';
require __DIR__ . '/app-releases.php';
require __DIR__ . '/announcements.php';
require __DIR__ . '/questions.php';
require __DIR__ . '/tickets.php';
require __DIR__ . '/chats.php';
require __DIR__ . '/app-features.php';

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
    $dev = __DIR__ . '/config.dev.php'; // git-ignored, local development only, as in index.php
    $config = require is_file($dev) ? $dev : (is_file($local) ? $local : __DIR__ . '/config.example.php');
    if (nativeUpdateRequired($config, $nativePlatform) || nativeBuildRejected($config, $nativePlatform)) {
        // Every release is mandatory: the app shows an update screen and installs the file below.
        androidResponse(['error' => APP_UPDATE_MESSAGE, 'update' => appUpdateInfo($config, $nativePlatform)], 426);
    }
    $db = openDatabase($config);
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? 'catalog';
    if ($action === 'activate' && $method === 'POST') {
        $body = json_decode(file_get_contents('php://input', false, null, 0, 2048), true);
        $key = $body['key'] ?? null;
        if (!is_string($key) || strlen($key) > 200 || trim($key) === '') {
            androidResponse(['error' => 'کلید لایسنس را وارد کنید.'], 400);
        }
        activate(trim($key));
        androidResponse(['ok' => true]);
    }
    if ($action === 'ping' && $method === 'POST') {
        // Watch time for the publisher dashboard, like the web player: seconds actually played, at most about a minute per call.
        $body = json_decode(file_get_contents('php://input', false, null, 0, 1024), true);
        $lessonId = filter_var($body['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $seconds = max(0, min(65, (int) ($body['seconds'] ?? 0)));
        $plays = empty($body['start']) ? 0 : 1;
        $media = $lessonId ? playback($lessonId) : null;
        if ($media && $media['grant_license_id'] && ($seconds || $plays)) {
            query('INSERT INTO lesson_views (license_id,lesson_id,day,platform,plays,seconds) VALUES (?,?,CURDATE(),?,?,?)
                ON DUPLICATE KEY UPDATE plays=plays+VALUES(plays),seconds=seconds+VALUES(seconds)',
                [(int) $media['grant_license_id'], $lessonId, $nativePlatform, $plays, $seconds]);
        }
        androidResponse(['ok' => true]);
    }
    if (($action === 'exam_start' || $action === 'exam_submit') && $method === 'POST') {
        $body = json_decode(file_get_contents('php://input', false, null, 0, 65536), true);
        $lessonId = filter_var($body['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $action === 'exam_start' ? startExam($lessonId, browserHash())
            : submitExam($lessonId, browserHash(), (int) ($body['attempt'] ?? 0), is_array($body['answers'] ?? null) ? $body['answers'] : []);
        $lesson = playback($lessonId);
        if (!$lesson || $lesson['kind'] !== 'exam') androidResponse(['error' => 'دسترسی این آزمون فعال نیست.'], 403);
        androidResponse(examPayload($lesson, browserHash()));
    }
    appFeatures($config, $method, is_string($action) ? $action : '');
    if ($method !== 'GET') {
        androidResponse(['error' => 'روش درخواست پشتیبانی نمی‌شود.'], 405);
    }
    if ($action === 'exam_image') {
        sendExamImage($config, (int) ($_GET['id'] ?? 0), max(0, (int) ($_GET['q'] ?? 0)), null);
    }
    $browser = browserHash();
    claimLegacyAndroid($browser);
    if ($action === 'catalog') {
        $courses = [];
        $allowed = viewerLessonAccess($browser);
        $fresh = freshAnswers($browser);
        $chats = freshChats($browser);
        foreach (viewerCourses($browser, $allowed) as $course) {
            $chapters = [];
            foreach ($course['chapters'] as $chapter) {
                $lessons = [];
                foreach ($chapter['lessons'] as $lesson) {
                    // A lesson behind a required exam the viewer has not passed explains why it is closed.
                    $lessons[] = [
                        'id' => (int) $lesson['id'], 'title' => $lesson['title'],
                        'description' => $course['closed'] ? '' : (!empty($lesson['exam_lock']) ? 'این قسمت بعد از قبولی در آزمون «' . $lesson['exam_lock'] . '» باز می‌شود.' : $lesson['description']),
                        'kind' => $lesson['kind'], 'allowed' => $open = !empty($allowed[$lesson['id']]['can_play']),
                        'questions' => $open && !databaseUpgradeError() && lessonTakesQuestions($lesson), 'fresh' => $open && isset($fresh[(int) $lesson['id']]),
                    ];
                }
                $chapters[] = ['id' => (int) $chapter['id'], 'title' => $chapter['title'], 'lessons' => $lessons];
            }
            $courses[] = [
                'id' => (int) $course['id'], 'title' => $course['title'],
                // The apps show this on the course page and 'contact' (appCourseExtras) on a closed lesson.
                'description' => $course['closed'] ? COURSE_CLOSED_MESSAGE : $course['description'],
                'support' => $course['support'] ?? '', 'cover' => coverUrl($config, (int) $course['id']), 'chapters' => $chapters,
            ] + appCourseExtras($course, $browser, $chats);
        }
        androidResponse(['courses' => $courses, 'announcements' => appAnnouncements($config, $browser)]);
    }
    if ($action !== 'lesson') androidResponse(['error' => 'درخواست پیدا نشد.'], 404);
    $lessonId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $free = freeTokenParam(); // a lesson of a free mini course needs its link, not a license
    $lesson = $lessonId ? ($free !== '' ? freePlayback($lessonId, $free) : playback($lessonId)) : null;
    if (!$lesson) {
        $closed = $lessonId && !databaseUpgradeError() && lessonClosed($lessonId, $free);
        androidResponse(['error' => $free !== '' ? ($closed ? MINI_CLOSED_MESSAGE : 'این مینی‌دوره دیگر در دسترس نیست.')
            : ($closed ? COURSE_CLOSED_MESSAGE : 'دسترسی این جلسه فعال نیست.')], 403);
    }
    $type = $lesson['kind'];
    if ($type === 'exam') androidResponse(examPayload($lesson, $browser));
    if ($type === 'text') androidResponse(['kind' => 'text', 'body' => lessonText($lesson['source'])]);
    if ($type === 'link') androidResponse(['kind' => 'link', 'url' => $lesson['source']]);
    if ($type === 'video') androidResponse(['error' => 'ناشر باید این ویدئو را برای پخش محافظت‌شده دوباره آپلود کند.'], 422);
    $mark = $free !== '' ? null : lessonWatermark($lessonId);
    // The apps still read allow_recording. No license may allow it any more, whatever an old one has saved.
    if ($type === 'upload' && ($asset = hlsAsset($lesson['source']))) {
        $state = hlsRequest($config, 'GET', $asset)['state'] ?? 'failed';
        if (!in_array($state, ['ready', 'processing'], true)) $state = 'failed';
        $response = ['kind' => 'hls', 'state' => $state, 'watermark' => $mark, 'allow_recording' => false];
        if ($state === 'ready') {
            $response += hlsPlaybackSession($config, $asset, isset($lesson['test_expires_at']) ? (int) $lesson['test_expires_at'] : null);
            $days = (int) ($lesson['offline_days'] ?? 0);
            if ($days > 0 && empty($lesson['test_expires_at'])) {
                $response['offline_checked_at'] = time();
                $response['offline_until'] = $response['offline_checked_at'] + $days * 86400;
                // Saved videos stop when the course itself would.
                $closes = coursesCloseAt((int) $lesson['course_id']);
                if ($closes !== null) $response['offline_until'] = max($response['offline_checked_at'], min($response['offline_until'], $closes));
            }
        }
        androidResponse($response);
    }
    androidResponse(['kind' => 'video', 'url' => '/?page=media&id=' . $lessonId . ($free !== '' ? '&c=' . $free : ''),
        'watermark' => $mark, 'allow_recording' => false]);
} catch (DomainException $error) {
    androidResponse(['error' => $error->getMessage()], 422);
} catch (Throwable $error) {
    // No error_log here: on IIS any logged line turns the JSON reply into an HTML 500 page.
    androidResponse(['error' => 'سرویس فعلاً در دسترس نیست.'], 503);
}
