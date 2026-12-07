-- Sekunde FM — schema (MariaDB 10.4 / MySQL 5.7+)
-- Day 0: tables for the PHP rebuild. utf8mb4 throughout (Fante/Twi diacritics + emoji safe).

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(120) NOT NULL,
    slug          VARCHAR(120) NOT NULL UNIQUE,
    email         VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('admin','editor') NOT NULL DEFAULT 'editor',
    bio           TEXT NULL,
    avatar        VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(80) NOT NULL,
    slug        VARCHAR(80) NOT NULL UNIQUE,
    description VARCHAR(255) NULL,
    position    SMALLINT NOT NULL DEFAULT 0,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    legacy_wp_id INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS posts (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug           VARCHAR(200) NOT NULL,
    title          VARCHAR(255) NOT NULL,
    dek            VARCHAR(500) NULL,
    body           MEDIUMTEXT NOT NULL,
    category_id    INT UNSIGNED NULL,
    author_id      INT UNSIGNED NULL,
    image          VARCHAR(255) NULL,
    image_credit   VARCHAR(160) NULL,
    status         ENUM('draft','published','scheduled') NOT NULL DEFAULT 'draft',
    is_breaking    TINYINT(1) NOT NULL DEFAULT 0,
    is_featured    TINYINT(1) NOT NULL DEFAULT 0,
    views          INT UNSIGNED NOT NULL DEFAULT 0,
    seo_title      VARCHAR(255) NULL,
    seo_description VARCHAR(320) NULL,
    published_at   DATETIME NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    legacy_wp_id   INT UNSIGNED NULL,
    UNIQUE KEY uniq_slug_date (slug, published_at),
    KEY idx_live (status, published_at),
    KEY idx_cat_live (category_id, status, published_at),
    CONSTRAINT fk_posts_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL,
    CONSTRAINT fk_posts_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS post_tags (
    post_id INT UNSIGNED NOT NULL,
    tag     VARCHAR(80) NOT NULL,
    PRIMARY KEY (post_id, tag),
    CONSTRAINT fk_tags_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    path       VARCHAR(255) NOT NULL,
    width      SMALLINT UNSIGNED NULL,
    height     SMALLINT UNSIGNED NULL,
    alt        VARCHAR(255) NULL,
    mime       VARCHAR(60) NOT NULL DEFAULT 'image/webp',
    bytes      INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    `key`   VARCHAR(60) PRIMARY KEY,
    `value` TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS redirects (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    from_path VARCHAR(255) NOT NULL UNIQUE,
    to_path   VARCHAR(255) NOT NULL,
    code      SMALLINT NOT NULL DEFAULT 301
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS page_cache (
    path_hash CHAR(40) PRIMARY KEY,
    html      MEDIUMTEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    KEY idx_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (`key`, `value`) VALUES
    ('site_name',     'Sekunde FM'),
    ('tagline',       'Adze Papa Aba Fie'),
    ('stream_url',    ''),
    ('primary_color', '#0047AB'),
    ('alert_color',   '#C1121F'),
    ('navy',          '#001830'),
    ('accent_gold',   '#FFD848')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
