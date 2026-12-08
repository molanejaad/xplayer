SET @xplayer_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='licenses' AND COLUMN_NAME='windows_device_limit'),
    'SELECT 1',
    'ALTER TABLE licenses ADD windows_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1'
);
PREPARE xplayer_stmt FROM @xplayer_sql;
EXECUTE xplayer_stmt;
DEALLOCATE PREPARE xplayer_stmt;

SET @xplayer_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='publisher_license_defaults' AND COLUMN_NAME='windows_device_limit'),
    'SELECT 1',
    'ALTER TABLE publisher_license_defaults ADD windows_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1'
);
PREPARE xplayer_stmt FROM @xplayer_sql;
EXECUTE xplayer_stmt;
DEALLOCATE PREPARE xplayer_stmt;

SET @xplayer_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='activations' AND COLUMN_NAME='platform' AND COLUMN_TYPE LIKE '%''windows''%'),
    'SELECT 1',
    'ALTER TABLE activations MODIFY platform ENUM(''legacy'',''web'',''android'',''windows'') NOT NULL DEFAULT ''legacy'''
);
PREPARE xplayer_stmt FROM @xplayer_sql;
EXECUTE xplayer_stmt;
DEALLOCATE PREPARE xplayer_stmt;
