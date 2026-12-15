-- Esru Apartment and Building Rent Management System
-- MySQL 5.7+ / MariaDB 10.3+
-- Import this file into an empty database (e.g. via phpMyAdmin > Import).

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(20) NOT NULL UNIQUE,
  email VARCHAR(120) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','tenant') NOT NULL DEFAULT 'tenant',
  national_id VARCHAR(60) NULL,
  emergency_name VARCHAR(120) NULL,
  emergency_phone VARCHAR(20) NULL,
  id_photo VARCHAR(255) NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS buildings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  address VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS units (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  type VARCHAR(40) NOT NULL DEFAULT 'Apartment',
  floor VARCHAR(20) NULL,
  bedrooms TINYINT UNSIGNED NULL,
  monthly_rent DECIMAL(12,2) NOT NULL DEFAULT 0,
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS leases (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  unit_id INT UNSIGNED NOT NULL,
  tenant_id INT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,
  monthly_rent DECIMAL(12,2) NOT NULL,
  deposit DECIMAL(12,2) NOT NULL DEFAULT 0,
  credit DECIMAL(12,2) NOT NULL DEFAULT 0,       -- overpayment carried to next bills
  due_day TINYINT UNSIGNED NOT NULL DEFAULT 5,   -- day of the Ethiopian month rent is due (1-30)
  status ENUM('active','ended') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bills (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lease_id INT UNSIGNED NOT NULL,
  eth_year SMALLINT UNSIGNED NOT NULL,
  eth_month TINYINT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  due_date DATE NOT NULL,
  status ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bill (lease_id, eth_year, eth_month),
  FOREIGN KEY (lease_id) REFERENCES leases(id) ON DELETE CASCADE,
  INDEX (status), INDEX (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payment_accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  method ENUM('bank','telebirr','cbebirr','mpesa','other') NOT NULL DEFAULT 'bank',
  provider VARCHAR(80) NOT NULL,          -- e.g. Commercial Bank of Ethiopia
  account_name VARCHAR(120) NOT NULL,
  account_number VARCHAR(60) NOT NULL,
  app_link VARCHAR(255) NULL,             -- optional link that opens the bank / wallet app
  ussd VARCHAR(30) NULL,                  -- e.g. *127#
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  lease_id INT UNSIGNED NOT NULL,
  account_id INT UNSIGNED NULL,
  amount DECIMAL(12,2) NOT NULL,
  reference_no VARCHAR(60) NOT NULL,
  paid_on DATE NOT NULL,
  screenshot VARCHAR(255) NULL,            -- NULL for cash payments recorded by the owner
  note VARCHAR(255) NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  reject_reason VARCHAR(255) NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (tenant_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (lease_id) REFERENCES leases(id) ON DELETE CASCADE,
  FOREIGN KEY (account_id) REFERENCES payment_accounts(id) ON DELETE SET NULL,
  INDEX (status), INDEX (reference_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payment_bills (
  payment_id INT UNSIGNED NOT NULL,
  bill_id INT UNSIGNED NOT NULL,
  applied_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (payment_id, bill_id),
  FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE,
  FOREIGN KEY (bill_id) REFERENCES bills(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  body VARCHAR(500) NULL,
  link VARCHAR(255) NULL,
  ref_key VARCHAR(80) NULL,               -- prevents duplicate reminders
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_ref (user_id, ref_key),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(60) PRIMARY KEY,
  v TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- Default owner account  ->  phone: 0911000000   password: admin123  (change it after first login!)
INSERT INTO users (name, phone, password_hash, role, must_change_password)
VALUES ('Owner', '0911000000', '$2y$10$IaNnoiuUGi9.jgdnVPN3qua1S8qMr/32AIAjdFuwXG1yaM5doamcy', 'admin', 1);

INSERT INTO settings (k, v) VALUES
  ('business_name', 'Esru Apartment'),
  ('business_phone', '0911000000'),
  ('reminder_days', '3'),
  ('last_daily_run', '');

INSERT INTO payment_accounts (method, provider, account_name, account_number, app_link, ussd, sort_order) VALUES
  ('bank', 'Commercial Bank of Ethiopia (CBE)', 'Esru Apartment', '1000XXXXXXXXX', NULL, '*889#', 1),
  ('telebirr', 'telebirr', 'Esru Apartment', '09XXXXXXXX', NULL, '*127#', 2);
