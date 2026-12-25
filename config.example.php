<?php
return [
    'dsn' => 'mysql:host=127.0.0.1;dbname=xplayer;charset=utf8mb4',
    'username' => 'root',
    'password' => 'ho8521tel',
    'storage' => __DIR__ . '/storage',
    'media_ftps' => null, // See README for configuring private remote video storage.
    'secure_cookies' => false,
    'publisher_signup' => true,
    'key_secret' => null, // Optional 64-character hexadecimal deployment secret.
    'zarinpal' => null, // Wallet payments: ['merchant_id' => '36 characters', 'sandbox' => false]
    'crm_setup_code' => null, // At least 20 random characters. Opens /crm once, to choose the owner's username and password.
    'site_origin' => null, // Optional main site address, e.g. https://videro.ir, when the player has its own host.
];
