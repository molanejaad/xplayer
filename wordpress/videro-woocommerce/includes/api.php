<?php
defined('ABSPATH') || exit;

function videro_settings(): array
{
    return array_replace(['key' => '', 'mark' => 'mobile', 'prefix' => 'c', 'cancel' => true], (array) get_option('videro_settings', []));
}

/**
 * Sends a request to Videro. 'status' is 0 when no answer came; 'message' says in Persian what is wrong, '' when nothing is.
 */
function videro_request(string $method, string $query, ?array $body = null): array
{
    $key = videro_settings()['key'];
    if ($key === '') return ['status' => 401, 'body' => [], 'message' => 'کلید اتصال ویدرو در تنظیمات افزونه وارد نشده است.'];
    $answer = wp_remote_request(VIDERO_API . '?' . $query, [
        'method' => $method,
        'timeout' => 15,
        'headers' => ['Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'],
        'body' => $body === null ? null : wp_json_encode($body, JSON_UNESCAPED_UNICODE),
    ]);
    if (is_wp_error($answer)) return ['status' => 0, 'body' => [], 'message' => 'سایت شما نتوانست به ویدرو وصل شود: ' . $answer->get_error_message()];
    $status = (int) wp_remote_retrieve_response_code($answer);
    $data = json_decode(wp_remote_retrieve_body($answer), true);
    if (!is_array($data)) return ['status' => 0, 'body' => [], 'message' => "جواب ویدرو خوانده نشد (وضعیت $status)."];
    if ($status === 200 || $status === 201) return ['status' => $status, 'body' => $data, 'message' => ''];
    $messages = [
        401 => 'کلید اتصال ویدرو درست نیست یا عوض شده است. کلید تازه را از پنل ویدرو بردارید و در تنظیمات افزونه بگذارید.',
        404 => 'این لایسنس در حساب ویدروی شما پیدا نشد.',
        409 => 'برای این سفارش قبلاً با مشخصات دیگری لایسنس ساخته شده است. آن را در پنل ویدرو ببینید.',
    ];
    return ['status' => $status, 'body' => $data, 'message' => (string) ($data['message'] ?? $messages[$status] ?? "ویدرو جواب نداد (وضعیت $status).")];
}

/** The account the key belongs to, asked again when $fresh. The answer is kept so that no page has to wait for it. */
function videro_account(bool $fresh = false): array
{
    if ($fresh) {
        $result = videro_request('GET', 'resource=account');
        $kept = (array) get_option('videro_account', []);
        $account = $result['message'] === '' ? $result['body'] : ['problem' => $result['message']] + $kept;
        if ($result['status'] !== 0) update_option('videro_account', $account, false);
        return $account + ['ok' => $result['message'] === ''];
    }
    return (array) get_option('videro_account', []);
}

/** The teacher's courses: id => title. Kept for ten minutes, and used as they were when Videro can't be reached. */
function videro_courses(bool $fresh = false): array
{
    $kept = (array) get_option('videro_courses', []);
    if (videro_settings()['key'] === '' || (!$fresh && ($kept['at'] ?? 0) > time() - 600)) return $kept['list'] ?? [];
    $result = videro_request('GET', 'resource=courses');
    if ($result['message'] !== '') return $kept['list'] ?? [];
    $list = [];
    foreach ($result['body']['courses'] ?? [] as $course) $list[(int) $course['id']] = (string) $course['title'];
    update_option('videro_courses', ['at' => time(), 'list' => $list], false);
    return $list;
}
