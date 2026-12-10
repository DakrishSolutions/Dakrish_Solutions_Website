-- Import in cPanel -> phpMyAdmin -> (select your database) -> Import / SQL tab
CREATE TABLE IF NOT EXISTS jobs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(160) NOT NULL UNIQUE,
  title VARCHAR(180) NOT NULL,
  location VARCHAR(180) NOT NULL,
  employment_type VARCHAR(100) NOT NULL DEFAULT 'Full-time',
  summary VARCHAR(500) NOT NULL,
  description TEXT NOT NULL,
  requirements TEXT NOT NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_jobs_active_updated (is_active, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS job_applications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  job_id BIGINT UNSIGNED NULL,
  job_title VARCHAR(180) NOT NULL,
  full_name VARCHAR(160) NOT NULL,
  email VARCHAR(320) NOT NULL,
  phone VARCHAR(60) NULL,
  linkedin_url VARCHAR(500) NULL,
  resume_url VARCHAR(500) NULL,
  resume_name VARCHAR(255) NULL,
  cover_note TEXT NULL,
  answers_json LONGTEXT NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'new',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_applications_created (created_at),
  INDEX idx_applications_status (status),
  CONSTRAINT fk_applications_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS submission_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(64) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_submission_ip (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
