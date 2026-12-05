<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/app.php';
require __DIR__ . '/otp.php';

if ($argc !== 3 || !filter_var($argv[1], FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php publisher-mobile.php legacy-email@example.com 09123456789\n");
    exit(2);
}
try {
    $mobile = normalizeMobile($argv[2]);
    $local = __DIR__ . '/config.local.php';
    $config = require is_file($local) ? $local : __DIR__ . '/config.example.php';
    $db = new PDO($config['dsn'], $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    transaction(function () use ($argv, $mobile) {
        $account = row('SELECT id,mobile FROM publishers WHERE email=? FOR UPDATE', [strtolower($argv[1])]);
        if (!$account || ($account['mobile'] !== null && $account['mobile'] !== $mobile)) {
            throw new DomainException('Legacy publisher was not found or already has a different mobile.');
        }
        query('UPDATE publishers SET mobile=? WHERE id=?', [$mobile, $account['id']]);
    });
    fwrite(STDOUT, "Mobile linked to the existing publisher.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, ($exception instanceof DomainException ? $exception->getMessage() :
        'Could not link mobile. Check the migration and verify that this mobile is not already assigned.') . PHP_EOL);
    exit(1);
}
