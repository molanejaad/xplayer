SET @xplayer_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='lessons' AND COLUMN_NAME='lesson_watermark'),
    'SELECT 1',
    'ALTER TABLE lessons ADD lesson_watermark JSON NULL'
);
PREPARE xplayer_stmt FROM @xplayer_sql;
EXECUTE xplayer_stmt;
DEALLOCATE PREPARE xplayer_stmt;
