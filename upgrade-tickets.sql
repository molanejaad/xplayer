-- ارتباط با ما: تیکت، درخواست تماس و فهرست شماره‌ها. سایت بعد از Pull خودش آن را اجرا می‌کند (database-upgrades.php).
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
    INDEX ticket_thread (ticket_id, id),
    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB;
