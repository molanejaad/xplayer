<?php

return [
    'dsn' => 'mysql:host=127.0.0.1;dbname=xplayer;charset=utf8mb4',
    'username' => 'root',
    'password' => 'ho8521tel',

    'storage' => __DIR__ . '/storage',
    'secure_cookies' => true,
    'publisher_signup' => false,
    'key_secret' => null,
    'player_origin' => 'https://app.videro.ir',
    'site_origin' => 'https://videro.ir', // main site, linked from the mini course page on the player host

    'media_ftps' => [
        'host' => 'https://video.videro.ir',
        'port' => 21,
        'directory' => 'xplayer-private',
        'username' => 'pz26144',
        'password' => 'Ho8521tel@',
        'ca_file' => null,
    ],

    'media_hls' => [
        'origin' => 'https://video.videro.ir',
        'api_key' => '147c164b01a5b0b03d3f655df5b1b6d750dc1d9043ccc7c11080c5917603b2ee',
        'signing_key' => 'c6da702be40b095ae1edcb7cb1ee64e7d83ea3df74db76d383a5dff233ba777c',
        'ca_file' => 'C:/php/certs/cacert.pem',
        'upload_timeout' => 1800,
    ],

    'app_releases' => [
        'optimizer' => ['download_url' => 'https://videro.ir/dl/Videro-Optimizer-Setup.exe'],
        // Every release is mandatory: raise minimum_version with the app's version, upload the file to /dl/ and paste its SHA-256
        // (android/build.ps1 and windows-player/build-setup.ps1 print these lines).
        'android' => ['minimum_version' => 4, 'download_url' => 'https://videro.ir/dl/Videro-Android-4.apk', 'sha256' => '2d5bc9c4ba61534bc512cf053dc12fe66d266a98edb7c4ddcb107a180151fc0b'],
        'windows' => ['minimum_version' => 4, 'download_url' => 'https://videro.ir/dl/Videro-Setup-4.exe', 'sha256' => 'eba5209148210f49100f34468167e812a4884c48f5080290f19783c147d27205'],
    ],

];