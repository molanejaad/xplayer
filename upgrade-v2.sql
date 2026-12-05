-- Select the XPlayer database before importing. Safe to rerun after completion
-- or after an earlier import stopped between statements.
SET @upgrade_v2 = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lessons'
        AND ((COLUMN_NAME = 'kind' AND COLUMN_TYPE = 'enum(''upload'',''video'',''link'',''text'')')
            OR (COLUMN_NAME = 'source' AND DATA_TYPE = 'mediumtext'))
        GROUP BY TABLE_NAME HAVING COUNT(*) = 2),
    'DO 0',
    'ALTER TABLE lessons MODIFY kind ENUM(''upload'',''video'',''link'',''text'') NOT NULL, MODIFY source MEDIUMTEXT NOT NULL'
);
PREPARE upgrade_statement FROM @upgrade_v2;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_v2 = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'licenses' AND COLUMN_NAME = 'public_id'),
    'DO 0',
    'ALTER TABLE licenses ADD public_id CHAR(24) CHARACTER SET ascii NULL'
);
PREPARE upgrade_statement FROM @upgrade_v2;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_v2 = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'licenses' AND COLUMN_NAME = 'copy_ready'),
    'DO 0',
    'ALTER TABLE licenses ADD copy_ready BOOLEAN NOT NULL DEFAULT FALSE'
);
PREPARE upgrade_statement FROM @upgrade_v2;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

UPDATE licenses SET public_id = LEFT(SHA2(UUID(), 256), 24) WHERE public_id IS NULL;
SET @upgrade_v2 = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'licenses' AND COLUMN_NAME = 'public_id'
        AND IS_NULLABLE = 'NO'),
    'DO 0',
    'ALTER TABLE licenses MODIFY public_id CHAR(24) CHARACTER SET ascii NOT NULL'
);
PREPARE upgrade_statement FROM @upgrade_v2;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_v2 = IF(
    EXISTS (SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'licenses' AND NON_UNIQUE = 0
        GROUP BY INDEX_NAME
        HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'public_id' AND MAX(SUB_PART) IS NULL),
    'DO 0',
    'ALTER TABLE licenses ADD UNIQUE (public_id)'
);
PREPARE upgrade_statement FROM @upgrade_v2;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;
