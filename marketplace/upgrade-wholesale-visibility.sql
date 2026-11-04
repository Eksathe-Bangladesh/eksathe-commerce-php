USE eksathe_bangladesh;

SET @add_visibility_column = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'mp_wholesale_requests'
     AND COLUMN_NAME = 'is_public') > 0,
  'SELECT 1',
  'ALTER TABLE mp_wholesale_requests ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 0 AFTER status'
);
PREPARE add_visibility_column_stmt FROM @add_visibility_column;
EXECUTE add_visibility_column_stmt;
DEALLOCATE PREPARE add_visibility_column_stmt;

SET @add_visibility_index = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'mp_wholesale_requests'
     AND INDEX_NAME = 'idx_mp_wholesale_public') > 0,
  'SELECT 1',
  'ALTER TABLE mp_wholesale_requests ADD INDEX idx_mp_wholesale_public (is_public, status, request_type)'
);
PREPARE add_visibility_index_stmt FROM @add_visibility_index;
EXECUTE add_visibility_index_stmt;
DEALLOCATE PREPARE add_visibility_index_stmt;

UPDATE mp_wholesale_requests AS request
JOIN users AS demo_user ON demo_user.id = request.user_id
SET request.is_public = 1
WHERE demo_user.email = 'marketplace-sample@demo.invalid'
  AND request.is_public = 0;
