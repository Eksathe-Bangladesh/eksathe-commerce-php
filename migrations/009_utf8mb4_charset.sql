SET NAMES utf8mb4;

SET @database_charset_sql = IF(
  (SELECT DEFAULT_COLLATION_NAME
   FROM information_schema.SCHEMATA
   WHERE SCHEMA_NAME = DATABASE()) = 'utf8mb4_unicode_ci',
  'SELECT 1',
  CONCAT(
    'ALTER DATABASE `',
    REPLACE(DATABASE(), '`', '``'),
    '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
  )
);
PREPARE database_charset_stmt FROM @database_charset_sql;
EXECUTE database_charset_stmt;
DEALLOCATE PREPARE database_charset_stmt;

DROP PROCEDURE IF EXISTS migration_009_convert_utf8mb4;
DELIMITER $$
CREATE PROCEDURE migration_009_convert_utf8mb4()
BEGIN
  DECLARE finished TINYINT DEFAULT 0;
  DECLARE current_table VARCHAR(64);
  DECLARE table_cursor CURSOR FOR
    SELECT table_info.TABLE_NAME
    FROM information_schema.TABLES AS table_info
    WHERE table_info.TABLE_SCHEMA = DATABASE()
      AND table_info.TABLE_TYPE = 'BASE TABLE'
      AND (
        table_info.TABLE_COLLATION <> 'utf8mb4_unicode_ci'
        OR EXISTS (
          SELECT 1
          FROM information_schema.COLUMNS AS column_info
          WHERE column_info.TABLE_SCHEMA = table_info.TABLE_SCHEMA
            AND column_info.TABLE_NAME = table_info.TABLE_NAME
            AND column_info.CHARACTER_SET_NAME IS NOT NULL
            AND (
              column_info.CHARACTER_SET_NAME <> 'utf8mb4'
              OR column_info.COLLATION_NAME <> 'utf8mb4_unicode_ci'
            )
        )
      );
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET finished = 1;

  OPEN table_cursor;
  table_loop: LOOP
    FETCH table_cursor INTO current_table;
    IF finished = 1 THEN
      LEAVE table_loop;
    END IF;

    SET @table_charset_sql = CONCAT(
      'ALTER TABLE `',
      REPLACE(current_table, '`', '``'),
      '` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
    );
    PREPARE table_charset_stmt FROM @table_charset_sql;
    EXECUTE table_charset_stmt;
    DEALLOCATE PREPARE table_charset_stmt;
  END LOOP;
  CLOSE table_cursor;
END$$
DELIMITER ;

CALL migration_009_convert_utf8mb4();
DROP PROCEDURE migration_009_convert_utf8mb4;
