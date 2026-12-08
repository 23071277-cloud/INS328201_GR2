-- Prepared for separate deployment approval. Do not execute as part of application startup.
-- Durable, idempotent queue for DSS work after a period is fully approved.
CREATE TABLE dss_automation_jobs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    billing_period_id INT UNSIGNED NOT NULL,
    event_key VARCHAR(64) NOT NULL,
    requested_by INT UNSIGNED NULL,
    source ENUM('approval', 'recovery') NOT NULL,
    status ENUM('pending', 'processing', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    locked_at DATETIME NULL,
    result_json LONGTEXT NULL,
    last_error TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dss_automation_period_event (billing_period_id, event_key),
    KEY idx_dss_automation_due (status, available_at, id),
    KEY idx_dss_automation_lease (status, locked_at),
    CONSTRAINT fk_dss_automation_period FOREIGN KEY (billing_period_id)
        REFERENCES billing_periods (id) ON DELETE RESTRICT,
    CONSTRAINT fk_dss_automation_requester FOREIGN KEY (requested_by)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;
