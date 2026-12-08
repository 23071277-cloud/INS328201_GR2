-- Run once on databases created before 2026-11-05. Fresh installs already have users.email.
ALTER TABLE users ADD COLUMN IF NOT EXISTS email VARCHAR(255) NULL AFTER full_name;

CREATE TABLE inspection_assignment_notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 inspection_case_id BIGINT UNSIGNED NULL,
 recommendation_action_id BIGINT UNSIGNED NULL,
 assignment_revision INT UNSIGNED NOT NULL DEFAULT 1,
 assigned_to INT UNSIGNED NOT NULL,
 recipient_email VARCHAR(255) NULL,
 recipient_name VARCHAR(150) NOT NULL,
 subject VARCHAR(255) NOT NULL,
 body_html MEDIUMTEXT NOT NULL,
 body_text MEDIUMTEXT NOT NULL,
 transport VARCHAR(20) NOT NULL,
 status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
 last_error VARCHAR(500) NULL,
 sent_at DATETIME NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_inspection_assignment_event (inspection_case_id, assignment_revision),
 UNIQUE KEY uq_recommendation_assignment_event (recommendation_action_id, assignment_revision),
 KEY idx_assignment_notification_status (status, created_at),
 CONSTRAINT fk_assignment_notice_case FOREIGN KEY (inspection_case_id) REFERENCES inspection_cases(id),
 CONSTRAINT fk_assignment_notice_action FOREIGN KEY (recommendation_action_id) REFERENCES recommendation_actions(id),
 CONSTRAINT fk_assignment_notice_assignee FOREIGN KEY (assigned_to) REFERENCES users(id),
 CONSTRAINT fk_assignment_notice_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
