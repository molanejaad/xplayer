<?php
declare(strict_types=1);

function otpDigits(string $value): string
{
    return strtr($value, [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ]);
}

function normalizeMobile(string $value): string
{
    $mobile = preg_replace('/[\s\x{200e}\x{200f}-]+/u', '', otpDigits(trim($value)));
    $mobile = preg_replace('/\A(?:\+98|0098|98)(?=9\d{9}\z)/', '0', $mobile ?? '');
    if (!preg_match('/\A09\d{9}\z/', $mobile)) {
        throw new DomainException('شمارهٔ همراه ایران را وارد کنید.');
    }
    return $mobile;
}

function smsSettings(): array
{
    $local = __DIR__ . '/config/sms.local.php';
    $defaults = require __DIR__ . '/config/sms.php';
    return is_file($local) ? array_replace($defaults, require $local) : $defaults;
}

final class SmsDeliveryException extends DomainException
{
    public function __construct(string $message, public bool $rejected, public string $detail = '')
    {
        parent::__construct($message);
    }
}

/** Sends a ready-made text of the SMS panel; $text fills its blanks, separated by semicolons. The login code's text unless $body names another. */
function sendPublisherSms(string $mobile, string $text, array $settings, ?int $body = null): void
{
    $curl = curl_init($settings['sms_url']);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'username' => $settings['sms_user'],
            'password' => $settings['sms_pass'],
            'to' => $mobile,
            'bodyId' => $body ?? $settings['sms_body_id'],
            'text' => $text,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $answer = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $errorNumber = curl_errno($curl);
    curl_close($curl);
    $result = is_string($answer) ? json_decode($answer, true, 16, JSON_BIGINT_AS_STRING) : null;
    $providerStatus = filter_var($result['RetStatus'] ?? null, FILTER_VALIDATE_INT);
    $value = $result['Value'] ?? '';
    $receipt = is_string($value) || is_int($value) ? (string) $value : '';
    if ($status < 200 || $status >= 300 || $providerStatus !== 1 || !preg_match('/\A[1-9]\d*\z/', $receipt)) {
        $providerError = preg_match('/\A(?:0|-\d{1,5})\z/', $receipt) ? ", provider code $receipt" : '';
        $detail = "HTTP $status, cURL $errorNumber, API " . ($providerStatus === false ? 'unknown' : $providerStatus) . $providerError;
        $rejected = $errorNumber === 0 && $status >= 200 && $status < 300
            && (($providerStatus !== false && $providerStatus !== 1) || $providerError !== '');
        $message = $rejected
            ? 'سرویس پیامک درخواست ارسال کد را نپذیرفت. دوباره تلاش کنید.'
            : 'وضعیت ارسال پیامک مشخص نیست. اگر کد نرسید، پس از پایان زمان انتظار دوباره درخواست دهید.';
        throw new SmsDeliveryException($message, $rejected, $detail);
    }
}

function useOtpAllowance(string $actor, int $bucket, int $limit, string $full = 'سقف ارسال کد در این ساعت تکمیل شده است.'): void
{
    query('INSERT INTO publisher_otp_limits (actor,hour_bucket,requests) VALUES (?,?,0)
        ON DUPLICATE KEY UPDATE requests=requests', [$actor, $bucket]);
    $updated = query('UPDATE publisher_otp_limits SET requests=requests+1
        WHERE actor=? AND hour_bucket=? AND requests<?', [$actor, $bucket, $limit]);
    if ($updated->rowCount() !== 1) {
        throw new DomainException($full);
    }
}

/**
 * The code is derived from a server secret and the stored challenge, so it never depends on the
 * browser session. If one request runs twice (double click, retried POST), the second run reuses the
 * same challenge, so both SMS carry the same code. An explicit resend always makes a new code.
 */
function publisherOtpCode(string $mobile, string $challenge, int $digits): string
{
    $secret = licenseKey('publisher-otp', true);
    $number = hexdec(substr(hash_hmac('sha256', $mobile . '|' . $challenge, $secret), 0, 13)) % (10 ** $digits);
    return str_pad((string) $number, $digits, '0', STR_PAD_LEFT);
}

function requestPublisherOtp(string $mobile, ?string $name, string $page, array $settings, bool $resend = false): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $host = parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    $test = $settings['sms_test_show_code'] === true && in_array($ip, ['127.0.0.1', '::1'], true)
        && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
    if (!$test) {
        $problems = [];
        if (!$settings['sms_user'] || !$settings['sms_pass']) {
            $problems[] = 'Missing SMS credentials in config/sms.local.php or XPLAYER_SMS_USER / XPLAYER_SMS_PASS';
        }
        if (!function_exists('curl_init')) {
            $problems[] = 'PHP cURL is unavailable (loaded ini: ' . (php_ini_loaded_file() ?: 'none') . ')';
        }
        if ($problems) {
            error_log('Videro SMS setup: ' . implode(' | ', $problems));
            throw new DomainException('سرویس ارسال کد هنوز تنظیم نشده است.');
        }
    }
    $digits = max(4, min(8, (int) $settings['code_digits']));
    $now = time();
    $ttl = max(1, (int) $settings['code_ttl']);
    // send: whether this request should send an SMS; fresh: whether the challenge is new.
    [$challenge, $send, $fresh] = transaction(function () use ($mobile, $ip, $now, $ttl, $settings, $resend) {
        query("INSERT INTO publisher_otps (mobile,challenge,code_hash,requested_at,expires_at) VALUES (?,'','',0,0)
            ON DUPLICATE KEY UPDATE mobile=mobile", [$mobile]);
        $otp = row('SELECT * FROM publisher_otps WHERE mobile=? FOR UPDATE', [$mobile]);
        $recent = (int) $otp['requested_at'] + (int) $settings['resend_after'] > $now;
        $live = $otp['challenge'] !== '' && ($otp['sent'] ? (int) $otp['expires_at'] > $now : $recent);
        if ($resend && $recent) {
            $wait = (int) $otp['requested_at'] + (int) $settings['resend_after'] - $now;
            throw new DomainException("تا درخواست مجدد کد $wait ثانیه باقی مانده است.");
        }
        if (!$resend && $live && $recent) {
            return [$otp['challenge'], false, false]; // the same request ran twice: the SMS is already on its way
        }
        $bucket = intdiv($now, 3600);
        useOtpAllowance('m:' . $mobile, $bucket, (int) $settings['max_per_mobile_hour']);
        useOtpAllowance('i:' . hash('sha256', $ip), $bucket, (int) $settings['max_per_ip_hour']);
        $challenge = bin2hex(random_bytes(16));
        query("UPDATE publisher_otps SET challenge=?,code_hash='',requested_at=?,expires_at=0,attempts=0,sent=0 WHERE mobile=?",
            [$challenge, $now, $mobile]);
        return [$challenge, true, true];
    });
    $code = publisherOtpCode($mobile, $challenge, $digits);
    if ($send && !$test) {
        try {
            sendPublisherSms($mobile, $code, $settings);
        } catch (SmsDeliveryException $exception) {
            error_log('Videro SMS rejected: ' . $exception->detail);
            if ($exception->rejected && $fresh) {
                query("UPDATE publisher_otps SET requested_at=0,challenge='' WHERE mobile=? AND challenge=? AND sent=0",
                    [$mobile, $challenge]);
            }
            throw $exception;
        }
    }
    if ($send) {
        query('UPDATE publisher_otps SET sent=1,expires_at=? WHERE mobile=? AND challenge=?', [time() + $ttl, $mobile, $challenge]);
    }
    $previous = $_SESSION['publisher_otp'] ?? null;
    $_SESSION['publisher_otp'] = [
        'mobile' => $mobile, 'name' => $name, 'page' => $page, 'challenge' => $challenge,
        'digits' => $digits, 'resend_at' => $send ? $now + (int) $settings['resend_after'] : (int) ($previous['resend_at'] ?? $now),
        'test_code' => $test ? $code : null,
    ];
}

/** Checks the code typed in a form and throws what to tell the user when it isn't right. */
function confirmPublisherOtp(array $pending, array $settings): void
{
    // Pasted codes often carry spaces or invisible direction marks: keep digits only.
    $code = preg_replace('/\D+/', '', otpDigits(field('code', 40)));
    if (strlen($code) !== (int) $pending['digits']) {
        throw new DomainException('کد تأیید ' . strtr((string) $pending['digits'], ['5' => '۵', '4' => '۴', '6' => '۶']) . ' رقمی است؛ همهٔ رقم‌ها را وارد کنید.');
    }
    $result = verifyPublisherOtp($pending, $code, $settings);
    if ($result !== 'ok') {
        throw new DomainException(match ($result) {
            'expired' => 'این کد دیگر معتبر نیست؛ یا زمانش تمام شده یا کد تازه‌تری درخواست شده. کد آخرین پیامک را وارد کنید یا «ارسال مجدد» را بزنید.',
            'locked' => 'تعداد تلاش‌ها زیاد بود. «ارسال مجدد» را بزنید و کد تازه را وارد کنید.',
            default => 'کد وارد شده درست نیست. کد آخرین پیامک را دوباره وارد کنید.',
        });
    }
}

/** Returns ok, wrong, expired or locked. Checks against the mobile's current code, not the browser session. */
function verifyPublisherOtp(array $pending, string $code, array $settings): string
{
    return transaction(function () use ($pending, $code, $settings) {
        $otp = row('SELECT * FROM publisher_otps WHERE mobile=? FOR UPDATE', [$pending['mobile']]);
        if (!$otp || !$otp['sent'] || $otp['challenge'] === '' || (int) $otp['expires_at'] <= time()) {
            return 'expired';
        }
        if ((int) $otp['attempts'] >= (int) $settings['max_attempts']) {
            return 'locked';
        }
        $expected = publisherOtpCode($pending['mobile'], $otp['challenge'], strlen($code));
        if (strlen($code) !== (int) $pending['digits'] || !hash_equals($expected, $code)) {
            query('UPDATE publisher_otps SET attempts=attempts+1 WHERE mobile=?', [$pending['mobile']]);
            return 'wrong';
        }
        query("UPDATE publisher_otps SET sent=0,challenge='',code_hash='' WHERE mobile=?", [$pending['mobile']]);
        return 'ok';
    });
}

