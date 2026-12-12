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
        'android' => ['minimum_version' => 2, 'download_url' => 'https://videro.ir/dl/Videro-Android-2.apk', 'sha256' => 'e2e56b0a2e1c9a4b615b03a01eefa0a273d61fd37abf91f89a7ac1aec22389c7'],
        'windows' => ['minimum_version' => 2, 'download_url' => 'https://videro.ir/dl/Videro-Setup-2.exe', 'sha256' => 'f4bdba4200de2375b3de54ca0604d148a4e065d12850c9c4b403355fd13f2b86'],
    ],

];