-- Meter billing-period eligibility and immutable historical populations.
-- Safe for existing data: legacy meters retain effective_from = NULL; no readings,
-- charges, decisions, statuses, audit records, or existing meter dates are rewritten.
-- Review/backup the target database before applying. MySQL DDL auto-commits.

SET @meter_eligibility_column := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'meters' AND COLUMN_NAME = 'effective_from'
);
SET @meter_eligibility_ddl := IF(
    @meter_eligibility_column = 0,
    'ALTER TABLE meters ADD COLUMN effective_from DATE NULL DEFAULT NULL COMMENT ''NULL is legacy grandfathered data; new meter eligibility starts on this date'' AFTER status',
    'SELECT 1'
);
PREPARE meter_eligibility_stmt FROM @meter_eligibility_ddl;
EXECUTE meter_eligibility_stmt;
DEALLOCATE PREPARE meter_eligibility_stmt;

SET @meter_eligibility_index := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'meters' AND INDEX_NAME = 'idx_meters_effective_from'
);
SET @meter_eligibility_ddl := IF(
    @meter_eligibility_index = 0,
    'CREATE INDEX idx_meters_effective_from ON meters (effective_from)',
    'SELECT 1'
);
PREPARE meter_eligibility_stmt FROM @meter_eligibility_ddl;
EXECUTE meter_eligibility_stmt;
DEALLOCATE PREPARE meter_eligibility_stmt;

CREATE TABLE IF NOT EXISTS billing_period_meter_snapshots (
    billing_period_id INT UNSIGNED NOT NULL PRIMARY KEY,
    source ENUM('migration','locked') NOT NULL,
    captured_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_period_meter_snapshot_period
        FOREIGN KEY (billing_period_id) REFERENCES billing_periods(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS billing_period_meter_memberships (
    billing_period_id INT UNSIGNED NOT NULL,
    meter_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (billing_period_id, meter_id),
    INDEX idx_period_meter_membership_meter (meter_id),
    CONSTRAINT fk_period_meter_membership_snapshot
        FOREIGN KEY (billing_period_id) REFERENCES billing_period_meter_snapshots(billing_period_id) ON DELETE RESTRICT,
    CONSTRAINT fk_period_meter_membership_meter
        FOREIGN KEY (meter_id) REFERENCES meters(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Only an explicit 'mo' period is dynamic/open. Empty or unknown legacy statuses
-- are snapshotted as historical; auditable meter creation after period end excludes
-- that meter unless a reading already records its historical association.
INSERT IGNORE INTO billing_period_meter_snapshots (billing_period_id, source)
SELECT id, 'migration'
FROM billing_periods
WHERE status <> 'mo';

INSERT IGNORE INTO billing_period_meter_memberships (billing_period_id, meter_id)
SELECT p.id, m.id
FROM billing_periods p
JOIN meters m
JOIN apartments a ON a.id = m.apartment_id
WHERE p.status <> 'mo'
  AND (
      EXISTS (
          SELECT 1 FROM meter_readings r
          WHERE r.billing_period_id = p.id AND r.meter_id = m.id
      )
      OR (
          m.status = 'hoat_dong'
          AND a.status = 'hoat_dong'
          AND (m.effective_from IS NULL OR m.effective_from <= p.start_date)
          AND NOT EXISTS (
              SELECT 1 FROM audit_logs l
              WHERE l.entity_type = 'meter'
                AND l.action = 'create'
                AND CAST(l.entity_id AS UNSIGNED) = m.id
                AND l.created_at >= DATE_ADD(p.end_date, INTERVAL 1 DAY)
          )
      )
  );
