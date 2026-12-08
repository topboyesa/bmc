-- Bumala Miracle Centre website: database tables.
-- Run automatically by install/index.php. Safe to run more than once.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('super','editor','finance') NOT NULL DEFAULT 'editor',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_la_email (email, attempted_at),
  KEY idx_la_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A gallery is any place on the site that shows photos: the welcome banner, the
-- "Inside our gatherings" carousel, each ministry tab, the M-Pesa poster, each project.
CREATE TABLE IF NOT EXISTS galleries (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(60) NOT NULL,
  kind ENUM('hero','gallery','ministry','poster','project') NOT NULL,
  title VARCHAR(120) NOT NULL,
  blurb TEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gallery_slug (slug),
  KEY idx_gallery_kind (kind, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Files live in uploads/<file_base>-<width>.<ext>, one file per width listed in `widths`.
CREATE TABLE IF NOT EXISTS images (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  gallery_id INT UNSIGNED NOT NULL,
  file_base VARCHAR(40) NOT NULL,
  ext VARCHAR(4) NOT NULL,
  widths VARCHAR(40) NOT NULL,
  width SMALLINT UNSIGNED NOT NULL,
  height SMALLINT UNSIGNED NOT NULL,
  color CHAR(7) NOT NULL DEFAULT '#1c2c45',
  alt VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  uploaded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_images_gallery (gallery_id, sort_order),
  KEY idx_images_file (file_base),
  CONSTRAINT fk_images_gallery FOREIGN KEY (gallery_id) REFERENCES galleries (id) ON DELETE CASCADE,
  CONSTRAINT fk_images_admin FOREIGN KEY (uploaded_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS projects (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  gallery_id INT UNSIGNED NULL,
  title VARCHAR(150) NOT NULL,
  summary TEXT NULL,
  goal_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  status ENUM('ongoing','planned','completed','hidden') NOT NULL DEFAULT 'ongoing',
  color_slot TINYINT UNSIGNED NULL,
  start_date DATE NULL,
  target_date DATE NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_projects_status (status, sort_order),
  CONSTRAINT fk_projects_gallery FOREIGN KEY (gallery_id) REFERENCES galleries (id) ON DELETE SET NULL,
  CONSTRAINT fk_projects_admin FOREIGN KEY (created_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mpesa_transactions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_token CHAR(32) NOT NULL,
  merchant_request_id VARCHAR(64) NULL,
  checkout_request_id VARCHAR(64) NULL,
  phone VARCHAR(12) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  purpose VARCHAR(20) NOT NULL,
  project_id INT UNSIGNED NULL,
  account_ref VARCHAR(12) NOT NULL,
  env VARCHAR(10) NOT NULL,
  status ENUM('pending','success','failed','cancelled','timeout') NOT NULL DEFAULT 'pending',
  result_code INT NULL,
  result_desc VARCHAR(255) NULL,
  mpesa_receipt VARCHAR(20) NULL,
  ip VARCHAR(45) NULL,
  callback_payload MEDIUMTEXT NULL,
  last_queried_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mpesa_token (public_token),
  UNIQUE KEY uq_mpesa_checkout (checkout_request_id),
  KEY idx_mpesa_status (status, created_at),
  KEY idx_mpesa_ip (ip, created_at),
  KEY idx_mpesa_phone (phone, created_at),
  CONSTRAINT fk_mpesa_project FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Money given to a project: M-Pesa gifts are added automatically; cash and bank
-- deposits are recorded by the treasurer. 'opening' = raised before the project went online
-- (counted in totals, left out of the month-by-month chart).
CREATE TABLE IF NOT EXISTS contributions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  source ENUM('mpesa','cash','bank','other','opening') NOT NULL DEFAULT 'cash',
  note VARCHAR(255) NULL,
  received_on DATE NOT NULL,
  mpesa_txn_id INT UNSIGNED NULL,
  recorded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_contrib_mpesa (mpesa_txn_id),
  KEY idx_contrib_project (project_id, received_on),
  CONSTRAINT fk_contrib_project FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE,
  CONSTRAINT fk_contrib_mpesa FOREIGN KEY (mpesa_txn_id) REFERENCES mpesa_transactions (id) ON DELETE SET NULL,
  CONSTRAINT fk_contrib_admin FOREIGN KEY (recorded_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id INT UNSIGNED NULL,
  actor_name VARCHAR(100) NULL,
  action VARCHAR(60) NOT NULL,
  details VARCHAR(500) NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_log_created (created_at),
  CONSTRAINT fk_log_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_kv (
  k VARCHAR(64) NOT NULL,
  v TEXT NOT NULL,
  expires_at DATETIME NULL,
  PRIMARY KEY (k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
