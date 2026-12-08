-- =====================================================================================
-- Energy DSS - Phase 4 - 02 HOÀN TÁC - GỠ CÁC RÀNG BUỘC CHECK ĐÃ THÊM
-- Đích: MariaDB 10.4.32 (XAMPP), CSDL `energy_dss` có sẵn. KHÔNG tạo CSDL mới.
-- Chỉ gỡ các ràng buộc do script 02 thêm (theo tên). Không đổi dữ liệu. Ràng buộc nào không có thì bỏ qua.
-- =====================================================================================

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_pricing_subtype');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`pricing_plans` DROP CONSTRAINT `chk_pricing_subtype`', 'SELECT ''chk_pricing_subtype'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_pricing_flat_price');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`pricing_plans` DROP CONSTRAINT `chk_pricing_flat_price`', 'SELECT ''chk_pricing_flat_price'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_pricing_values');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`pricing_plans` DROP CONSTRAINT `chk_pricing_values`', 'SELECT ''chk_pricing_values'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_pricing_lifecycle');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`pricing_plans` DROP CONSTRAINT `chk_pricing_lifecycle`', 'SELECT ''chk_pricing_lifecycle'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_pricing_rejection');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`pricing_plans` DROP CONSTRAINT `chk_pricing_rejection`', 'SELECT ''chk_pricing_rejection'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_tier_range');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`pricing_tiers` DROP CONSTRAINT `chk_tier_range`', 'SELECT ''chk_tier_range'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_alert_snapshot_json');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`alerts` DROP CONSTRAINT `chk_alert_snapshot_json`', 'SELECT ''chk_alert_snapshot_json'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_alert_utility_type');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`alerts` DROP CONSTRAINT `chk_alert_utility_type`', 'SELECT ''chk_alert_utility_type'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_event_shape');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`alert_events` DROP CONSTRAINT `chk_event_shape`', 'SELECT ''chk_event_shape'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recrule_n_periods');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`recommendation_rules` DROP CONSTRAINT `chk_recrule_n_periods`', 'SELECT ''chk_recrule_n_periods'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_payment_amount');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`payment_transactions` DROP CONSTRAINT `chk_payment_amount`', 'SELECT ''chk_payment_amount'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_payment_payload');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`payment_transactions` DROP CONSTRAINT `chk_payment_payload`', 'SELECT ''chk_payment_payload'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_payment_matched_charge');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`payment_transactions` DROP CONSTRAINT `chk_payment_matched_charge`', 'SELECT ''chk_payment_matched_charge'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_payment_review');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`payment_transactions` DROP CONSTRAINT `chk_payment_review`', 'SELECT ''chk_payment_review'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_bar_amount');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`billing_adjustment_requests` DROP CONSTRAINT `chk_bar_amount`', 'SELECT ''chk_bar_amount'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_bar_separation');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`billing_adjustment_requests` DROP CONSTRAINT `chk_bar_separation`', 'SELECT ''chk_bar_separation'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_sd_amount');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`supplementary_debits` DROP CONSTRAINT `chk_sd_amount`', 'SELECT ''chk_sd_amount'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recdecision_target');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`recommendation_decisions` DROP CONSTRAINT `chk_recdecision_target`', 'SELECT ''chk_recdecision_target'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recdecision_reason');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`recommendation_decisions` DROP CONSTRAINT `chk_recdecision_reason`', 'SELECT ''chk_recdecision_reason'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recdecision_inspection');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`recommendation_decisions` DROP CONSTRAINT `chk_recdecision_inspection`', 'SELECT ''chk_recdecision_inspection'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recaction_origin');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`recommendation_actions` DROP CONSTRAINT `chk_recaction_origin`', 'SELECT ''chk_recaction_origin'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recaction_content');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`recommendation_actions` DROP CONSTRAINT `chk_recaction_content`', 'SELECT ''chk_recaction_content'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recaction_completion');
SET @sql := IF(@exists > 0, 'ALTER TABLE `energy_dss`.`recommendation_actions` DROP CONSTRAINT `chk_recaction_completion`', 'SELECT ''chk_recaction_completion'' AS rule_name, ''không có - bỏ qua'' AS result');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
