CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS credit_cases (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  bureau VARCHAR(80) NOT NULL,
  item_type VARCHAR(100) NOT NULL,
  creditor_name VARCHAR(190) NOT NULL,
  account_reference VARCHAR(80) DEFAULT NULL,
  reported_information TEXT NOT NULL,
  reason_disputed TEXT NOT NULL,
  requested_resolution TEXT NOT NULL,
  evidence_summary TEXT DEFAULT NULL,
  generated_letter MEDIUMTEXT DEFAULT NULL,
  status ENUM('draft','ready_for_review','sent','response_received','closed') NOT NULL DEFAULT 'draft',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_credit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS funding_applications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  applicant_type ENUM('business','individual') NOT NULL,
  applicant_name VARCHAR(190) NOT NULL,
  business_name VARCHAR(190) DEFAULT NULL,
  industry VARCHAR(120) DEFAULT NULL,
  time_in_business VARCHAR(80) DEFAULT NULL,
  monthly_revenue DECIMAL(14,2) DEFAULT NULL,
  requested_amount DECIMAL(14,2) NOT NULL,
  funding_purpose TEXT NOT NULL,
  state_code CHAR(2) DEFAULT NULL,
  status ENUM('submitted','in_review','more_information_needed','matched','closed') NOT NULL DEFAULT 'submitted',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_funding_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lenders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  product_type VARCHAR(120) NOT NULL,
  min_monthly_revenue DECIMAL(14,2) DEFAULT NULL,
  min_time_in_business_months INT DEFAULT NULL,
  min_amount DECIMAL(14,2) DEFAULT NULL,
  max_amount DECIMAL(14,2) DEFAULT NULL,
  states_supported VARCHAR(255) DEFAULT NULL,
  application_url VARCHAR(500) DEFAULT NULL,
  verified TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  criteria_notes TEXT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED DEFAULT NULL,
  event_name VARCHAR(120) NOT NULL,
  details VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(user_id),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
