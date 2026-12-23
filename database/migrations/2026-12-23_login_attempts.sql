-- MCD: failed login attempts, used to slow down password guessing (2026-12-23)
-- Run once on mcd_db:  mysql -uroot mcd_db < database/migrations/2026-12-23_login_attempts.sql

CREATE TABLE IF NOT EXISTS Login_Attempt (
    attempt_id   INT AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(255) NOT NULL,
    ip_address   VARCHAR(45)  NOT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_attempt (email, ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
