SET @add_inquiry_rate_limit_index = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'mp_inquiries'
     AND INDEX_NAME = 'idx_mp_inquiry_buyer_time') > 0,
  'SELECT 1',
  'ALTER TABLE mp_inquiries ADD INDEX idx_mp_inquiry_buyer_time (buyer_user_id,created_at)'
);
PREPARE add_inquiry_rate_limit_index_stmt FROM @add_inquiry_rate_limit_index;
EXECUTE add_inquiry_rate_limit_index_stmt;
DEALLOCATE PREPARE add_inquiry_rate_limit_index_stmt;
SET NAMES utf8mb4;
