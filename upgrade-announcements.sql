-- اعلان دورهٔ جدید به مخاطب‌های مدرس. سایت بعد از Pull خودش آن را اجرا می‌کند (database-upgrades.php).
ALTER TABLE chapters ADD COLUMN free_announce BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE IF NOT EXISTS course_announcements (
    course_id INT UNSIGNED PRIMARY KEY,
    chapter_id INT UNSIGNED DEFAULT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    show_outline BOOLEAN NOT NULL DEFAULT TRUE,
    created_at BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (chapter_id) REFERENCES chapters(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS announcement_licenses (
    course_id INT UNSIGNED NOT NULL,
    license_id INT UNSIGNED NOT NULL,
    sent_at BIGINT UNSIGNED NOT NULL,
    seen_at BIGINT UNSIGNED DEFAULT NULL,
    opened_at BIGINT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (course_id, license_id),
    INDEX announcement_viewer (license_id, course_id),
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE
) ENGINE=InnoDB;
