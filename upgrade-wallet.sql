-- کیف پول، پلن فضا و هزینهٔ لایسنس. سایت بعد از Pull خودش آن را اجرا می‌کند (database-upgrades.php).
-- حساب‌هایی که همین حالا وجود دارند رایگان می‌مانند (exempt=1)؛ حساب‌های بعدی از کیف پول پرداخت می‌کنند.
CREATE TABLE wallets (
    publisher_id INT UNSIGNED PRIMARY KEY,
    balance BIGINT NOT NULL DEFAULT 0,
    exempt BOOLEAN NOT NULL DEFAULT FALSE,
    plan_gb SMALLINT UNSIGNED DEFAULT NULL,
    plan_months TINYINT UNSIGNED NOT NULL DEFAULT 3,
    plan_paid BIGINT UNSIGNED NOT NULL DEFAULT 0,
    plan_started BIGINT UNSIGNED DEFAULT NULL,
    plan_expires BIGINT UNSIGNED DEFAULT NULL,
    auto_renew BOOLEAN NOT NULL DEFAULT FALSE,
    INDEX (plan_expires),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE wallet_entries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    publisher_id INT UNSIGNED NOT NULL,
    amount BIGINT NOT NULL,
    balance_after BIGINT NOT NULL,
    kind VARCHAR(20) CHARACTER SET ascii NOT NULL,
    note VARCHAR(255) NOT NULL,
    license_id INT UNSIGNED DEFAULT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    INDEX (publisher_id, id),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE wallet_payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    publisher_id INT UNSIGNED NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    authority VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    status ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
    ref_id VARCHAR(40) CHARACTER SET ascii DEFAULT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    paid_at BIGINT UNSIGNED DEFAULT NULL,
    INDEX (status, created_at),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE license_fees (
    license_id INT UNSIGNED NOT NULL,
    item VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    amount INT UNSIGNED NOT NULL,
    PRIMARY KEY (license_id, item),
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE storage_deletions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    publisher_id INT UNSIGNED NOT NULL,
    bytes BIGINT UNSIGNED NOT NULL,
    deleted_at BIGINT UNSIGNED NOT NULL,
    INDEX (publisher_id, deleted_at),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE lessons ADD COLUMN size_bytes BIGINT UNSIGNED DEFAULT NULL;

INSERT IGNORE INTO wallets (publisher_id, exempt) SELECT id, 1 FROM publishers;
INSERT IGNORE INTO license_fees (license_id, item, amount) SELECT id, 'base', 0 FROM licenses;
INSERT IGNORE INTO license_fees (license_id, item, amount) SELECT license_id, CONCAT('course:', course_id), 0 FROM license_courses;
