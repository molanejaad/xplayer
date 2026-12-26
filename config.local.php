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

    // Opens videro.ir/crm once, to choose the username and password. Forgotten password: write a new random code here.
    'crm_setup_code' => '4f94ab24f82d8fd96b1b301e',

    'zarinpal' => [
        'merchant_id' => '08b3ef83-9b4c-4532-b400-aa26b9191164',
    ],

    'app_releases' => [
        'optimizer' => ['download_url' => 'https://videro.ir/dl/Videro-Optimizer-Setup.exe'],
        // Every release is mandatory: raise minimum_version with the app's version, upload the file to /dl/ and paste its SHA-256
        // (android/build.ps1 and windows-player/build-setup.ps1 print these lines).
        'android' => ['minimum_version' => 10, 'download_url' => 'https://videro.ir/dl/Videro-Android-10.apk', 'sha256' => '1a39778aebb821cd39b8e570f9afda882bd8b3ebc31dc9e610f50a34f0fffd24', 'build_sha256' => 'c9d6413e29761b8d06f2ad1fc6a1bb9077aa0e2b30b6b98315c789a10853e379'],
        'windows' => ['minimum_version' => 10, 'download_url' => 'https://videro.ir/dl/Videro-Setup-10.exe', 'sha256' => '981ca6741685a25709d42a5ec88eeda2ca3636f135507c6be06f5013454e6f67', 'build_sha256' => 'd16f7a4e3facfd2bc16e528d98537072c80b1f6b0ce8976d1b1c242c79905c58'],
    ],

];