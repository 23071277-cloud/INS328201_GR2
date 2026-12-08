-- Dữ liệu mô phỏng cho CSDL demo riêng, bổ sung sáu kỳ 01-06/2026.
-- Chỉ chạy trên energy_dss_demo; không chạy trên CSDL đang sử dụng.
-- Dựa trên số cuối kỳ 07/2024 của bộ seed để tạo chuỗi chỉ số liên tục qua sáu kỳ.
-- Không tạo kỳ 07/2026 hoặc bản tính phí/hóa đơn. Có thể chạy lại để đồng bộ dữ liệu mô phỏng.

START TRANSACTION;

INSERT IGNORE INTO billing_periods (period_code, start_date, end_date, reading_due_date, status, created_by)
VALUES
 ('01/2026', '2026-01-01', '2026-01-31', '2026-02-05', 'da_khoa', 1),
 ('02/2026', '2026-02-01', '2026-02-28', '2026-03-05', 'da_khoa', 1),
 ('03/2026', '2026-03-01', '2026-03-31', '2026-04-05', 'da_khoa', 1),
 ('04/2026', '2026-04-01', '2026-04-30', '2026-05-05', 'da_khoa', 1),
 ('05/2026', '2026-05-01', '2026-05-31', '2026-06-05', 'da_khoa', 1),
 ('06/2026', '2026-06-01', '2026-06-30', '2026-07-05', 'da_khoa', 1);

DROP TEMPORARY TABLE IF EXISTS tmp_demo_backfill;
CREATE TEMPORARY TABLE tmp_demo_backfill AS
SELECT r.meter_id, r.current_reading AS base_reading, r.entered_by, r.confirmed_by,
       CASE r.meter_id
         WHEN 1 THEN 300 WHEN 2 THEN 15 WHEN 3 THEN 150 WHEN 4 THEN 21
         WHEN 5 THEN 140 WHEN 6 THEN 11 WHEN 7 THEN 5 WHEN 8 THEN 3 ELSE 0
       END AS c1,
       CASE r.meter_id
         WHEN 1 THEN 320 WHEN 2 THEN 16 WHEN 3 THEN 160 WHEN 4 THEN 22
         WHEN 5 THEN 145 WHEN 6 THEN 12 WHEN 7 THEN 6 WHEN 8 THEN 3 ELSE 0
       END AS c2,
       CASE r.meter_id
         WHEN 1 THEN 340 WHEN 2 THEN 17 WHEN 3 THEN 170 WHEN 4 THEN 23
         WHEN 5 THEN 150 WHEN 6 THEN 12 WHEN 7 THEN 5 WHEN 8 THEN 4 ELSE 0
       END AS c3,
       CASE r.meter_id
         WHEN 1 THEN 360 WHEN 2 THEN 18 WHEN 3 THEN 180 WHEN 4 THEN 25
         WHEN 5 THEN 160 WHEN 6 THEN 13 WHEN 7 THEN 6 WHEN 8 THEN 4 ELSE 0
       END AS c4,
       CASE r.meter_id
         WHEN 1 THEN 380 WHEN 2 THEN 19 WHEN 3 THEN 190 WHEN 4 THEN 24
         WHEN 5 THEN 165 WHEN 6 THEN 14 WHEN 7 THEN 7 WHEN 8 THEN 3 ELSE 0
       END AS c5,
       CASE r.meter_id
         WHEN 1 THEN 370 WHEN 2 THEN 18 WHEN 3 THEN 200 WHEN 4 THEN 26
         WHEN 5 THEN 175 WHEN 6 THEN 15 WHEN 7 THEN 5 WHEN 8 THEN 4 ELSE 0
       END AS c6
FROM meter_readings r
JOIN billing_periods p ON p.id = r.billing_period_id AND p.period_code = '07/2024'
WHERE r.status = 'da_xac_nhan';

INSERT INTO meter_readings
    (meter_id, billing_period_id, previous_reading, current_reading, consumption, status, source, note, entered_by, confirmed_by, confirmed_at)
SELECT t.meter_id, p.id, t.base_reading, t.base_reading + t.c1, t.c1, 'da_xac_nhan', 'thu_cong',
       'Số liệu mô phỏng cho bản demo', t.entered_by, t.confirmed_by, '2026-01-31 10:00:00'
FROM tmp_demo_backfill t
JOIN billing_periods p ON p.period_code = '01/2026'
WHERE t.c1 > 0
ON DUPLICATE KEY UPDATE previous_reading = VALUES(previous_reading), current_reading = VALUES(current_reading),
    consumption = VALUES(consumption), status = VALUES(status), source = VALUES(source), note = VALUES(note),
    entered_by = VALUES(entered_by), confirmed_by = VALUES(confirmed_by), confirmed_at = VALUES(confirmed_at);

INSERT INTO meter_readings
    (meter_id, billing_period_id, previous_reading, current_reading, consumption, status, source, note, entered_by, confirmed_by, confirmed_at)
SELECT t.meter_id, p.id, t.base_reading + t.c1, t.base_reading + t.c1 + t.c2, t.c2, 'da_xac_nhan', 'thu_cong',
       'Số liệu mô phỏng cho bản demo', t.entered_by, t.confirmed_by, '2026-02-28 10:00:00'
FROM tmp_demo_backfill t
JOIN billing_periods p ON p.period_code = '02/2026'
WHERE t.c2 > 0
ON DUPLICATE KEY UPDATE previous_reading = VALUES(previous_reading), current_reading = VALUES(current_reading),
    consumption = VALUES(consumption), status = VALUES(status), source = VALUES(source), note = VALUES(note),
    entered_by = VALUES(entered_by), confirmed_by = VALUES(confirmed_by), confirmed_at = VALUES(confirmed_at);

INSERT INTO meter_readings
    (meter_id, billing_period_id, previous_reading, current_reading, consumption, status, source, note, entered_by, confirmed_by, confirmed_at)
SELECT t.meter_id, p.id, t.base_reading + t.c1 + t.c2, t.base_reading + t.c1 + t.c2 + t.c3, t.c3, 'da_xac_nhan', 'thu_cong',
       'Số liệu mô phỏng cho bản demo', t.entered_by, t.confirmed_by, '2026-03-31 10:00:00'
FROM tmp_demo_backfill t
JOIN billing_periods p ON p.period_code = '03/2026'
WHERE t.c3 > 0
ON DUPLICATE KEY UPDATE previous_reading = VALUES(previous_reading), current_reading = VALUES(current_reading),
    consumption = VALUES(consumption), status = VALUES(status), source = VALUES(source), note = VALUES(note),
    entered_by = VALUES(entered_by), confirmed_by = VALUES(confirmed_by), confirmed_at = VALUES(confirmed_at);

INSERT INTO meter_readings
    (meter_id, billing_period_id, previous_reading, current_reading, consumption, status, source, note, entered_by, confirmed_by, confirmed_at)
SELECT t.meter_id, p.id, t.base_reading + t.c1 + t.c2 + t.c3,
       t.base_reading + t.c1 + t.c2 + t.c3 + t.c4, t.c4, 'da_xac_nhan', 'thu_cong',
       'Số liệu mô phỏng cho bản demo', t.entered_by, t.confirmed_by, '2026-04-30 10:00:00'
FROM tmp_demo_backfill t
JOIN billing_periods p ON p.period_code = '04/2026'
WHERE t.c4 > 0
ON DUPLICATE KEY UPDATE previous_reading = VALUES(previous_reading), current_reading = VALUES(current_reading),
    consumption = VALUES(consumption), status = VALUES(status), source = VALUES(source), note = VALUES(note),
    entered_by = VALUES(entered_by), confirmed_by = VALUES(confirmed_by), confirmed_at = VALUES(confirmed_at);

INSERT INTO meter_readings
    (meter_id, billing_period_id, previous_reading, current_reading, consumption, status, source, note, entered_by, confirmed_by, confirmed_at)
SELECT t.meter_id, p.id, t.base_reading + t.c1 + t.c2 + t.c3 + t.c4,
       t.base_reading + t.c1 + t.c2 + t.c3 + t.c4 + t.c5, t.c5, 'da_xac_nhan', 'thu_cong',
       'Số liệu mô phỏng cho bản demo', t.entered_by, t.confirmed_by, '2026-05-31 10:00:00'
FROM tmp_demo_backfill t
JOIN billing_periods p ON p.period_code = '05/2026'
WHERE t.c5 > 0
ON DUPLICATE KEY UPDATE previous_reading = VALUES(previous_reading), current_reading = VALUES(current_reading),
    consumption = VALUES(consumption), status = VALUES(status), source = VALUES(source), note = VALUES(note),
    entered_by = VALUES(entered_by), confirmed_by = VALUES(confirmed_by), confirmed_at = VALUES(confirmed_at);

INSERT INTO meter_readings
    (meter_id, billing_period_id, previous_reading, current_reading, consumption, status, source, note, entered_by, confirmed_by, confirmed_at)
SELECT t.meter_id, p.id, t.base_reading + t.c1 + t.c2 + t.c3 + t.c4 + t.c5,
       t.base_reading + t.c1 + t.c2 + t.c3 + t.c4 + t.c5 + t.c6, t.c6, 'da_xac_nhan', 'thu_cong',
       'Số liệu mô phỏng cho bản demo', t.entered_by, t.confirmed_by, '2026-06-30 10:00:00'
FROM tmp_demo_backfill t
JOIN billing_periods p ON p.period_code = '06/2026'
WHERE t.c6 > 0
ON DUPLICATE KEY UPDATE previous_reading = VALUES(previous_reading), current_reading = VALUES(current_reading),
    consumption = VALUES(consumption), status = VALUES(status), source = VALUES(source), note = VALUES(note),
    entered_by = VALUES(entered_by), confirmed_by = VALUES(confirmed_by), confirmed_at = VALUES(confirmed_at);

DROP TEMPORARY TABLE IF EXISTS tmp_demo_backfill;
COMMIT;
