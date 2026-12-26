-- سؤال و جواب هر قسمت. سایت بعد از Pull خودش آن را اجرا می‌کند (database-upgrades.php).
ALTER TABLE lessons ADD COLUMN questions BOOLEAN NOT NULL DEFAULT FALSE;
CREATE TABLE IF NOT EXISTS lesson_questions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lesson_id INT UNSIGNED NOT NULL,
    license_id INT UNSIGNED DEFAULT NULL,
    question VARCHAR(1000) NOT NULL,
    answer TEXT DEFAULT NULL,
    asked_at BIGINT UNSIGNED NOT NULL,
    answered_at BIGINT UNSIGNED DEFAULT NULL,
    seen_at BIGINT UNSIGNED DEFAULT NULL,
    INDEX question_lesson (lesson_id, answered_at),
    INDEX question_license (license_id, seen_at),
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE SET NULL
) ENGINE=InnoDB;
