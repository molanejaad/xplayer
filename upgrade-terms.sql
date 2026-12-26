-- قبول قوانین موقع شارژ کیف پول، و تاریخ حذف ویدئوها بعد از پایان پلن. سایت بعد از Pull خودش آن را اجرا می‌کند (database-upgrades.php).
CREATE TABLE IF NOT EXISTS terms_acceptances (
    publisher_id INT UNSIGNED NOT NULL,
    version SMALLINT UNSIGNED NOT NULL,
    accepted_at BIGINT UNSIGNED NOT NULL,
    ip VARCHAR(45) CHARACTER SET ascii NOT NULL,
    PRIMARY KEY (publisher_id, version),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;
ALTER TABLE wallets ADD COLUMN videos_deleted_at BIGINT UNSIGNED DEFAULT NULL;
