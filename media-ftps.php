<?php
declare(strict_types=1);

function mediaFtps(array $config): array
{
    $ftps = $config['media_ftps'] ?? null;
    if (!$ftps || !function_exists('curl_init') ||
        !preg_match('/\A[a-z0-9][a-z0-9.-]*\z/i', $ftps['host'] ?? '') ||
        empty($ftps['username']) || empty($ftps['password']) ||
        !preg_match('~\A(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\z~', $ftps['directory'] ?? '') ||
        (!empty($ftps['ca_file']) && !is_file($ftps['ca_file']))) {
        throw new DomainException('تنظیمات اتصال به فضای خصوصی هاست دانلود کامل نیست.');
    }
    return $ftps;
}

function ftpsHandle(array $ftps, string $key = ''): CurlHandle
{
    if ($key !== '' && !preg_match('/\A[a-f0-9]{48}\.mp4\z/', $key)) {
        throw new DomainException('شناسهٔ فایل نامعتبر است.');
    }
    $port = (int) ($ftps['port'] ?? 21);
    $curl = curl_init("ftp://{$ftps['host']}:$port/{$ftps['directory']}/$key");
    curl_setopt_array($curl, [
        CURLOPT_PROTOCOLS => CURLPROTO_FTP,
        CURLOPT_USE_SSL => CURLUSESSL_ALL,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERNAME => $ftps['username'],
        CURLOPT_PASSWORD => $ftps['password'],
        CURLOPT_FTP_SKIP_PASV_IP => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_LOW_SPEED_LIMIT => 1024,
        CURLOPT_LOW_SPEED_TIME => 60,
        CURLOPT_RETURNTRANSFER => true,
    ]);
    if (!empty($ftps['ca_file'])) {
        curl_setopt($curl, CURLOPT_CAINFO, $ftps['ca_file']);
    }
    return $curl;
}

function removeVideo(string $source, array $config): void
{
    if (!str_starts_with($source, 'ftps:')) {
        $path = $config['storage'] . '/' . basename($source);
        if (is_file($path) && !@unlink($path)) {
            error_log('XPlayer could not remove a deleted lesson file.');
        }
        return;
    }
    $key = substr($source, 5);
    if (!preg_match('/\A[a-f0-9]{48}\.mp4\z/', $key)) {
        return;
    }
    try {
        $curl = ftpsHandle(mediaFtps($config));
        curl_setopt_array($curl, [CURLOPT_NOBODY => true, CURLOPT_POSTQUOTE => ['DELE ' . $key]]);
        if (curl_exec($curl) === false) {
            error_log('XPlayer FTPS delete failed: ' . curl_errno($curl));
        }
    } catch (DomainException $error) {
        error_log('XPlayer FTPS delete unavailable: ' . $error->getMessage());
    }
}

function storeFtpsVideo(string $file, string $key, array $config): string
{
    $curl = ftpsHandle(mediaFtps($config), $key);
    $handle = fopen($file, 'rb');
    if (!$handle) {
        throw new DomainException('خواندن فایل موقت آپلود ممکن نیست.');
    }
    $size = fstat($handle)['size'];
    curl_setopt_array($curl, [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $handle, CURLOPT_INFILESIZE => $size]);
    $transferred = curl_exec($curl);
    fclose($handle);
    $source = 'ftps:' . $key;
    if ($transferred === false) {
        error_log('XPlayer FTPS upload failed: ' . curl_errno($curl));
        removeVideo($source, $config);
        throw new DomainException('انتقال فایل به هاست دانلود انجام نشد.');
    }
    return $source;
}

function streamFtpsVideo(string $key, array $config): never
{
    session_write_close();
    $ftps = mediaFtps($config);
    $curl = ftpsHandle($ftps, $key);
    curl_setopt($curl, CURLOPT_NOBODY, true);
    $result = curl_exec($curl);
    $size = (int) curl_getinfo($curl, CURLINFO_CONTENT_LENGTH_DOWNLOAD_T);
    if ($result === false || $size < 1) {
        $error = curl_errno($curl);
        error_log("XPlayer FTPS stat failed: $error");
        http_response_code($error === CURLE_REMOTE_FILE_NOT_FOUND ? 404 : 502);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
        videoRange($size);
        exit;
    }
    // Validate the requested range before opening the data connection.
    [$start, $end] = videoRange($size);
    $remaining = $end - $start + 1;
    $curl = ftpsHandle($ftps, $key);
    curl_setopt_array($curl, [
        CURLOPT_RANGE => "$start-$end",
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$remaining): int {
            if (connection_aborted() || $remaining <= 0) {
                return 0;
            }
            $length = min(strlen($chunk), $remaining);
            echo substr($chunk, 0, $length);
            $remaining -= $length;
            return $length;
        },
    ]);
    if (curl_exec($curl) === false && $remaining > 0 && !connection_aborted()) {
        error_log('XPlayer FTPS playback failed: ' . curl_errno($curl));
        if (!headers_sent()) {
            header_remove('Content-Length');
            header_remove('Content-Range');
            http_response_code(502);
        }
    }
    exit;
}
