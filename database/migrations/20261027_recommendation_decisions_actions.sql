-- MANUALLY APPLIED to energy_dss on 2026-10-27. Documentation/fresh-install DDL only.
-- Do not rerun when the tables/triggers already exist. The application verifies this schema at runtime.
CREATE TABLE recommendation_decisions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 recommendation_id BIGINT UNSIGNED NULL, recommendation_revision_id BIGINT UNSIGNED NULL,
 decision_type ENUM('chap_nhan','tu_choi','yeu_cau_kiem_tra') NOT NULL,
 reason VARCHAR(500) NULL, inspection_case_id BIGINT UNSIGNED NULL,
 decided_by INT UNSIGNED NOT NULL, decided_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_recdecision_id_type(id,decision_type), UNIQUE KEY uq_recdecision_legacy(recommendation_id),
 UNIQUE KEY uq_recdecision_revision(recommendation_revision_id), UNIQUE KEY uq_recdecision_case(inspection_case_id),
 KEY idx_recdecision_type_time(decision_type,decided_at), KEY idx_recdecision_actor(decided_by),
 CONSTRAINT fk_recdecision_actor FOREIGN KEY(decided_by) REFERENCES users(id),
 CONSTRAINT fk_recdecision_case FOREIGN KEY(inspection_case_id) REFERENCES inspection_cases(id),
 CONSTRAINT fk_recdecision_legacy FOREIGN KEY(recommendation_id) REFERENCES recommendations(id),
 CONSTRAINT fk_recdecision_revision FOREIGN KEY(recommendation_revision_id) REFERENCES recommendation_revisions(id),
 CONSTRAINT chk_recdecision_target CHECK((recommendation_id IS NOT NULL AND recommendation_revision_id IS NULL) OR (recommendation_id IS NULL AND recommendation_revision_id IS NOT NULL)),
 CONSTRAINT chk_recdecision_reason CHECK(decision_type='chap_nhan' OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason))>0)),
 CONSTRAINT chk_recdecision_inspection CHECK((decision_type='yeu_cau_kiem_tra' AND inspection_case_id IS NOT NULL) OR (decision_type IN('chap_nhan','tu_choi') AND inspection_case_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE recommendation_actions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, recommendation_decision_id BIGINT UNSIGNED NOT NULL,
 origin_decision_type ENUM('chap_nhan','tu_choi','yeu_cau_kiem_tra') NOT NULL DEFAULT 'chap_nhan',
 idempotency_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, content VARCHAR(500) NOT NULL,
 assigned_to INT UNSIGNED NOT NULL, due_at DATETIME NULL,
 status ENUM('cho_thuc_hien','dang_thuc_hien','hoan_thanh','da_huy') NOT NULL DEFAULT 'cho_thuc_hien',
 completed_at DATETIME NULL,cancelled_at DATETIME NULL,created_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_recaction_idempotency(idempotency_key),KEY idx_recaction_decision_type(recommendation_decision_id,origin_decision_type),
 KEY idx_recaction_assignee_status(assigned_to,status),KEY idx_recaction_overdue(status,due_at),KEY idx_recaction_creator(created_by),
 CONSTRAINT fk_recaction_assignee FOREIGN KEY(assigned_to) REFERENCES users(id),CONSTRAINT fk_recaction_creator FOREIGN KEY(created_by) REFERENCES users(id),
 CONSTRAINT fk_recaction_decision_type FOREIGN KEY(recommendation_decision_id,origin_decision_type) REFERENCES recommendation_decisions(id,decision_type),
 CONSTRAINT chk_recaction_origin CHECK(origin_decision_type='chap_nhan'),CONSTRAINT chk_recaction_content CHECK(CHAR_LENGTH(TRIM(content))>0),
 CONSTRAINT chk_recaction_completion CHECK((status='hoan_thanh' AND completed_at IS NOT NULL AND cancelled_at IS NULL) OR (status='da_huy' AND cancelled_at IS NOT NULL AND completed_at IS NULL) OR (status IN('cho_thuc_hien','dang_thuc_hien') AND completed_at IS NULL AND cancelled_at IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DELIMITER $$
CREATE TRIGGER rec_decision_no_update BEFORE UPDATE ON recommendation_decisions FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable recommendation decision'; END$$
CREATE TRIGGER rec_decision_no_delete BEFORE DELETE ON recommendation_decisions FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Preserve recommendation decision history'; END$$
CREATE TRIGGER rec_action_no_delete BEFORE DELETE ON recommendation_actions FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Preserve recommendation action history'; END$$
DELIMITER ;
