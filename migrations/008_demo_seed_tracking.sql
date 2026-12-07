CREATE TABLE IF NOT EXISTS seed_demo_records (
  seed_key VARCHAR(120) NOT NULL PRIMARY KEY,
  entity_type ENUM('user','product','inquiry','wholesale_request') NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_seed_demo_entity (entity_type,entity_id),
  INDEX idx_seed_demo_type (entity_type,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET NAMES utf8mb4;
