-- Persistent in-app toast/notice history. No historical backfill is performed.
CREATE TABLE IF NOT EXISTS user_notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  event_key CHAR(32) NOT NULL,
  type ENUM('success','warning','error','info') NOT NULL,
  message VARCHAR(1000) NOT NULL,
  target_path VARCHAR(500) NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_notifications_event (event_key),
  INDEX idx_user_notifications_inbox (user_id, read_at, created_at),
  INDEX idx_user_notifications_type (user_id, type, created_at),
  CONSTRAINT fk_user_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
