CREATE TABLE publishers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    mobile CHAR(11) CHARACTER SET ascii NOT NULL UNIQUE,
    blocked BOOLEAN NOT NULL DEFAULT FALSE,
    created_at BIGINT UNSIGNED DEFAULT NULL,
    crm_note VARCHAR(2000) NOT NULL DEFAULT ''
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS publisher_logins (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    publisher_id INT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    INDEX (publisher_id, expires_at),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS player_handoffs (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    browser_token CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    INDEX (expires_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS publisher_otps (
    mobile CHAR(11) CHARACTER SET ascii PRIMARY KEY,
    challenge CHAR(32) CHARACTER SET ascii NOT NULL,
    code_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    requested_at BIGINT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    sent BOOLEAN NOT NULL DEFAULT FALSE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS publisher_otp_limits (
    actor VARBINARY(66) NOT NULL,
    hour_bucket INT UNSIGNED NOT NULL,
    requests INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (actor, hour_bucket),
    INDEX (hour_bucket)
) ENGINE=InnoDB;

CREATE TABLE courses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    publisher_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    contact VARCHAR(2000) NOT NULL,
    support VARCHAR(2000) NOT NULL DEFAULT '',
    messages BOOLEAN NOT NULL DEFAULT FALSE,
    FOREIGN KEY (publisher_id) REFERENCES publishers(id)
) ENGINE=InnoDB;

CREATE TABLE chapters (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    position INT UNSIGNED NOT NULL DEFAULT 0,
    free_token CHAR(24) CHARACTER SET ascii DEFAULT NULL,
    free_button_label VARCHAR(60) DEFAULT NULL,
    free_button_url VARCHAR(2000) DEFAULT NULL,
    free_outline MEDIUMTEXT DEFAULT NULL,
    free_listed BOOLEAN NOT NULL DEFAULT TRUE,
    free_announce BOOLEAN NOT NULL DEFAULT FALSE,
    UNIQUE INDEX chapters_free_token (free_token),
    FOREIGN KEY (course_id) REFERENCES courses(id)
) ENGINE=InnoDB;

CREATE TABLE lessons (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chapter_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    position INT UNSIGNED NOT NULL DEFAULT 0,
    kind ENUM('upload','video','link','text','exam') NOT NULL,
    source MEDIUMTEXT NOT NULL,
    video_status ENUM('processing','ready','failed') DEFAULT NULL,
    duration_seconds INT UNSIGNED DEFAULT NULL,
    size_bytes BIGINT UNSIGNED DEFAULT NULL,
    questions BOOLEAN NOT NULL DEFAULT FALSE,
    FOREIGN KEY (chapter_id) REFERENCES chapters(id)
) ENGINE=InnoDB;

CREATE TABLE hls_deletions (
    asset CHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY
) ENGINE=InnoDB;

CREATE TABLE licenses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    publisher_id INT UNSIGNED NOT NULL,
    label VARCHAR(180) NOT NULL,
    viewer_contact VARCHAR(254) NOT NULL,
    key_hash CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
    public_id CHAR(24) CHARACTER SET ascii NOT NULL UNIQUE,
    copy_ready BOOLEAN NOT NULL DEFAULT FALSE,
    device_limit TINYINT UNSIGNED NOT NULL CHECK (device_limit BETWEEN 1 AND 9),
    web_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1 CHECK (web_device_limit BETWEEN 0 AND 9),
    android_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1 CHECK (android_device_limit BETWEEN 0 AND 9),
    windows_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1 CHECK (windows_device_limit BETWEEN 0 AND 9),
    total_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 3 CHECK (total_device_limit BETWEEN 1 AND 9),
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (publisher_id) REFERENCES publishers(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS license_options (
    license_id INT UNSIGNED PRIMARY KEY,
    tag VARCHAR(300) NOT NULL DEFAULT '',
    test_expires_at BIGINT UNSIGNED DEFAULT NULL,
    offline_days TINYINT UNSIGNED NOT NULL DEFAULT 0,
    allow_recording BOOLEAN NOT NULL DEFAULT FALSE,
    watermark_options TEXT DEFAULT NULL,
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE license_courses (
    license_id INT UNSIGNED NOT NULL,
    course_id INT UNSIGNED NOT NULL,
    full_access BOOLEAN NOT NULL,
    locked_visibility ENUM('show','hide') NOT NULL DEFAULT 'show',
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
    platform ENUM('legacy','web','android','windows') NOT NULL DEFAULT 'legacy',
    PRIMARY KEY (license_id, browser_hash, platform),
    INDEX license_activation_platform (license_id,platform),
    INDEX browser_activation_platform (browser_hash,platform),
    FOREIGN KEY (license_id) REFERENCES licenses(id)
) ENGINE=InnoDB;

CREATE TABLE license_exclusions (
    license_id INT UNSIGNED NOT NULL,
    lesson_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (license_id, lesson_id),
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE license_lesson_visibility (
    license_id INT UNSIGNED NOT NULL,
    lesson_id INT UNSIGNED NOT NULL,
    visibility ENUM('locked','hidden') NOT NULL,
    PRIMARY KEY (license_id, lesson_id),
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE publisher_api_keys (
    publisher_id INT UNSIGNED PRIMARY KEY,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    prefix VARCHAR(16) CHARACTER SET ascii NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE api_license_orders (
    publisher_id INT UNSIGNED NOT NULL,
    order_id VARBINARY(128) NOT NULL,
    request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    license_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (publisher_id, order_id),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE,
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS publisher_license_defaults (
    publisher_id INT UNSIGNED PRIMARY KEY,
    device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1,
    web_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1,
    android_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1,
    windows_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1,
    total_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 3,
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    watermark_interval SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    offline_days TINYINT UNSIGNED NOT NULL DEFAULT 0,
    allow_recording BOOLEAN NOT NULL DEFAULT FALSE,
    watermark_options TEXT DEFAULT NULL,
    show_other_courses BOOLEAN NOT NULL DEFAULT FALSE,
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
    created_at BIGINT UNSIGNED DEFAULT NULL,
    discount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (publisher_id, token),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Keys that buyers already had on another platform; each also opens its Videro license.
CREATE TABLE IF NOT EXISTS license_old_keys (
    key_hash CHAR(64) CHARACTER SET ascii PRIMARY KEY,
    license_id INT UNSIGNED NOT NULL,
    INDEX (license_id),
    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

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

CREATE TABLE IF NOT EXISTS publisher_login_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    publisher_id INT UNSIGNED NOT NULL,
    logged_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ip VARCHAR(45) CHARACTER SET ascii NOT NULL,
    user_agent VARCHAR(255) NOT NULL,
    INDEX (publisher_id, logged_at),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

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
    free_licenses INT UNSIGNED NOT NULL DEFAULT 0,
    videos_deleted_at BIGINT UNSIGNED DEFAULT NULL,
    trial_started_at BIGINT UNSIGNED DEFAULT NULL,
    batch_sale_started BIGINT UNSIGNED DEFAULT NULL,
    reminded_expires BIGINT UNSIGNED DEFAULT NULL,
    reminded_stage TINYINT UNSIGNED NOT NULL DEFAULT 0,
    INDEX (plan_expires),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS terms_acceptances (
    publisher_id INT UNSIGNED NOT NULL,
    version SMALLINT UNSIGNED NOT NULL,
    accepted_at BIGINT UNSIGNED NOT NULL,
    ip VARCHAR(45) CHARACTER SET ascii NOT NULL,
    PRIMARY KEY (publisher_id, version),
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
    INDEX wallet_entries_kind (kind, created_at),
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

CREATE TABLE IF NOT EXISTS crm_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(40) CHARACTER SET ascii NOT NULL UNIQUE,
    password_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    setup_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS crm_logins (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    ip VARCHAR(45) NOT NULL,
    user_agent VARCHAR(255) NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (user_id) REFERENCES crm_users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS crm_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    tried_at BIGINT UNSIGNED NOT NULL,
    INDEX (ip, tried_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS crm_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    publisher_id INT UNSIGNED DEFAULT NULL,
    note VARCHAR(500) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    INDEX (publisher_id, id),
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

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

CREATE TABLE IF NOT EXISTS contacts (
    mobile CHAR(11) CHARACTER SET ascii PRIMARY KEY,
    name VARCHAR(120) NOT NULL DEFAULT '',
    verified BOOLEAN NOT NULL DEFAULT FALSE,
    call_asked_at BIGINT UNSIGNED DEFAULT NULL,
    call_done_at BIGINT UNSIGNED DEFAULT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    last_at BIGINT UNSIGNED NOT NULL,
    INDEX contact_last (last_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS contact_logins (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    mobile CHAR(11) CHARACTER SET ascii NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    INDEX (expires_at),
    FOREIGN KEY (mobile) REFERENCES contacts(mobile) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tickets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mobile CHAR(11) CHARACTER SET ascii NOT NULL,
    publisher_id INT UNSIGNED DEFAULT NULL,
    topic VARCHAR(20) CHARACTER SET ascii NOT NULL,
    waiting BOOLEAN NOT NULL DEFAULT TRUE,
    unread BOOLEAN NOT NULL DEFAULT FALSE,
    created_at BIGINT UNSIGNED NOT NULL,
    updated_at BIGINT UNSIGNED NOT NULL,
    closed_at BIGINT UNSIGNED DEFAULT NULL,
    INDEX ticket_queue (closed_at, waiting, updated_at),
    FOREIGN KEY (mobile) REFERENCES contacts(mobile) ON DELETE CASCADE,
    FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ticket_messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    from_site BOOLEAN NOT NULL,
    body TEXT NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    images VARCHAR(200) CHARACTER SET ascii NOT NULL DEFAULT '',
    INDEX ticket_thread (ticket_id, id),
    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB;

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

-- Switches of the whole site that the CRM changes. A missing row means the default.
CREATE TABLE IF NOT EXISTS site_settings (
    name VARCHAR(40) CHARACTER SET ascii PRIMARY KEY,
    value VARCHAR(200) NOT NULL
) ENGINE=InnoDB;

-- The last upgrade in database-upgrades.php that this file already contains.
CREATE TABLE IF NOT EXISTS schema_version (
    version INT UNSIGNED PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT IGNORE INTO schema_version (version) VALUES (1), (2), (3), (4), (5), (6), (7), (8), (9), (10), (11), (12);
