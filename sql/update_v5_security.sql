-- v5 (MVC + security). These tables are created automatically on the first request;
-- run this in phpMyAdmin only if your database user cannot CREATE TABLE.
CREATE TABLE IF NOT EXISTS security_events (id BIGINT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL, type VARCHAR(30) NOT NULL,
  severity TINYINT NOT NULL DEFAULT 1, method VARCHAR(8) NULL, uri VARCHAR(500) NULL, field VARCHAR(120) NULL, payload VARCHAR(500) NULL, user_agent VARCHAR(300) NULL,
  referer VARCHAR(300) NULL, user_id INT NULL, action VARCHAR(20) NOT NULL DEFAULT 'logged', created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_ip (ip, created_at), KEY k_time (created_at), KEY k_type (type)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS blocked_ips (id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL UNIQUE, reason VARCHAR(255) NULL,
  blocked_until DATETIME NULL, hits INT NOT NULL DEFAULT 0, created_by INT NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rate_limits (k VARCHAR(120) NOT NULL PRIMARY KEY, hits INT NOT NULL DEFAULT 0, reset_at INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO settings (k, v) VALUES ('sec_ready', '2') ON DUPLICATE KEY UPDATE v = '2';
