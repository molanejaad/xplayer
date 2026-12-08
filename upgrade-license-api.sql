SET @license_api_upgrade = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'license_courses' AND COLUMN_NAME = 'locked_visibility'),
    'SELECT 1',
    'ALTER TABLE license_courses ADD locked_visibility ENUM(''show'',''hide'') NOT NULL DEFAULT ''show'''
);
PREPARE license_api_upgrade FROM @license_api_upgrade;
EXECUTE license_api_upgrade;
DEALLOCATE PREPARE license_api_upgrade;

CREATE TABLE IF NOT EXISTS license_exclusions (
    license_id INT UNSIGNED NOT NULL,
    lesson_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (license_id, lesson_id),
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS publisher_api_keys (
    publisher_id INT UNSIGNED PRIMARY KEY,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    prefix VARCHAR(16) CHARACTER SET ascii NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS api_license_orders (
    publisher_id INT UNSIGNED NOT NULL,
    order_id VARBINARY(128) NOT NULL,
    request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    license_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (publisher_id, order_id),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE,
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE
) ENGINE=InnoDB;
