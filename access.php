<?php
declare(strict_types=1);

function playerOrigin(array $config): ?string
{
    $origin = $config['player_origin'] ?? '';
    return is_string($origin) && preg_match('~\Ahttps://[a-z0-9.-]+\z~i', $origin) ? $origin : null;
}

function onPlayerHost(array $config): bool
{
    $origin = playerOrigin($config);
    return $origin !== null &&
        strcasecmp($_SERVER['HTTP_HOST'] ?? '', (string) parse_url($origin, PHP_URL_HOST)) === 0;
}

function accessCookie(string $name, string $token, int $expires, array $config): void
{
    setcookie($name, $token, [
        'expires' => $expires,
        'path' => '/',
        'secure' => $config['secure_cookies'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function accessToken(mixed $value): string
{
    return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/', $value) ? $value : '';
}

function rememberPublisher(int $publisher, array $config, bool $existingSession = false): void
{
    $token = bin2hex(random_bytes(32));
    $now = time();
    $expires = $now + 365 * 86400;
    query('DELETE FROM publisher_logins WHERE publisher_id=? AND expires_at<=?', [$publisher, $now]);
    $previous = accessToken($_COOKIE['xp_publisher'] ?? null);
    if ($previous !== '') {
        query('DELETE FROM publisher_logins WHERE token_hash=?', [hash('sha256', $previous)]);
    }
    query('INSERT INTO publisher_logins (token_hash,publisher_id,expires_at) VALUES (?,?,?)',
        [hash('sha256', $token), $publisher, $expires]);
    accessCookie('xp_publisher', $token, $expires, $config);
    session_regenerate_id(true);
    $_SESSION['publisher'] = $publisher;
    $_SESSION['publisher_persistent'] = true;
    if (!$existingSession) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
}

function currentPublisher(array $config): int
{
    $sessionPublisher = (int) ($_SESSION['publisher'] ?? 0);
    $token = accessToken($_COOKIE['xp_publisher'] ?? null);
    if ($token !== '') {
        $publisher = (int) query('SELECT publisher_id FROM publisher_logins WHERE token_hash=? AND expires_at>?',
            [hash('sha256', $token), time()])->fetchColumn();
        if ($publisher) {
            if ($sessionPublisher !== $publisher) {
                session_regenerate_id(true);
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
            }
            $_SESSION['publisher'] = $publisher;
            $_SESSION['publisher_persistent'] = true;
            return $publisher;
        }
        accessCookie('xp_publisher', '', time() - 3600, $config);
    } elseif ($sessionPublisher && empty($_SESSION['publisher_persistent'])) {
        rememberPublisher($sessionPublisher, $config, true);
        return $sessionPublisher;
    }
    unset($_SESSION['publisher'], $_SESSION['publisher_persistent']);
    return 0;
}

function forgetPublisher(array $config): void
{
    $token = accessToken($_COOKIE['xp_publisher'] ?? null);
    if ($token !== '') {
        query('DELETE FROM publisher_logins WHERE token_hash=?', [hash('sha256', $token)]);
    }
    accessCookie('xp_publisher', '', time() - 3600, $config);
    $_SESSION = [];
    session_regenerate_id(true);
}

function redirectPlayer(array $config, bool $isPlayerHost): void
{
    $origin = playerOrigin($config);
    if ($origin === null || $_SERVER['REQUEST_METHOD'] !== 'GET') {
        return;
    }
    $args = ['page' => 'watch'];
    foreach (['id', 'course'] as $name) {
        if (isset($_GET[$name]) && is_string($_GET[$name]) && ctype_digit($_GET[$name])) {
            $args[$name] = $_GET[$name];
        }
    }
    if (!$isPlayerHost) {
        $browserToken = accessToken($_COOKIE['xp_browser'] ?? null);
        if ($browserToken !== '' && query('SELECT 1 FROM activations WHERE browser_hash=? LIMIT 1',
                [hash('sha256', $browserToken)])->fetchColumn()) {
            $handoff = bin2hex(random_bytes(32));
            $now = time();
            query('DELETE FROM player_handoffs WHERE expires_at<=?', [$now]);
            query('INSERT INTO player_handoffs (token_hash,browser_token,expires_at) VALUES (?,?,?)',
                [hash('sha256', $handoff), $browserToken, $now + 120]);
            $args['transfer'] = $handoff;
        }
        header('Location: ' . $origin . '/?' . http_build_query($args), true, 303);
        exit;
    }
    if (!isset($_GET['transfer'])) {
        return;
    }
    $handoff = accessToken($_GET['transfer']);
    if ($handoff !== '') {
        $browserToken = transaction(function () use ($handoff) {
            $hash = hash('sha256', $handoff);
            $transfer = row('SELECT browser_token,expires_at FROM player_handoffs WHERE token_hash=? FOR UPDATE', [$hash]);
            if (!$transfer) {
                return '';
            }
            query('DELETE FROM player_handoffs WHERE token_hash=?', [$hash]);
            if ((int) $transfer['expires_at'] <= time()) {
                return '';
            }
            $browserToken = $transfer['browser_token'];
            $source = hash('sha256', $browserToken);
            $current = browserHash();
            if ($current !== '' && $current !== $source) {
                query('INSERT IGNORE INTO activations (license_id,browser_hash,activated_at,platform)
                    SELECT license_id,?,activated_at,platform FROM activations WHERE browser_hash=?', [$source, $current]);
                query('DELETE FROM activations WHERE browser_hash=?', [$current]);
            }
            return $browserToken;
        });
        if ($browserToken !== '') {
            accessCookie('xp_browser', $browserToken, time() + 400 * 86400, $config);
        }
    }
    header('Location: /?' . http_build_query($args), true, 303);
    exit;
}
