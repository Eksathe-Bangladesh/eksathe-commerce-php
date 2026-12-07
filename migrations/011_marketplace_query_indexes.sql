SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS migration_011_add_marketplace_query_indexes;
DELIMITER $$
CREATE PROCEDURE migration_011_add_marketplace_query_indexes()
BEGIN
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'mp_products'
      AND INDEX_NAME = 'idx_mp_products_status_created'
  ) THEN
    CREATE INDEX idx_mp_products_status_created
      ON mp_products (status, created_at);
  END IF;

  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'mp_products'
      AND INDEX_NAME = 'idx_mp_products_status_category_created'
  ) THEN
    CREATE INDEX idx_mp_products_status_category_created
      ON mp_products (status, category, created_at);
  END IF;

  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'mp_wholesale_requests'
      AND INDEX_NAME = 'idx_mp_wholesale_public_created'
  ) THEN
    CREATE INDEX idx_mp_wholesale_public_created
      ON mp_wholesale_requests (is_public, created_at);
  END IF;
END$$
DELIMITER ;

CALL migration_011_add_marketplace_query_indexes();
DROP PROCEDURE migration_011_add_marketplace_query_indexes;
