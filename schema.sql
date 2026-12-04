CREATE TABLE publishers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE courses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    publisher_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    contact VARCHAR(2000) NOT NULL,
    FOREIGN KEY (publisher_id) REFERENCES publishers(id)
) ENGINE=InnoDB;

CREATE TABLE chapters (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    position INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (course_id) REFERENCES courses(id)
) ENGINE=InnoDB;

CREATE TABLE lessons (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chapter_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    position INT UNSIGNED NOT NULL DEFAULT 0,
    kind ENUM('upload','video','link') NOT NULL,
    source VARCHAR(2000) NOT NULL,
    FOREIGN KEY (chapter_id) REFERENCES chapters(id)
) ENGINE=InnoDB;

CREATE TABLE licenses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    publisher_id INT UNSIGNED NOT NULL,
    label VARCHAR(180) NOT NULL,
    viewer_contact VARCHAR(254) NOT NULL,
    key_hash CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
    device_limit TINYINT UNSIGNED NOT NULL CHECK (device_limit BETWEEN 1 AND 9),
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    FOREIGN KEY (publisher_id) REFERENCES publishers(id)
) ENGINE=InnoDB;

CREATE TABLE license_courses (
    license_id INT UNSIGNED NOT NULL,
    course_id INT UNSIGNED NOT NULL,
    full_access BOOLEAN NOT NULL,
    PRIMARY KEY (license_id, course_id),
    FOREIGN KEY (license_id) REFERENCES licenses(id),
    FOREIGN KEY (course_id) REFERENCES courses(id)
) ENGINE=InnoDB;

CREATE TABLE license_chapters (
    license_id INT UNSIGNED NOT NULL,
    chapter_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (license_id, chapter_id),
    FOREIGN KEY (license_id) REFERENCES licenses(id),
    FOREIGN KEY (chapter_id) REFERENCES chapters(id)
) ENGINE=InnoDB;

CREATE TABLE license_lessons (
    license_id INT UNSIGNED NOT NULL,
    lesson_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (license_id, lesson_id),
    FOREIGN KEY (license_id) REFERENCES licenses(id),
    FOREIGN KEY (lesson_id) REFERENCES lessons(id)
) ENGINE=InnoDB;

CREATE TABLE activations (
    license_id INT UNSIGNED NOT NULL,
    browser_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    activated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (license_id, browser_hash),
    FOREIGN KEY (license_id) REFERENCES licenses(id)
) ENGINE=InnoDB;
