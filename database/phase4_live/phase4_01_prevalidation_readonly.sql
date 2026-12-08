-- =====================================================================================
-- Energy DSS - Phase 4 - 01 KIỂM TRA TRƯỚC (CHỈ ĐỌC)
-- Đích: MariaDB 10.4.32 (XAMPP), CSDL `energy_dss` có sẵn. KHÔNG tạo CSDL mới.
-- Chỉ có lệnh SELECT: không thay đổi cấu trúc hay dữ liệu. Chạy toàn bộ trong phpMyAdmin (tab SQL) và lưu kết quả.
-- P01 phiên bản máy chủ · P02 CHECK đang có · P03 số dòng VI PHẠM từng quy tắc CHECK (23 sẽ thêm + 2 giữ ở tầng service)
-- P04 khóa ngoại trên các bảng liên quan (MariaDB >= 10.5 / MySQL 8 không cho CHECK trên cột có ON DELETE/UPDATE SET NULL|CASCADE)
-- P05 điều kiện cho migration user_notifications.
-- Quy ước CHECK: một dòng chỉ vi phạm khi biểu thức = FALSE (NULL được coi là đạt).
-- =====================================================================================

SELECT 'P01' AS step, VERSION() AS server_version, @@sql_mode AS sql_mode, @@check_constraint_checks AS check_constraint_checks;

SELECT 'P02' AS step, cc.TABLE_NAME, cc.CONSTRAINT_NAME, cc.CHECK_CLAUSE
FROM information_schema.CHECK_CONSTRAINTS cc
WHERE cc.CONSTRAINT_SCHEMA = 'energy_dss'
ORDER BY cc.TABLE_NAME, cc.CONSTRAINT_NAME;

SELECT 'P03' AS step, 'pricing_plans' AS table_name, 'chk_pricing_subtype' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`pricing_plans`) AS total_rows
FROM `energy_dss`.`pricing_plans` WHERE NOT ((price_type = 'utility' AND utility_type IS NOT NULL AND usage_type IS NOT NULL AND fee_type IS NULL) OR (price_type = 'fixed_fee' AND fee_type IS NOT NULL AND utility_type IS NULL AND usage_type IS NULL AND vat_percent IS NULL))
UNION ALL
SELECT 'P03' AS step, 'pricing_plans' AS table_name, 'chk_pricing_flat_price' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`pricing_plans`) AS total_rows
FROM `energy_dss`.`pricing_plans` WHERE NOT ((price_type = 'fixed_fee' AND flat_unit_price IS NOT NULL) OR (price_type = 'utility' AND usage_type = 'kinh_doanh' AND flat_unit_price IS NOT NULL) OR (price_type = 'utility' AND usage_type = 'sinh_hoat' AND flat_unit_price IS NULL))
UNION ALL
SELECT 'P03' AS step, 'pricing_plans' AS table_name, 'chk_pricing_values' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`pricing_plans`) AS total_rows
FROM `energy_dss`.`pricing_plans` WHERE NOT ((flat_unit_price IS NULL OR flat_unit_price >= 0) AND (vat_percent IS NULL OR vat_percent BETWEEN 0 AND 100))
UNION ALL
SELECT 'P03' AS step, 'pricing_plans' AS table_name, 'chk_pricing_lifecycle' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`pricing_plans`) AS total_rows
FROM `energy_dss`.`pricing_plans` WHERE NOT ((approval_status = 'da_duyet' AND status IS NOT NULL) OR (approval_status IN ('cho_duyet','tu_choi') AND status IS NULL))
UNION ALL
SELECT 'P03' AS step, 'pricing_plans' AS table_name, 'chk_pricing_rejection' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`pricing_plans`) AS total_rows
FROM `energy_dss`.`pricing_plans` WHERE NOT (approval_status <> 'tu_choi' OR rejection_reason IS NOT NULL)
UNION ALL
SELECT 'P03' AS step, 'pricing_tiers' AS table_name, 'chk_tier_range' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`pricing_tiers`) AS total_rows
FROM `energy_dss`.`pricing_tiers` WHERE NOT (tier_from >= 0 AND (tier_to IS NULL OR tier_to > tier_from) AND unit_price >= 0)
UNION ALL
SELECT 'P03' AS step, 'alerts' AS table_name, 'chk_alert_snapshot_json' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`alerts`) AS total_rows
FROM `energy_dss`.`alerts` WHERE NOT (snapshot_json IS NULL OR JSON_VALID(snapshot_json))
UNION ALL
SELECT 'P03' AS step, 'alerts' AS table_name, 'chk_alert_utility_type' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`alerts`) AS total_rows
FROM `energy_dss`.`alerts` WHERE NOT (utility_type IS NOT NULL OR alert_type = 'no_usage_consumption')
UNION ALL
SELECT 'P03' AS step, 'alert_events' AS table_name, 'chk_event_shape' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`alert_events`) AS total_rows
FROM `energy_dss`.`alert_events` WHERE NOT ((event_type = 'state_change' AND new_status IS NOT NULL AND contact_type IS NULL AND contact_time IS NULL AND contact_result IS NULL) OR (event_type = 'contact' AND contact_type IS NOT NULL AND contact_time IS NOT NULL AND contact_result IS NOT NULL AND created_by IS NOT NULL AND old_status IS NULL AND new_status IS NULL AND old_priority IS NULL AND new_priority IS NULL))
UNION ALL
SELECT 'P03' AS step, 'recommendation_rules' AS table_name, 'chk_recrule_n_periods' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`recommendation_rules`) AS total_rows
FROM `energy_dss`.`recommendation_rules` WHERE NOT ((condition_type IN ('cl_zero_n_ky','vuot_nguong_lien_tiep') AND n_periods IS NOT NULL AND n_periods >= 1) OR (condition_type = 'khong_dat_muc_tieu' AND n_periods IS NULL))
UNION ALL
SELECT 'P03' AS step, 'payment_transactions' AS table_name, 'chk_payment_amount' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`payment_transactions`) AS total_rows
FROM `energy_dss`.`payment_transactions` WHERE NOT (amount > 0)
UNION ALL
SELECT 'P03' AS step, 'payment_transactions' AS table_name, 'chk_payment_payload' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`payment_transactions`) AS total_rows
FROM `energy_dss`.`payment_transactions` WHERE NOT (json_valid(raw_payload))
UNION ALL
SELECT 'P03' AS step, 'payment_transactions' AS table_name, 'chk_payment_matched_charge' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`payment_transactions`) AS total_rows
FROM `energy_dss`.`payment_transactions` WHERE NOT (match_status NOT IN ('matched','manual_matched','amount_mismatch','not_payable','already_paid') OR apartment_charge_id IS NOT NULL)
UNION ALL
SELECT 'P03' AS step, 'payment_transactions' AS table_name, 'chk_payment_review' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`payment_transactions`) AS total_rows
FROM `energy_dss`.`payment_transactions` WHERE NOT (match_status NOT IN ('manual_matched','ignored') OR (reviewed_at IS NOT NULL AND review_note IS NOT NULL))
UNION ALL
SELECT 'P03' AS step, 'billing_adjustment_requests' AS table_name, 'chk_bar_amount' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`billing_adjustment_requests`) AS total_rows
FROM `energy_dss`.`billing_adjustment_requests` WHERE NOT (amount >= 0)
UNION ALL
SELECT 'P03' AS step, 'billing_adjustment_requests' AS table_name, 'chk_bar_separation' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`billing_adjustment_requests`) AS total_rows
FROM `energy_dss`.`billing_adjustment_requests` WHERE NOT (status <> 'approved' OR (decided_by IS NOT NULL AND decided_by <> initiated_by))
UNION ALL
SELECT 'P03' AS step, 'supplementary_debits' AS table_name, 'chk_sd_amount' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`supplementary_debits`) AS total_rows
FROM `energy_dss`.`supplementary_debits` WHERE NOT (amount > 0)
UNION ALL
SELECT 'P03' AS step, 'recommendation_decisions' AS table_name, 'chk_recdecision_target' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`recommendation_decisions`) AS total_rows
FROM `energy_dss`.`recommendation_decisions` WHERE NOT ((recommendation_id IS NOT NULL AND recommendation_revision_id IS NULL) OR (recommendation_id IS NULL AND recommendation_revision_id IS NOT NULL))
UNION ALL
SELECT 'P03' AS step, 'recommendation_decisions' AS table_name, 'chk_recdecision_reason' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`recommendation_decisions`) AS total_rows
FROM `energy_dss`.`recommendation_decisions` WHERE NOT (decision_type='chap_nhan' OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason))>0))
UNION ALL
SELECT 'P03' AS step, 'recommendation_decisions' AS table_name, 'chk_recdecision_inspection' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`recommendation_decisions`) AS total_rows
FROM `energy_dss`.`recommendation_decisions` WHERE NOT ((decision_type='yeu_cau_kiem_tra' AND inspection_case_id IS NOT NULL) OR (decision_type IN('chap_nhan','tu_choi') AND inspection_case_id IS NULL))
UNION ALL
SELECT 'P03' AS step, 'recommendation_actions' AS table_name, 'chk_recaction_origin' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`recommendation_actions`) AS total_rows
FROM `energy_dss`.`recommendation_actions` WHERE NOT (origin_decision_type='chap_nhan')
UNION ALL
SELECT 'P03' AS step, 'recommendation_actions' AS table_name, 'chk_recaction_content' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`recommendation_actions`) AS total_rows
FROM `energy_dss`.`recommendation_actions` WHERE NOT (CHAR_LENGTH(TRIM(content))>0)
UNION ALL
SELECT 'P03' AS step, 'recommendation_actions' AS table_name, 'chk_recaction_completion' AS rule_name, 'them_bang_script_02' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`recommendation_actions`) AS total_rows
FROM `energy_dss`.`recommendation_actions` WHERE NOT ((status='hoan_thanh' AND completed_at IS NOT NULL AND cancelled_at IS NULL) OR (status='da_huy' AND cancelled_at IS NOT NULL AND completed_at IS NULL) OR (status IN('cho_thuc_hien','dang_thuc_hien') AND completed_at IS NULL AND cancelled_at IS NULL))
UNION ALL
SELECT 'P03' AS step, 'pricing_plans' AS table_name, 'chk_pricing_origin' AS rule_name, 'giu_o_tang_service' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`pricing_plans`) AS total_rows
FROM `energy_dss`.`pricing_plans` WHERE NOT ((origin = 'direct' AND approval_status = 'da_duyet' AND base_plan_id IS NULL AND proposal_reason IS NULL AND rejection_reason IS NULL) OR (origin = 'proposal'))
UNION ALL
SELECT 'P03' AS step, 'alerts' AS table_name, 'chk_alert_scope_target' AS rule_name, 'giu_o_tang_service' AS plan, COUNT(*) AS violating_rows, (SELECT COUNT(*) FROM `energy_dss`.`alerts`) AS total_rows
FROM `energy_dss`.`alerts` WHERE NOT ((building_id IS NULL AND apartment_id IS NOT NULL) OR (building_id IS NOT NULL AND apartment_id IS NULL AND meter_id IS NULL AND alert_rule_id IS NOT NULL AND alert_type = 'threshold' AND source = 'rule'));

SELECT 'P04' AS step, k.TABLE_NAME, k.COLUMN_NAME, k.CONSTRAINT_NAME, k.REFERENCED_TABLE_NAME, r.DELETE_RULE, r.UPDATE_RULE
FROM information_schema.KEY_COLUMN_USAGE k
JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
WHERE k.TABLE_SCHEMA = 'energy_dss' AND k.TABLE_NAME IN ('alert_events', 'alerts', 'billing_adjustment_requests', 'payment_transactions', 'pricing_plans', 'pricing_tiers', 'recommendation_actions', 'recommendation_decisions', 'recommendation_rules', 'supplementary_debits') AND k.REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY k.TABLE_NAME, k.COLUMN_NAME;

SELECT 'P05' AS step,
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'user_notifications') AS user_notifications_exists,
  (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'users' AND COLUMN_NAME = 'id') AS users_id_type_need_int_unsigned,
  (SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'users') AS users_engine_need_innodb,
  (SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'energy_dss' AND TABLE_NAME = 'users') AS users_collation,
  (SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'energy_dss') AS database_collation,
  (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'energy_dss' AND CONSTRAINT_NAME = 'fk_user_notifications_user') AS fk_name_in_use;
