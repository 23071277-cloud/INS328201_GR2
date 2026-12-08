-- =====================================================================================
-- Energy DSS - Phase 4 - 02 THÊM RÀNG BUỘC CHECK (M-07)
-- Đích: MariaDB 10.4.32 (XAMPP), CSDL `energy_dss` có sẵn. KHÔNG tạo CSDL mới.
-- ĐIỀU KIỆN: đã chạy 01 và xem P03. Đã SAO LƯU CSDL (Export toàn bộ, kèm trigger).
-- Mỗi ràng buộc được TỰ BẢO VỆ: chỉ ALTER TABLE khi (a) chưa có ràng buộc cùng tên và (b) dữ liệu hiện có 0 dòng vi phạm.
-- Nếu không đủ điều kiện, lệnh chỉ in ra lý do bỏ qua (SELECT) - không đổi gì. Không sửa / xóa dòng dữ liệu nào.
-- 2 quy tắc KHÔNG thêm (giữ ở tầng service, H-04): chk_pricing_origin, chk_alert_scope_target.
-- Mỗi ALTER TABLE dựng lại bảng (copy) → chạy ngoài giờ cao điểm. Hoàn tác: phase4_02_rollback_check_constraints.sql.
-- Nếu một lệnh báo lỗi (ví dụ máy chủ từ chối CHECK trên cột có khóa ngoại SET NULL), phpMyAdmin dừng tại đó:
-- các ràng buộc phía trên đã thêm vẫn giữ, gửi lại thông báo lỗi để quyết định giữ quy tắc đó ở tầng service.
-- =====================================================================================

-- chk_pricing_subtype (pricing_plans)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_pricing_subtype');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`pricing_plans` WHERE NOT ((price_type = 'utility' AND utility_type IS NOT NULL AND usage_type IS NOT NULL AND fee_type IS NULL) OR (price_type = 'fixed_fee' AND fee_type IS NOT NULL AND utility_type IS NULL AND usage_type IS NULL AND vat_percent IS NULL)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_pricing_subtype'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_pricing_subtype'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`pricing_plans` ADD CONSTRAINT `chk_pricing_subtype` CHECK ((price_type = ''utility'' AND utility_type IS NOT NULL AND usage_type IS NOT NULL AND fee_type IS NULL) OR (price_type = ''fixed_fee'' AND fee_type IS NOT NULL AND utility_type IS NULL AND usage_type IS NULL AND vat_percent IS NULL))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_pricing_flat_price (pricing_plans)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_pricing_flat_price');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`pricing_plans` WHERE NOT ((price_type = 'fixed_fee' AND flat_unit_price IS NOT NULL) OR (price_type = 'utility' AND usage_type = 'kinh_doanh' AND flat_unit_price IS NOT NULL) OR (price_type = 'utility' AND usage_type = 'sinh_hoat' AND flat_unit_price IS NULL)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_pricing_flat_price'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_pricing_flat_price'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`pricing_plans` ADD CONSTRAINT `chk_pricing_flat_price` CHECK ((price_type = ''fixed_fee'' AND flat_unit_price IS NOT NULL) OR (price_type = ''utility'' AND usage_type = ''kinh_doanh'' AND flat_unit_price IS NOT NULL) OR (price_type = ''utility'' AND usage_type = ''sinh_hoat'' AND flat_unit_price IS NULL))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_pricing_values (pricing_plans)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_pricing_values');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`pricing_plans` WHERE NOT ((flat_unit_price IS NULL OR flat_unit_price >= 0) AND (vat_percent IS NULL OR vat_percent BETWEEN 0 AND 100)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_pricing_values'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_pricing_values'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`pricing_plans` ADD CONSTRAINT `chk_pricing_values` CHECK ((flat_unit_price IS NULL OR flat_unit_price >= 0) AND (vat_percent IS NULL OR vat_percent BETWEEN 0 AND 100))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_pricing_lifecycle (pricing_plans)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_pricing_lifecycle');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`pricing_plans` WHERE NOT ((approval_status = 'da_duyet' AND status IS NOT NULL) OR (approval_status IN ('cho_duyet','tu_choi') AND status IS NULL)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_pricing_lifecycle'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_pricing_lifecycle'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`pricing_plans` ADD CONSTRAINT `chk_pricing_lifecycle` CHECK ((approval_status = ''da_duyet'' AND status IS NOT NULL) OR (approval_status IN (''cho_duyet'',''tu_choi'') AND status IS NULL))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_pricing_rejection (pricing_plans)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_pricing_rejection');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`pricing_plans` WHERE NOT (approval_status <> 'tu_choi' OR rejection_reason IS NOT NULL));
SET @sql := IF(@exists > 0, 'SELECT ''chk_pricing_rejection'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_pricing_rejection'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`pricing_plans` ADD CONSTRAINT `chk_pricing_rejection` CHECK (approval_status <> ''tu_choi'' OR rejection_reason IS NOT NULL)'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_tier_range (pricing_tiers)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_tier_range');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`pricing_tiers` WHERE NOT (tier_from >= 0 AND (tier_to IS NULL OR tier_to > tier_from) AND unit_price >= 0));
SET @sql := IF(@exists > 0, 'SELECT ''chk_tier_range'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_tier_range'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`pricing_tiers` ADD CONSTRAINT `chk_tier_range` CHECK (tier_from >= 0 AND (tier_to IS NULL OR tier_to > tier_from) AND unit_price >= 0)'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_alert_snapshot_json (alerts)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_alert_snapshot_json');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`alerts` WHERE NOT (snapshot_json IS NULL OR JSON_VALID(snapshot_json)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_alert_snapshot_json'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_alert_snapshot_json'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`alerts` ADD CONSTRAINT `chk_alert_snapshot_json` CHECK (snapshot_json IS NULL OR JSON_VALID(snapshot_json))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_alert_utility_type (alerts)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_alert_utility_type');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`alerts` WHERE NOT (utility_type IS NOT NULL OR alert_type = 'no_usage_consumption'));
SET @sql := IF(@exists > 0, 'SELECT ''chk_alert_utility_type'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_alert_utility_type'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`alerts` ADD CONSTRAINT `chk_alert_utility_type` CHECK (utility_type IS NOT NULL OR alert_type = ''no_usage_consumption'')'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_event_shape (alert_events)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_event_shape');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`alert_events` WHERE NOT ((event_type = 'state_change' AND new_status IS NOT NULL AND contact_type IS NULL AND contact_time IS NULL AND contact_result IS NULL) OR (event_type = 'contact' AND contact_type IS NOT NULL AND contact_time IS NOT NULL AND contact_result IS NOT NULL AND created_by IS NOT NULL AND old_status IS NULL AND new_status IS NULL AND old_priority IS NULL AND new_priority IS NULL)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_event_shape'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_event_shape'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`alert_events` ADD CONSTRAINT `chk_event_shape` CHECK ((event_type = ''state_change'' AND new_status IS NOT NULL AND contact_type IS NULL AND contact_time IS NULL AND contact_result IS NULL) OR (event_type = ''contact'' AND contact_type IS NOT NULL AND contact_time IS NOT NULL AND contact_result IS NOT NULL AND created_by IS NOT NULL AND old_status IS NULL AND new_status IS NULL AND old_priority IS NULL AND new_priority IS NULL))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_recrule_n_periods (recommendation_rules)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recrule_n_periods');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`recommendation_rules` WHERE NOT ((condition_type IN ('cl_zero_n_ky','vuot_nguong_lien_tiep') AND n_periods IS NOT NULL AND n_periods >= 1) OR (condition_type = 'khong_dat_muc_tieu' AND n_periods IS NULL)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_recrule_n_periods'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_recrule_n_periods'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`recommendation_rules` ADD CONSTRAINT `chk_recrule_n_periods` CHECK ((condition_type IN (''cl_zero_n_ky'',''vuot_nguong_lien_tiep'') AND n_periods IS NOT NULL AND n_periods >= 1) OR (condition_type = ''khong_dat_muc_tieu'' AND n_periods IS NULL))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_payment_amount (payment_transactions)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_payment_amount');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`payment_transactions` WHERE NOT (amount > 0));
SET @sql := IF(@exists > 0, 'SELECT ''chk_payment_amount'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_payment_amount'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`payment_transactions` ADD CONSTRAINT `chk_payment_amount` CHECK (amount > 0)'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_payment_payload (payment_transactions)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_payment_payload');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`payment_transactions` WHERE NOT (json_valid(raw_payload)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_payment_payload'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_payment_payload'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`payment_transactions` ADD CONSTRAINT `chk_payment_payload` CHECK (json_valid(raw_payload))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_payment_matched_charge (payment_transactions)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_payment_matched_charge');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`payment_transactions` WHERE NOT (match_status NOT IN ('matched','manual_matched','amount_mismatch','not_payable','already_paid') OR apartment_charge_id IS NOT NULL));
SET @sql := IF(@exists > 0, 'SELECT ''chk_payment_matched_charge'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_payment_matched_charge'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`payment_transactions` ADD CONSTRAINT `chk_payment_matched_charge` CHECK (match_status NOT IN (''matched'',''manual_matched'',''amount_mismatch'',''not_payable'',''already_paid'') OR apartment_charge_id IS NOT NULL)'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_payment_review (payment_transactions)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_payment_review');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`payment_transactions` WHERE NOT (match_status NOT IN ('manual_matched','ignored') OR (reviewed_at IS NOT NULL AND review_note IS NOT NULL)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_payment_review'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_payment_review'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`payment_transactions` ADD CONSTRAINT `chk_payment_review` CHECK (match_status NOT IN (''manual_matched'',''ignored'') OR (reviewed_at IS NOT NULL AND review_note IS NOT NULL))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_bar_amount (billing_adjustment_requests)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_bar_amount');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`billing_adjustment_requests` WHERE NOT (amount >= 0));
SET @sql := IF(@exists > 0, 'SELECT ''chk_bar_amount'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_bar_amount'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`billing_adjustment_requests` ADD CONSTRAINT `chk_bar_amount` CHECK (amount >= 0)'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_bar_separation (billing_adjustment_requests)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_bar_separation');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`billing_adjustment_requests` WHERE NOT (status <> 'approved' OR (decided_by IS NOT NULL AND decided_by <> initiated_by)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_bar_separation'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_bar_separation'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`billing_adjustment_requests` ADD CONSTRAINT `chk_bar_separation` CHECK (status <> ''approved'' OR (decided_by IS NOT NULL AND decided_by <> initiated_by))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_sd_amount (supplementary_debits)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_sd_amount');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`supplementary_debits` WHERE NOT (amount > 0));
SET @sql := IF(@exists > 0, 'SELECT ''chk_sd_amount'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_sd_amount'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`supplementary_debits` ADD CONSTRAINT `chk_sd_amount` CHECK (amount > 0)'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_recdecision_target (recommendation_decisions)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recdecision_target');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`recommendation_decisions` WHERE NOT ((recommendation_id IS NOT NULL AND recommendation_revision_id IS NULL) OR (recommendation_id IS NULL AND recommendation_revision_id IS NOT NULL)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_recdecision_target'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_recdecision_target'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`recommendation_decisions` ADD CONSTRAINT `chk_recdecision_target` CHECK ((recommendation_id IS NOT NULL AND recommendation_revision_id IS NULL) OR (recommendation_id IS NULL AND recommendation_revision_id IS NOT NULL))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_recdecision_reason (recommendation_decisions)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recdecision_reason');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`recommendation_decisions` WHERE NOT (decision_type='chap_nhan' OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason))>0)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_recdecision_reason'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_recdecision_reason'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`recommendation_decisions` ADD CONSTRAINT `chk_recdecision_reason` CHECK (decision_type=''chap_nhan'' OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason))>0))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_recdecision_inspection (recommendation_decisions)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recdecision_inspection');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`recommendation_decisions` WHERE NOT ((decision_type='yeu_cau_kiem_tra' AND inspection_case_id IS NOT NULL) OR (decision_type IN('chap_nhan','tu_choi') AND inspection_case_id IS NULL)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_recdecision_inspection'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_recdecision_inspection'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`recommendation_decisions` ADD CONSTRAINT `chk_recdecision_inspection` CHECK ((decision_type=''yeu_cau_kiem_tra'' AND inspection_case_id IS NOT NULL) OR (decision_type IN(''chap_nhan'',''tu_choi'') AND inspection_case_id IS NULL))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_recaction_origin (recommendation_actions)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recaction_origin');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`recommendation_actions` WHERE NOT (origin_decision_type='chap_nhan'));
SET @sql := IF(@exists > 0, 'SELECT ''chk_recaction_origin'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_recaction_origin'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`recommendation_actions` ADD CONSTRAINT `chk_recaction_origin` CHECK (origin_decision_type=''chap_nhan'')'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_recaction_content (recommendation_actions)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recaction_content');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`recommendation_actions` WHERE NOT (CHAR_LENGTH(TRIM(content))>0));
SET @sql := IF(@exists > 0, 'SELECT ''chk_recaction_content'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_recaction_content'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`recommendation_actions` ADD CONSTRAINT `chk_recaction_content` CHECK (CHAR_LENGTH(TRIM(content))>0)'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- chk_recaction_completion (recommendation_actions)
SET @exists := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'chk_recaction_completion');
SET @bad := (SELECT COUNT(*) FROM `energy_dss`.`recommendation_actions` WHERE NOT ((status='hoan_thanh' AND completed_at IS NOT NULL AND cancelled_at IS NULL) OR (status='da_huy' AND cancelled_at IS NOT NULL AND completed_at IS NULL) OR (status IN('cho_thuc_hien','dang_thuc_hien') AND completed_at IS NULL AND cancelled_at IS NULL)));
SET @sql := IF(@exists > 0, 'SELECT ''chk_recaction_completion'' AS rule_name, ''BỎ QUA: đã có'' AS result',
            IF(@bad > 0, CONCAT('SELECT ''chk_recaction_completion'' AS rule_name, ''BỎ QUA: còn ', @bad, ' dòng vi phạm - giữ ở tầng service'' AS result'),
               'ALTER TABLE `energy_dss`.`recommendation_actions` ADD CONSTRAINT `chk_recaction_completion` CHECK ((status=''hoan_thanh'' AND completed_at IS NOT NULL AND cancelled_at IS NULL) OR (status=''da_huy'' AND cancelled_at IS NOT NULL AND completed_at IS NULL) OR (status IN(''cho_thuc_hien'',''dang_thuc_hien'') AND completed_at IS NULL AND cancelled_at IS NULL))'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Kết quả: danh sách ràng buộc đã có sau khi chạy
SELECT 'KET_QUA' AS step, TABLE_NAME, CONSTRAINT_NAME FROM information_schema.CHECK_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME IN ('chk_pricing_subtype', 'chk_pricing_flat_price', 'chk_pricing_values', 'chk_pricing_lifecycle', 'chk_pricing_rejection', 'chk_tier_range', 'chk_alert_snapshot_json', 'chk_alert_utility_type', 'chk_event_shape', 'chk_recrule_n_periods', 'chk_payment_amount', 'chk_payment_payload', 'chk_payment_matched_charge', 'chk_payment_review', 'chk_bar_amount', 'chk_bar_separation', 'chk_sd_amount', 'chk_recdecision_target', 'chk_recdecision_reason', 'chk_recdecision_inspection', 'chk_recaction_origin', 'chk_recaction_content', 'chk_recaction_completion') ORDER BY TABLE_NAME, CONSTRAINT_NAME;
