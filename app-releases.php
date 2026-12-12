<?php
declare(strict_types=1);

function appRelease(array $config, string $platform): array
{
    $release = $config['app_releases'][$platform] ?? [];
    $minimum = filter_var($release['minimum_version'] ?? 1, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 2147483647],
    ]);
    $url = $release['download_url'] ?? null;
    $hash = $release['sha256'] ?? null;
    return [
        'minimum_version' => $minimum ?: 1,
        'download_url' => is_string($url) && filter_var($url, FILTER_VALIDATE_URL) &&
            parse_url($url, PHP_URL_SCHEME) === 'https' ? $url : null,
        'sha256' => is_string($hash) && preg_match('/\A[a-f0-9]{64}\z/', strtolower($hash)) ? strtolower($hash) : null,
        'build' => is_string($release['build_sha256'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/', strtolower($release['build_sha256'])) ?
            strtolower($release['build_sha256']) : null,
    ];
}

/** What an outdated app needs to update itself: the version it must reach, the installer and its SHA-256. */
function appUpdateInfo(array $config, string $platform): array
{
    $release = appRelease($config, $platform);
    return ['version' => $release['minimum_version'], 'url' => $release['download_url'], 'sha256' => $release['sha256']];
}

function nativeUpdateRequired(array $config, string $platform): bool
{
    $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $pattern = match ($platform) {
        'android' => '~(?:^|\s)(?:Videro|XPlayer)Android/([0-9]+)(?:\s|$)~',
        'windows' => '~(?:^|\s)(?:Videro|XPlayer)Windows/([0-9]+)(?:\s|$)~',
        default => null,
    };
    return $pattern !== null && preg_match($pattern, $agent, $matches) === 1 &&
        (int) $matches[1] < appRelease($config, $platform)['minimum_version'];
}

/**
 * Whether the app calling isn't the released build: Android sends its signing certificate's SHA-256, Windows its
 * program file's. A changed or re-signed copy is told to update, which puts the released one back.
 */
function nativeBuildRejected(array $config, string $platform): bool
{
    $expected = appRelease($config, $platform)['build'];
    return $expected !== null && !hash_equals($expected, strtolower((string) ($_SERVER['HTTP_X_VIDERO_BUILD'] ?? '')));
}

const APP_UPDATE_MESSAGE = 'برای ادامه، ویدرو را به‌روزرسانی کن.';
