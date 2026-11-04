USE eksathe_bangladesh;

CREATE TABLE IF NOT EXISTS mp_categories (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_mp_categories_active (is_active,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO mp_categories (name) VALUES
('ইলেকট্রনিক্স'),
('মোবাইল ও কম্পিউটার'),
('ফ্যাশন ও পোশাক'),
('ঘর ও আসবাবপত্র'),
('স্বাস্থ্য ও সৌন্দর্য'),
('শিল্প ও নির্মাণ সামগ্রী'),
('অফিস ও স্টেশনারি'),
('খাদ্য ও পানীয়'),
('বই ও মিডিয়া'),
('যানবাহন ও যন্ত্রাংশ'),
('অন্যান্য');

INSERT IGNORE INTO mp_categories (name)
SELECT DISTINCT category FROM mp_products WHERE category <> '';

CREATE TABLE IF NOT EXISTS mp_coupons (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  discount_type ENUM('percentage','fixed') NOT NULL,
  discount_value DECIMAL(12,2) NOT NULL,
  minimum_subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
  max_discount DECIMAL(12,2) NULL,
  usage_limit INT UNSIGNED NULL,
  usage_count INT UNSIGNED NOT NULL DEFAULT 0,
  starts_at DATETIME NULL,
  expires_at DATETIME NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_mp_coupons_active_dates (is_active,starts_at,expires_at),
  CONSTRAINT fk_mp_coupon_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mp_coupon_redemptions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  coupon_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  checkout_group_id CHAR(32) NOT NULL UNIQUE,
  discount_amount DECIMAL(12,2) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mp_coupon_redemptions_coupon (coupon_id,created_at),
  INDEX idx_mp_coupon_redemptions_user (user_id,coupon_id,created_at),
  CONSTRAINT fk_mp_coupon_redemption_coupon FOREIGN KEY (coupon_id) REFERENCES mp_coupons(id) ON DELETE RESTRICT,
  CONSTRAINT fk_mp_coupon_redemption_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mp_order_coupon_discounts (
  order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  coupon_id BIGINT UNSIGNED NOT NULL,
  discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mp_order_coupon_coupon (coupon_id),
  CONSTRAINT fk_mp_order_coupon_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_mp_order_coupon_coupon FOREIGN KEY (coupon_id) REFERENCES mp_coupons(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
