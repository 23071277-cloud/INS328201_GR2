-- Manual migration proposal for building-level anomaly alerts.
-- Do not run until the database owner has reviewed and approved this change.
-- Existing alert rows and audit history are not rewritten.
--
-- Verified target: MariaDB 10.4.32; alerts/buildings use InnoDB;
-- alerts.apartment_id is INT UNSIGNED NOT NULL with fk_alert_apartment;
-- buildings.id is INT UNSIGNED. The target database is energy_dss.
--
-- Run only after backup, preflight, maintenance coordination and explicit approval.
-- ALTER TABLE implicitly commits in MariaDB; this file is not atomic and must not
-- be blindly rerun after a partial failure. Stop and inspect metadata if any
-- statement fails.

ALTER TABLE alerts
    MODIFY COLUMN apartment_id INT UNSIGNED NULL,
    ADD COLUMN building_id INT UNSIGNED NULL AFTER meter_id,
    ADD INDEX idx_alert_building (building_id),
    ADD UNIQUE INDEX uq_alert_building_dedupe (alert_rule_id, building_id, billing_period_id),
    ADD CONSTRAINT fk_alert_building
        FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE RESTRICT,
    ADD CONSTRAINT chk_alert_scope_target CHECK (
        (building_id IS NULL AND apartment_id IS NOT NULL)
        OR
        (building_id IS NOT NULL AND apartment_id IS NULL AND meter_id IS NULL
            AND alert_rule_id IS NOT NULL AND alert_type = 'threshold' AND source = 'rule')
    );

-- Application invariants for new building alerts:
--   building_id is set; apartment_id and meter_id are NULL.
--   alert_rule_id is set; source='rule'; alert_type='threshold'.
-- CHECK prevents missing or ambiguous apartment/building targets. The existing
-- apartment/meter dedupe keys remain unchanged. MariaDB permits multiple NULLs
-- in unique indexes; uq_alert_building_dedupe only deduplicates non-NULL building
-- targets, while uq_alert_dedupe continues to protect apartment/meter alerts.
