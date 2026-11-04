USE eksathe_bangladesh;

CREATE TABLE IF NOT EXISTS mp_product_wholesale_pricing (
  product_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  minimum_order_quantity INT UNSIGNED NOT NULL DEFAULT 1,
  price_50 DECIMAL(12,2) NULL,
  price_200 DECIMAL(12,2) NULL,
  price_500 DECIMAL(12,2) NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_mp_wholesale_pricing_product FOREIGN KEY (product_id) REFERENCES mp_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mp_wholesale_rfqs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  buyer_id BIGINT UNSIGNED NOT NULL,
  product_name VARCHAR(180) NOT NULL,
  details TEXT NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit VARCHAR(40) NOT NULL,
  target_unit_price DECIMAL(12,2) NULL,
  recipient_name VARCHAR(150) NOT NULL,
  recipient_phone VARCHAR(30) NOT NULL,
  delivery_address VARCHAR(255) NOT NULL,
  delivery_district VARCHAR(120) NOT NULL,
  delivery_postal_code VARCHAR(20) NULL,
  status ENUM('open','accepted','cancelled') NOT NULL DEFAULT 'open',
  accepted_quote_id BIGINT UNSIGNED NULL,
  order_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_mp_wholesale_rfqs_board (status,created_at),
  INDEX idx_mp_wholesale_rfqs_buyer (buyer_id,created_at),
  CONSTRAINT fk_mp_wholesale_rfq_buyer FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_mp_wholesale_rfq_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mp_wholesale_quotes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rfq_id BIGINT UNSIGNED NOT NULL,
  seller_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  product_title VARCHAR(180) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit VARCHAR(40) NOT NULL,
  unit_price DECIMAL(12,2) NOT NULL,
  total_price DECIMAL(12,2) NOT NULL,
  status ENUM('pending','accepted','rejected','withdrawn') NOT NULL DEFAULT 'pending',
  order_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mp_wholesale_quote_seller (rfq_id,seller_id),
  INDEX idx_mp_wholesale_quotes_rfq (rfq_id,status,total_price),
  INDEX idx_mp_wholesale_quotes_seller (seller_id,created_at),
  CONSTRAINT fk_mp_wholesale_quote_rfq FOREIGN KEY (rfq_id) REFERENCES mp_wholesale_rfqs(id) ON DELETE CASCADE,
  CONSTRAINT fk_mp_wholesale_quote_seller FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_mp_wholesale_quote_product FOREIGN KEY (product_id) REFERENCES mp_products(id) ON DELETE RESTRICT,
  CONSTRAINT fk_mp_wholesale_quote_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
