-- Dashboard statistics: license creation date, watch time per lesson, publisher login history.
ALTER TABLE licenses ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;

CREATE TABLE IF NOT EXISTS lesson_views (
    license_id INT UNSIGNED NOT NULL,
    lesson_id INT UNSIGNED NOT NULL,
    day DATE NOT NULL,
    platform ENUM('web','android','windows') NOT NULL,
    plays INT UNSIGNED NOT NULL DEFAULT 0,
    seconds INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (license_id, lesson_id, day, platform),
    INDEX lesson_views_day (day),
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS publisher_login_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    publisher_id INT UNSIGNED NOT NULL,
    logged_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ip VARCHAR(45) CHARACTER SET ascii NOT NULL,
    user_agent VARCHAR(255) NOT NULL,
    INDEX (publisher_id, logged_at),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;
