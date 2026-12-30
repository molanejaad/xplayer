<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/app.php';
require __DIR__ . '/media-hls.php';
require __DIR__ . '/otp.php';
require __DIR__ . '/tickets.php';
$config = require __DIR__ . '/config.local.php';
$db = openDatabase($config);
foreach (query('SELECT asset FROM hls_deletions ORDER BY asset LIMIT 100')->fetchAll(PDO::FETCH_COLUMN) as $asset) {
    finishHlsDeletion($config, $asset);
}
walletMaintenance($config);
