-- Select the XPlayer database before importing. Safe to rerun.
SET @otp_upgrade = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='publishers' AND COLUMN_NAME='mobile'),
    'DO 0',
    'ALTER TABLE publishers ADD mobile CHAR(11) CHARACTER SET ascii NULL UNIQUE'
);
PREPARE otp_statement FROM @otp_upgrade;
EXECUTE otp_statement;
DEALLOCATE PREPARE otp_statement;

SET @otp_upgrade = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='publishers' AND COLUMN_NAME='email' AND IS_NULLABLE='NO'),
    'ALTER TABLE publishers MODIFY email VARCHAR(254) NULL, MODIFY password_hash VARCHAR(255) NULL',
    'DO 0'
);
PREPARE otp_statement FROM @otp_upgrade;
EXECUTE otp_statement;
DEALLOCATE PREPARE otp_statement;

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
