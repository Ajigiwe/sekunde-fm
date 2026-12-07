-- Deploy engine: one row per deploy attempt, for the audit trail on /admin/deploy
CREATE TABLE IF NOT EXISTS deploys (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sha         CHAR(40)        NOT NULL,
    branch      VARCHAR(120)    NOT NULL,
    actor_id    INT UNSIGNED    NULL,
    status      ENUM('ok','failed','rolled_back') NOT NULL DEFAULT 'ok',
    files       INT UNSIGNED    NOT NULL DEFAULT 0,
    snapshot    VARCHAR(255)    NULL,
    note        VARCHAR(255)    NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (`key`, `value`) VALUES
    ('deploy_repo', 'Ajigiwe/sekunde-fm'),
    ('deploy_branch', 'main'),
    ('deploy_enabled', '1')
ON DUPLICATE KEY UPDATE `value` = `value`;
