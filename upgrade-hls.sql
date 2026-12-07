SET @hls_migration = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'lessons' AND COLUMN_NAME = 'video_status'),
    'SELECT 1',
    'ALTER TABLE lessons ADD COLUMN video_status ENUM(''processing'',''ready'',''failed'') DEFAULT NULL'
);
PREPARE hls_migration FROM @hls_migration;
EXECUTE hls_migration;
DEALLOCATE PREPARE hls_migration;

CREATE TABLE IF NOT EXISTS hls_deletions (
    asset CHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY
) ENGINE=InnoDB;
