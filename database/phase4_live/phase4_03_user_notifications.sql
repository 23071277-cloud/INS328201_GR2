-- =====================================================================================
-- Energy DSS - Phase 4 - 03 MIGRATION user_notifications (N-01) - BẢN ĐÃ RÀ SOÁT
-- Đích: MariaDB 10.4.32 (XAMPP), CSDL `energy_dss` có sẵn. KHÔNG tạo CSDL mới.
-- Thay cho database/migrations/20261112_user_notifications.sql khi chạy trên CSDL thật. Khác bản gốc:
--   * collation utf8mb4_general_ci (bản gốc unicode_ci, lệch với phần còn lại của CSDL) - giống schema cài mới;
--   * tên CSDL ghi rõ; tự kiểm tra điều kiện; không backfill dữ liệu cũ.
-- Giữ như bản gốc: khóa ngoại user_id → users.id ON DELETE CASCADE (ứng dụng không xóa người dùng, chỉ vô hiệu hóa).
-- TÁC ĐỘNG SAU KHI TẠO BẢNG: ứng dụng tự nhận ra bảng (Schema::hasTable) và bắt đầu LƯU mọi thông báo
--   (flash) của người dùng vào bảng này + hiện lịch sử thông báo. Không có dữ liệu cũ được chép vào.
-- Hoàn tác: phase4_03_rollback_user_notifications.sql.
-- =====================================================================================

SET @exists := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'user_notifications');
SET @uid := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'users' AND COLUMN_NAME = 'id');
SET @eng := (SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'users');
SET @sql := IF(@exists > 0, 'SELECT ''user_notifications'' AS object_name, ''BỎ QUA: bảng đã có - xem bước kiểm tra bên dưới'' AS result',
            IF(@uid IS NULL OR LOWER(@uid) <> 'int(10) unsigned' OR @eng <> 'InnoDB',
               CONCAT('SELECT ''user_notifications'' AS object_name, ''DỪNG: users.id = ', IFNULL(@uid, 'không có'), ', engine = ', IFNULL(@eng, '?'), ' (cần int(10) unsigned, InnoDB)'' AS result'),
               'CREATE TABLE `energy_dss`.`user_notifications` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `event_key` CHAR(32) NOT NULL,
  `type` ENUM(''success'',''warning'',''error'',''info'') NOT NULL,
  `message` VARCHAR(1000) NOT NULL,
  `target_path` VARCHAR(500) NULL,
  `read_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_user_notifications_event` (`event_key`),
  INDEX `idx_user_notifications_inbox` (`user_id`, `read_at`, `created_at`),
  INDEX `idx_user_notifications_type` (`user_id`, `type`, `created_at`),
  CONSTRAINT `fk_user_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `energy_dss`.`users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Nếu bảng đã có sẵn nhưng thiếu khóa chống trùng (Q07 từng báo thiếu uq_user_notifications_event): chỉ thêm khi không có event_key trùng
SET @has_uq := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'user_notifications' AND INDEX_NAME = 'uq_user_notifications_event');
SET @dups := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'user_notifications') = 0, 0,
            (SELECT COUNT(*) FROM (SELECT event_key FROM `energy_dss`.`user_notifications` GROUP BY event_key HAVING COUNT(*) > 1) d));
SET @sql := IF(@has_uq > 0, 'SELECT ''uq_user_notifications_event'' AS object_name, ''đã có'' AS result',
            IF(@dups > 0, CONCAT('SELECT ''uq_user_notifications_event'' AS object_name, ''BỎ QUA: ', @dups, ' event_key bị trùng'' AS result'),
               'ALTER TABLE `energy_dss`.`user_notifications` ADD UNIQUE KEY `uq_user_notifications_event` (`event_key`)'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Bảng có sẵn nhưng thiếu chỉ mục / khóa ngoại: thêm (khóa ngoại chỉ thêm khi không có user_id mồ côi)
SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'user_notifications');
SET @sql := IF(@t = 0 OR (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'user_notifications' AND INDEX_NAME = 'idx_user_notifications_inbox') > 0,
            'SELECT ''idx_user_notifications_inbox'' AS object_name, ''đã có / không cần'' AS result',
            'ALTER TABLE `energy_dss`.`user_notifications` ADD INDEX `idx_user_notifications_inbox` (`user_id`, `read_at`, `created_at`)');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := IF(@t = 0 OR (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'user_notifications' AND INDEX_NAME = 'idx_user_notifications_type') > 0,
            'SELECT ''idx_user_notifications_type'' AS object_name, ''đã có / không cần'' AS result',
            'ALTER TABLE `energy_dss`.`user_notifications` ADD INDEX `idx_user_notifications_type` (`user_id`, `type`, `created_at`)');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @orphans := IF(@t = 0, 0, (SELECT COUNT(*) FROM `energy_dss`.`user_notifications` n LEFT JOIN `energy_dss`.`users` u ON u.id = n.user_id WHERE u.id IS NULL));
SET @sql := IF(@t = 0 OR (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND TABLE_NAME = 'user_notifications' AND REFERENCED_TABLE_NAME = 'users') > 0,
            'SELECT ''fk_user_notifications_user'' AS object_name, ''đã có / không cần'' AS result',
            IF(@orphans > 0, CONCAT('SELECT ''fk_user_notifications_user'' AS object_name, ''BỎ QUA: ', @orphans, ' dòng có user_id không tồn tại'' AS result'),
               'ALTER TABLE `energy_dss`.`user_notifications` ADD CONSTRAINT `fk_user_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `energy_dss`.`users` (`id`) ON DELETE CASCADE'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Kiểm tra sau khi chạy
SELECT 'KET_QUA' AS step, t.TABLE_NAME, t.ENGINE, t.TABLE_COLLATION, t.TABLE_ROWS,
  (SELECT GROUP_CONCAT(DISTINCT INDEX_NAME ORDER BY INDEX_NAME) FROM information_schema.STATISTICS s WHERE s.TABLE_SCHEMA = t.TABLE_SCHEMA AND s.TABLE_NAME = t.TABLE_NAME) AS indexes,
  (SELECT GROUP_CONCAT(CONSTRAINT_NAME) FROM information_schema.REFERENTIAL_CONSTRAINTS r WHERE r.CONSTRAINT_SCHEMA = t.TABLE_SCHEMA AND r.TABLE_NAME = t.TABLE_NAME) AS foreign_keys
FROM information_schema.TABLES t WHERE t.TABLE_SCHEMA = 'energy_dss' AND t.TABLE_NAME = 'user_notifications';
