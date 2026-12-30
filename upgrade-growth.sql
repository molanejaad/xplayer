-- شروع رایگان، تخفیف ۲۴ ساعتهٔ صدور با اکسل، یادآوری پایان پلن و کلید قبلی خریدارها. سایت بعد از Pull خودش آن را اجرا می‌کند (database-upgrades.php).
ALTER TABLE wallets ADD COLUMN trial_started_at BIGINT UNSIGNED DEFAULT NULL;
ALTER TABLE wallets ADD COLUMN batch_sale_started BIGINT UNSIGNED DEFAULT NULL;
ALTER TABLE wallets ADD COLUMN reminded_expires BIGINT UNSIGNED DEFAULT NULL;
ALTER TABLE wallets ADD COLUMN reminded_stage TINYINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE license_batch_issues ADD COLUMN created_at BIGINT UNSIGNED DEFAULT NULL;
ALTER TABLE license_batch_issues ADD COLUMN discount BIGINT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS license_old_keys (
    key_hash CHAR(64) CHARACTER SET ascii PRIMARY KEY,
    license_id INT UNSIGNED NOT NULL,
    INDEX (license_id),
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS site_settings (
    name VARCHAR(40) CHARACTER SET ascii PRIMARY KEY,
    value VARCHAR(200) NOT NULL
) ENGINE=InnoDB;
