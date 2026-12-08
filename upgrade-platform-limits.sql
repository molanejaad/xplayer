SET @xplayer_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='licenses' AND COLUMN_NAME='web_device_limit'),
    'SELECT 1',
    'ALTER TABLE licenses ADD web_device_limit TINYINT UNSIGNED NULL, ADD android_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1'
);
PREPARE xplayer_stmt FROM @xplayer_sql;
EXECUTE xplayer_stmt;
DEALLOCATE PREPARE xplayer_stmt;
UPDATE licenses SET web_device_limit=device_limit WHERE web_device_limit IS NULL;
ALTER TABLE licenses MODIFY web_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1;

SET @xplayer_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='publisher_license_defaults' AND COLUMN_NAME='web_device_limit'),
    'SELECT 1',
    'ALTER TABLE publisher_license_defaults ADD web_device_limit TINYINT UNSIGNED NULL, ADD android_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1'
);
PREPARE xplayer_stmt FROM @xplayer_sql;
EXECUTE xplayer_stmt;
DEALLOCATE PREPARE xplayer_stmt;
UPDATE publisher_license_defaults SET web_device_limit=device_limit WHERE web_device_limit IS NULL;
ALTER TABLE publisher_license_defaults MODIFY web_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 1;

SET @xplayer_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='activations' AND COLUMN_NAME='platform'),
    'SELECT 1',
    'ALTER TABLE activations ADD platform ENUM(''legacy'',''web'',''android'') NOT NULL DEFAULT ''legacy'',
     DROP PRIMARY KEY, ADD PRIMARY KEY (license_id,browser_hash,platform),
     ADD INDEX license_activation_platform (license_id,platform), ADD INDEX browser_activation_platform (browser_hash,platform)'
);
PREPARE xplayer_stmt FROM @xplayer_sql;
EXECUTE xplayer_stmt;
DEALLOCATE PREPARE xplayer_stmt;
