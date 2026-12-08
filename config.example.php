<?php
return [
    'dsn' => 'mysql:host=127.0.0.1;dbname=xplayer;charset=utf8mb4',
    'username' => 'root',
    'password' => 'ho8521tel',
    'storage' => __DIR__ . '/storage',
    'media_ftps' => null, // See README for configuring private remote video storage.
    'secure_cookies' => false,
    'publisher_signup' => true,
    'app_releases' => [
        'android' => ['minimum_version' => 1, 'download_url' => null],
        'windows' => ['minimum_version' => 1, 'download_url' => null],
    ],
    'key_secret' => null, // Optional 64-character hexadecimal deployment secret.
];
