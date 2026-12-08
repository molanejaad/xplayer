CREATE TABLE IF NOT EXISTS license_lesson_visibility (
    license_id INT UNSIGNED NOT NULL,
    lesson_id INT UNSIGNED NOT NULL,
    visibility ENUM('locked','hidden') NOT NULL,
    PRIMARY KEY (license_id, lesson_id),
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB;
