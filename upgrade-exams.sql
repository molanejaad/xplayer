-- Exams: a fourth lesson kind, and the viewers' attempts.
ALTER TABLE lessons MODIFY kind ENUM('upload','video','link','text','exam') NOT NULL;

CREATE TABLE IF NOT EXISTS exam_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lesson_id INT UNSIGNED NOT NULL,
    license_id INT UNSIGNED NOT NULL,
    started_at INT UNSIGNED NOT NULL,
    finished_at INT UNSIGNED DEFAULT NULL,
    correct SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    total SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
    passed TINYINT(1) NOT NULL DEFAULT 0,
    answers TEXT DEFAULT NULL,
    INDEX exam_attempts_license (license_id, lesson_id),
    INDEX exam_attempts_lesson (lesson_id, finished_at),
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB;
