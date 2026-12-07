CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_user_id BIGINT UNSIGNED NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(80) NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  details TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_logs_entity (entity_type,entity_id,created_at),
  INDEX idx_audit_logs_actor (actor_user_id,created_at),
  CONSTRAINT fk_audit_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @add_actor_column = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'audit_logs'
     AND COLUMN_NAME = 'actor_user_id') > 0,
  'SELECT 1',
  'ALTER TABLE audit_logs ADD COLUMN actor_user_id BIGINT UNSIGNED NULL'
);
PREPARE add_actor_column_stmt FROM @add_actor_column;
EXECUTE add_actor_column_stmt;
DEALLOCATE PREPARE add_actor_column_stmt;

SET @add_details_column = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'audit_logs'
     AND COLUMN_NAME = 'details') > 0,
  'SELECT 1',
  'ALTER TABLE audit_logs ADD COLUMN details TEXT NULL'
);
PREPARE add_details_column_stmt FROM @add_details_column;
EXECUTE add_details_column_stmt;
DEALLOCATE PREPARE add_details_column_stmt;

SET @copy_legacy_actor = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'audit_logs'
     AND COLUMN_NAME = 'user_id') > 0,
  'UPDATE audit_logs SET actor_user_id=user_id WHERE actor_user_id IS NULL',
  'SELECT 1'
);
PREPARE copy_legacy_actor_stmt FROM @copy_legacy_actor;
EXECUTE copy_legacy_actor_stmt;
DEALLOCATE PREPARE copy_legacy_actor_stmt;

SET @add_actor_index = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'audit_logs'
     AND INDEX_NAME = 'idx_audit_logs_actor') > 0,
  'SELECT 1',
  'ALTER TABLE audit_logs ADD INDEX idx_audit_logs_actor (actor_user_id,created_at)'
);
PREPARE add_actor_index_stmt FROM @add_actor_index;
EXECUTE add_actor_index_stmt;
DEALLOCATE PREPARE add_actor_index_stmt;

SET @add_actor_fk = IF(
  (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
   WHERE CONSTRAINT_SCHEMA = DATABASE()
     AND TABLE_NAME = 'audit_logs'
     AND CONSTRAINT_NAME = 'fk_audit_logs_actor') > 0,
  'SELECT 1',
  'ALTER TABLE audit_logs ADD CONSTRAINT fk_audit_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL'
);
PREPARE add_actor_fk_stmt FROM @add_actor_fk;
EXECUTE add_actor_fk_stmt;
DEALLOCATE PREPARE add_actor_fk_stmt;
SET NAMES utf8mb4;
