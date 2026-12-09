<?php
declare(strict_types=1);

function appRelease(array $config, string $platform): array
{
    $release = $config['app_releases'][$platform] ?? [];
    $minimum = filter_var($release['minimum_version'] ?? 1, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 2147483647],
    ]);
    $url = $release['download_url'] ?? null;
    return [
        'minimum_version' => $minimum ?: 1,
        'download_url' => is_string($url) && filter_var($url, FILTER_VALIDATE_URL) &&
            parse_url($url, PHP_URL_SCHEME) === 'https' ? $url : null,
    ];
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

const APP_UPDATE_MESSAGE = 'برای ادامه، ویدرو را به‌روزرسانی کن.';
