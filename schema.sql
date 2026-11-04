CREATE DATABASE IF NOT EXISTS eksathe_bangladesh CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE eksathe_bangladesh;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(30) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('super_admin','management_admin','board_admin','compliance_admin','documentation_admin','system_admin','finance_admin','guest') NOT NULL DEFAULT 'guest',
  status ENUM('active','pending','suspended') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
