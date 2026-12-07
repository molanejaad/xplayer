<?php
return [
    'dsn' => 'mysql:host=127.0.0.1;dbname=xplayer;charset=utf8mb4',
    'username' => 'root',
    'password' => '',
    'storage' => __DIR__ . '/storage',
    'media_hls' => null, // Private Ubuntu video server. See README.
    'media_ftps' => null, // See README for configuring private remote video storage.
    'secure_cookies' => false,
    'player_origin' => null, // Production: https://app.xplayer.ir
    'publisher_signup' => true,
    'key_secret' => null, // Optional 64-character hexadecimal deployment secret.
];
