-- «پیام به مدرس»: گفت‌وگوی خصوصی هر لایسنس با مدرس هر دوره. سایت بعد از Pull خودش آن را اجرا می‌کند (database-upgrades.php).
ALTER TABLE courses ADD COLUMN messages BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE IF NOT EXISTS student_chats (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    license_id INT UNSIGNED NOT NULL,
    waiting BOOLEAN NOT NULL DEFAULT TRUE,
    unread BOOLEAN NOT NULL DEFAULT FALSE,
    created_at BIGINT UNSIGNED NOT NULL,
    updated_at BIGINT UNSIGNED NOT NULL,
    UNIQUE INDEX chat_owner (license_id, course_id),
    INDEX chat_queue (course_id, waiting, updated_at),
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS student_messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chat_id INT UNSIGNED NOT NULL,
    from_teacher BOOLEAN NOT NULL,
    body TEXT NOT NULL,
    images VARCHAR(200) CHARACTER SET ascii NOT NULL DEFAULT '',
    created_at BIGINT UNSIGNED NOT NULL,
    INDEX chat_thread (chat_id, id),
    FOREIGN KEY (chat_id) REFERENCES student_chats(id) ON DELETE CASCADE
) ENGINE=InnoDB;
