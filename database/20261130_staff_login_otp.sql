CREATE TABLE IF NOT EXISTS staff_login_otp_accounts (
 employee_id INT NOT NULL PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS staff_login_otp (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 employee_id INT NOT NULL,
 challenge_hash CHAR(64) NOT NULL,
 code_hash VARCHAR(255) NOT NULL,
 channel VARCHAR(12) NOT NULL,
 created_at DATETIME NOT NULL,
 expires_at DATETIME NOT NULL,
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 used_at DATETIME NULL,
 INDEX employee_created (employee_id, created_at),
 UNIQUE KEY challenge (challenge_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
