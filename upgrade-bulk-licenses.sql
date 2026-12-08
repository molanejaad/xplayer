CREATE TABLE IF NOT EXISTS publisher_license_defaults (
    publisher_id INT UNSIGNED PRIMARY KEY,
    device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1,
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    watermark_interval SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS license_watermarks (
    license_id INT UNSIGNED PRIMARY KEY,
    texts TEXT NOT NULL,
    voice CHAR(10) CHARACTER SET ascii DEFAULT NULL,
    interval_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS license_batch_issues (
    publisher_id INT UNSIGNED NOT NULL,
    token CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    license_ids TEXT NOT NULL,
    PRIMARY KEY (publisher_id, token),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;
