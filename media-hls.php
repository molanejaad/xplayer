<?php
declare(strict_types=1);

function hlsAsset(string $source): ?string
{
    return preg_match('/\Ahls:([a-f0-9]{48})\z/', $source, $matches) ? $matches[1] : null;
}

function hlsSettings(array $config): array
{
    $settings = $config['media_hls'] ?? [];
    if (!preg_match('~\Ahttps://[a-z0-9.-]+\z~i', $settings['origin'] ?? '') ||
        !preg_match('/\A[a-f0-9]{64}\z/', $settings['api_key'] ?? '') ||
        !preg_match('/\A[a-f0-9]{64}\z/', $settings['signing_key'] ?? '')) {
        throw new DomainException('اتصال به سرور ویدئو تنظیم نشده است.');
    }
    return $settings;
}

function hlsRequest(array $config, string $method, string $asset, ?string $file = null): array
{
    $settings = hlsSettings($config);
    $connection = curl_init($settings['origin'] . '/_upload/' . $asset);
    $input = null;
    try {
        curl_setopt_array($connection, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $file !== null ? (int) ($settings['upload_timeout'] ?? 900) : ($method === 'POST' ? 45 : 10),
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $settings['api_key']],
        ]);
        if (!empty($settings['ca_file'])) {
            curl_setopt($connection, CURLOPT_CAINFO, $settings['ca_file']);
        }
        if ($method === 'POST') {
            curl_setopt($connection, CURLOPT_POSTFIELDS, '');
        }
        if ($file !== null) {
            $input = fopen($file, 'rb');
            if (!$input) {
                throw new DomainException('خواندن فایل موقت آپلود ممکن نیست.');
            }
            curl_setopt_array($connection, [
                CURLOPT_UPLOAD => true,
                CURLOPT_INFILE => $input,
                CURLOPT_INFILESIZE => fstat($input)['size'],
            ]);
        }
        $body = curl_exec($connection);
        $status = curl_getinfo($connection, CURLINFO_RESPONSE_CODE);
        if ($method === 'GET' && $status === 404) {
            return ['state' => 'failed'];
        }
        if ($body === false || $status < 200 || $status >= 300) {
            error_log('Videro HLS ' . $method . ' HTTP ' . $status . ', cURL ' . curl_errno($connection));
            if ($method === 'POST' && in_array($status, [404, 409, 422], true)) {
                $reason = $status === 422 ? json_decode((string) $body, true)['reason'] ?? '' : '';
                throw new DomainException(match (true) {
                    $status === 404 => 'فایل این آپلود روی سرور ویدئو نیست یا مهلتش تمام شده است. ویدئو را دوباره آپلود کنید.',
                    $status === 409 => 'فایل ویدئو کامل نرسیده است. دوباره «افزودن قسمت» را بزنید تا ادامه پیدا کند.',
                    $reason === 'codec' => 'فرمت این ویدئو قابل پخش نیست. آن را با Videro Optimizer خروجی بگیرید و دوباره آپلود کنید.',
                    $reason === 'duration' => 'مدت ویدئو باید حداکثر ۴ ساعت باشد.',
                    default => 'این فایل، ویدئوی MP4 سالم نیست. آن را با Videro Optimizer خروجی بگیرید و دوباره آپلود کنید.',
                });
            }
            throw new DomainException(match ($status) {
                413 => 'حجم فایل از سقف سرور ویدئو بیشتر است.',
                507 => 'فضای آزاد سرور ویدئو کافی نیست.',
                default => 'ارتباط با سرور ویدئو برقرار نشد.',
            });
        }
        return json_decode($body, true) ?? [];
    } finally {
        curl_close($connection);
        if (is_resource($input)) {
            fclose($input);
        }
    }
}

function hlsPlaybackSession(array $config, string $asset, ?int $licenseExpiry = null): array
{
    $settings = hlsSettings($config);
    $expires = time() + 600;
    if ($licenseExpiry !== null) $expires = min($expires, $licenseExpiry);
    $signature = hash_hmac('sha256', "$asset:$expires", hex2bin($settings['signing_key']));
    $path = $settings['origin'] . '/hls/' . $asset . '/';
    return ['session' => $path . 'session', 'token' => "$expires.$signature", 'playlist' => $path . 'index.m3u8'];
}

const HLS_UPLOAD_SECONDS = 86400;

function hlsUploadSignature(array $settings, string $asset, int $expires, int $size): string
{
    return hash_hmac('sha256', "upload:$asset:$expires:$size", hex2bin($settings['signing_key']));
}

/** Lets the publisher's browser send one file of exactly this size straight to the video server. */
function hlsUploadPermit(array $config, int $size): array
{
    $settings = hlsSettings($config);
    $asset = bin2hex(random_bytes(24));
    $expires = time() + HLS_UPLOAD_SECONDS;
    return ['asset' => $asset, 'url' => $settings['origin'] . '/upload/' . $asset, 'expires' => $expires,
        'permit' => "$expires.$size." . hlsUploadSignature($settings, $asset, $expires, $size)];
}

/** The asset a lesson form names after a direct upload, once its permit proves that this site issued it. */
function hlsUploadedAsset(array $config): ?string
{
    $asset = $_POST['uploaded_asset'] ?? '';
    if ($asset === '' || empty($config['media_hls'])) return null;
    $permit = $_POST['uploaded_permit'] ?? '';
    if (!is_string($asset) || !preg_match('/\A[a-f0-9]{48}\z/', $asset) || !is_string($permit) ||
        !preg_match('/\A(\d{1,12})\.(\d{1,13})\.([a-f0-9]{64})\z/', $permit, $part) || (int) $part[1] <= time() ||
        !hash_equals(hlsUploadSignature(hlsSettings($config), $asset, (int) $part[1], (int) $part[2]), $part[3])) {
        throw new DomainException('مهلت این آپلود تمام شده است. ویدئو را دوباره آپلود کنید.');
    }
    if (row('SELECT 1 FROM lessons WHERE source=?', ['hls:' . $asset])) {
        throw new DomainException('این ویدئو قبلاً ثبت شده است. صفحه را تازه کنید.');
    }
    return $asset;
}

/** The file size inside the permit that hlsUploadedAsset() has just checked. */
function hlsPermitSize(): int
{
    return (int) (explode('.', $_POST['uploaded_permit'])[1] ?? 0);
}

/** Has the video server check a directly uploaded file and queue it. Returns its length in seconds. */
function hlsFinishUpload(array $config, string $asset): int
{
    return (int) (hlsRequest($config, 'POST', $asset)['duration'] ?? 0);
}

function queueHlsDeletion(string $asset): void
{
    query('INSERT IGNORE INTO hls_deletions (asset) VALUES (?)', [$asset]);
}

function finishHlsDeletion(array $config, string $asset): void
{
    try {
        hlsRequest($config, 'DELETE', $asset);
        query('DELETE FROM hls_deletions WHERE asset=?', [$asset]);
    } catch (DomainException $exception) {
        error_log('Videro HLS remote deletion pending: ' . $asset);
    }
}
