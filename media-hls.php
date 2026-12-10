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
            CURLOPT_TIMEOUT => $file !== null ? (int) ($settings['upload_timeout'] ?? 900) : 10,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $settings['api_key']],
        ]);
        if (!empty($settings['ca_file'])) {
            curl_setopt($connection, CURLOPT_CAINFO, $settings['ca_file']);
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
