-- Day 4: traffic logging + admin support
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS visits (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    path       VARCHAR(255) NOT NULL,
    post_id    INT UNSIGNED NULL,
    referrer   VARCHAR(190) NULL,
    device     ENUM('desktop','mobile','tablet','bot') NOT NULL DEFAULT 'desktop',
    ua         VARCHAR(190) NULL,
    ip_hash    CHAR(16) NOT NULL,
    visited_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_time (visited_at),
    KEY idx_path_time (path, visited_at),
    KEY idx_post (post_id, visited_at),
    KEY idx_ip_time (ip_hash, visited_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_hash     CHAR(16) NOT NULL,
    email       VARCHAR(190) NULL,
    success     TINYINT(1) NOT NULL DEFAULT 0,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip_time (ip_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users
    ADD COLUMN last_login_at DATETIME NULL AFTER avatar;
