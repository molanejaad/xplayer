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
        'android' => ['minimum_version' => 6, 'download_url' => 'https://videro.ir/dl/Videro-Android-6.apk', 'sha256' => '522aba121be5dc22f4c0d7b2b1ebe41be6a815d6e684f6dee66788ccc451cd23', 'build_sha256' => 'c9d6413e29761b8d06f2ad1fc6a1bb9077aa0e2b30b6b98315c789a10853e379'],
        'windows' => ['minimum_version' => 6, 'download_url' => 'https://videro.ir/dl/Videro-Setup-6.exe', 'sha256' => 'fcc125b2f8f36404fa5330854c0ce3d995898e9dde51ca269ffce528b6a75af6', 'build_sha256' => 'd0bbc01b6f524eb8f834ab3b05e4d76f8d64e988ee73cc3351e75234f0132846'],
    ],

];