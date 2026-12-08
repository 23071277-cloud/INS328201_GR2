-- =====================================================================================
-- Energy DSS - Phase 4 - 03 HOÀN TÁC user_notifications
-- Đích: MariaDB 10.4.32 (XAMPP), CSDL `energy_dss` có sẵn. KHÔNG tạo CSDL mới.
-- Chỉ xóa bảng khi bảng RỖNG, để không mất lịch sử thông báo đã ghi. Nếu đã có dữ liệu: in ra số dòng và không làm gì
-- (khi đó cần quyết định riêng; ứng dụng tự ẩn tính năng khi không có bảng).
-- =====================================================================================

SET @exists := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'user_notifications');
SET @rows := IF(@exists = 0, 0, (SELECT COUNT(*) FROM `energy_dss`.`user_notifications`));
SET @sql := IF(@exists = 0, 'SELECT ''user_notifications'' AS object_name, ''không có - bỏ qua'' AS result',
            IF(@rows > 0, CONCAT('SELECT ''user_notifications'' AS object_name, ''KHÔNG XÓA: bảng có ', @rows, ' dòng'' AS result'),
               'DROP TABLE `energy_dss`.`user_notifications`'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
