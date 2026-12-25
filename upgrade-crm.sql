-- CRM مالک سایت، لایسنس رایگان و غیرفعال کردن حساب. سایت بعد از Pull خودش آن را اجرا می‌کند (database-upgrades.php).
ALTER TABLE wallets ADD COLUMN free_licenses INT UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE publishers ADD COLUMN blocked BOOLEAN NOT NULL DEFAULT FALSE;

ALTER TABLE publishers ADD COLUMN created_at BIGINT UNSIGNED DEFAULT NULL;

ALTER TABLE publishers ADD COLUMN crm_note VARCHAR(2000) NOT NULL DEFAULT '';

ALTER TABLE wallet_entries ADD INDEX wallet_entries_kind (kind, created_at);

CREATE TABLE crm_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(40) CHARACTER SET ascii NOT NULL UNIQUE,
    password_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    setup_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

CREATE TABLE crm_logins (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    ip VARCHAR(45) NOT NULL,
    user_agent VARCHAR(255) NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (user_id) REFERENCES crm_users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE crm_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    tried_at BIGINT UNSIGNED NOT NULL,
    INDEX (ip, tried_at)
) ENGINE=InnoDB;

CREATE TABLE crm_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    publisher_id INT UNSIGNED DEFAULT NULL,
    note VARCHAR(500) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    INDEX (publisher_id, id),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- حجم ویدئوهایی که قبل از کیف پول آپلود شده بودند، از روی خود سرور ویدئو.
UPDATE lessons SET size_bytes=26187712 WHERE size_bytes IS NULL AND source='hls:022dd6aa0e59eb889208c1302eded2f52d2975a3b39adeda';
UPDATE lessons SET size_bytes=49547005 WHERE size_bytes IS NULL AND source='hls:100c549025b3a90dd176da42fbfbfb17d017fdfbddb453f2';
UPDATE lessons SET size_bytes=22773889 WHERE size_bytes IS NULL AND source='hls:11ee1d70e49a1fe7eeb4feb47c1cb7fed6a49318fe555883';
UPDATE lessons SET size_bytes=1097381 WHERE size_bytes IS NULL AND source='hls:14f4efad75cb3513ed34e66b578faffa8ac68f47ac67a800';
UPDATE lessons SET size_bytes=33047131 WHERE size_bytes IS NULL AND source='hls:24d61e6888cabc4709f92c38ec1b409a0b7cce44d01ba861';
UPDATE lessons SET size_bytes=3978005 WHERE size_bytes IS NULL AND source='hls:3a0f7bc946b70b272d6d1b371ffd44f8dcb563e7545bc5b8';
UPDATE lessons SET size_bytes=1089450 WHERE size_bytes IS NULL AND source='hls:51c412bff8b263c056df26487c94026470a951d1136b7c29';
UPDATE lessons SET size_bytes=30559935 WHERE size_bytes IS NULL AND source='hls:6037962b0bc6c139433b83ff7587a1cb7e030f97973e49cf';
UPDATE lessons SET size_bytes=11201462 WHERE size_bytes IS NULL AND source='hls:658772874067ec22983238e41acd9235007dac05333c0d34';
UPDATE lessons SET size_bytes=63644498 WHERE size_bytes IS NULL AND source='hls:682341f55515b5e1217e7510e36ccd137c015c4f8ad3d759';
UPDATE lessons SET size_bytes=58504411 WHERE size_bytes IS NULL AND source='hls:730b0dbc54f9631f47f2bd683d750126695146c060722408';
UPDATE lessons SET size_bytes=2512903 WHERE size_bytes IS NULL AND source='hls:8544780368677ad1b31ff9fce34e3e6bc51ad27e5452b851';
UPDATE lessons SET size_bytes=1720037 WHERE size_bytes IS NULL AND source='hls:8701e67f3869874f10afb3b0b0d3afde1c4e4f3346f36073';
UPDATE lessons SET size_bytes=97766497 WHERE size_bytes IS NULL AND source='hls:9d848c57dd1b7277b54942ef472fdd0da597a365d5c38df7';
UPDATE lessons SET size_bytes=46482554 WHERE size_bytes IS NULL AND source='hls:9ff238914f782c40d77803e9036d673fdcae6cb05aaf08cb';
UPDATE lessons SET size_bytes=83301617 WHERE size_bytes IS NULL AND source='hls:ae76869a6a2545a0a57f9cb78aa53c314ab63aa499a8d0ab';
UPDATE lessons SET size_bytes=1089450 WHERE size_bytes IS NULL AND source='hls:afe229f82c1141b71ad245c6a09c9c67f56c7f79691a08a2';
UPDATE lessons SET size_bytes=858879 WHERE size_bytes IS NULL AND source='hls:b1528cd9b6e694f6eea1797db8ae1ac35af19beed050b084';
UPDATE lessons SET size_bytes=49992328 WHERE size_bytes IS NULL AND source='hls:b52413c3aa67c7b3740e0e20a850fd1ac5c03c898b478e3d';
UPDATE lessons SET size_bytes=30111208 WHERE size_bytes IS NULL AND source='hls:b6a8c8c40b93df10172df573f8df848d5790cc103d43da0c';
UPDATE lessons SET size_bytes=27688535 WHERE size_bytes IS NULL AND source='hls:cc5ac2670b613416bf2e381a2ca2be53106e9c9dcf477116';
UPDATE lessons SET size_bytes=6936906 WHERE size_bytes IS NULL AND source='hls:d0819c816b3034b9efd716062651af7ea3374259d040e893';
UPDATE lessons SET size_bytes=28084758 WHERE size_bytes IS NULL AND source='hls:d1d4ef119353e0b7dd278045ddd167bca8bea166f5c8d8e9';
UPDATE lessons SET size_bytes=35773014 WHERE size_bytes IS NULL AND source='hls:f103d71c9bf96320d8e386a9b0e71362f8e10545b2d4856a';
UPDATE lessons SET size_bytes=103156175 WHERE size_bytes IS NULL AND source='hls:f9ad1161e2bdf3e1d8cd805da7760a7c48e3589dcb5e6dea';
