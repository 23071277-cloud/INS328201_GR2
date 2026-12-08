-- Dữ liệu mô phỏng cho CSDL demo riêng, bổ sung kỳ 07, 08, 09/2026.
-- Chỉ chạy trên energy_dss_demo; không chạy trên CSDL đang sử dụng.
-- Nối tiếp số đọc của 06/2026; không tạo kỳ 10/2026 hoặc kỳ tương lai.

START TRANSACTION;

INSERT INTO billing_periods (period_code, start_date, end_date, reading_due_date, status, created_by)
VALUES
 ('07/2026', '2026-07-01', '2026-07-31', '2026-08-05', 'da_khoa', 1),
 ('08/2026', '2026-08-01', '2026-08-31', '2026-09-05', 'da_khoa', 1),
 ('09/2026', '2026-09-01', '2026-09-30', '2026-10-05', 'da_khoa', 1)
ON DUPLICATE KEY UPDATE
    start_date = VALUES(start_date), end_date = VALUES(end_date),
    reading_due_date = VALUES(reading_due_date), status = VALUES(status), created_by = VALUES(created_by);

DROP TEMPORARY TABLE IF EXISTS tmp_demo_backfill_07_09;
CREATE TEMPORARY TABLE tmp_demo_backfill_07_09 AS
SELECT r.meter_id, r.current_reading AS base_reading, r.entered_by, r.confirmed_by,
       CASE r.meter_id
         WHEN 1 THEN 390 WHEN 2 THEN 20 WHEN 3 THEN 195 WHEN 4 THEN 25
         WHEN 5 THEN 180 WHEN 6 THEN 15 WHEN 7 THEN 6 WHEN 8 THEN 4 ELSE 0
       END AS c7,
       CASE r.meter_id
         WHEN 1 THEN 400 WHEN 2 THEN 20 WHEN 3 THEN 200 WHEN 4 THEN 26
         WHEN 5 THEN 185 WHEN 6 THEN 16 WHEN 7 THEN 6 WHEN 8 THEN 4 ELSE 0
       END AS c8,
       CASE r.meter_id
         WHEN 1 THEN 410 WHEN 2 THEN 21 WHEN 3 THEN 205 WHEN 4 THEN 27
         WHEN 5 THEN 190 WHEN 6 THEN 16 WHEN 7 THEN 7 WHEN 8 THEN 5 ELSE 0
       END AS c9
FROM meter_readings r
JOIN billing_periods p ON p.id = r.billing_period_id AND p.period_code = '06/2026'
WHERE r.status = 'da_xac_nhan';

INSERT INTO meter_readings
    (meter_id, billing_period_id, previous_reading, current_reading, consumption, status, source, note, entered_by, confirmed_by, confirmed_at)
SELECT t.meter_id, p.id, t.base_reading, t.base_reading + t.c7, t.c7, 'da_xac_nhan', 'thu_cong',
       'Số liệu mô phỏng cho bản demo', t.entered_by, t.confirmed_by, '2026-07-31 10:00:00'
FROM tmp_demo_backfill_07_09 t
JOIN billing_periods p ON p.period_code = '07/2026'
WHERE t.c7 > 0
ON DUPLICATE KEY UPDATE previous_reading = VALUES(previous_reading), current_reading = VALUES(current_reading),
    consumption = VALUES(consumption), status = VALUES(status), source = VALUES(source), note = VALUES(note),
    entered_by = VALUES(entered_by), confirmed_by = VALUES(confirmed_by), confirmed_at = VALUES(confirmed_at);

INSERT INTO meter_readings
    (meter_id, billing_period_id, previous_reading, current_reading, consumption, status, source, note, entered_by, confirmed_by, confirmed_at)
SELECT t.meter_id, p.id, t.base_reading + t.c7, t.base_reading + t.c7 + t.c8, t.c8, 'da_xac_nhan', 'thu_cong',
       'Số liệu mô phỏng cho bản demo', t.entered_by, t.confirmed_by, '2026-08-31 10:00:00'
FROM tmp_demo_backfill_07_09 t
JOIN billing_periods p ON p.period_code = '08/2026'
WHERE t.c8 > 0
ON DUPLICATE KEY UPDATE previous_reading = VALUES(previous_reading), current_reading = VALUES(current_reading),
    consumption = VALUES(consumption), status = VALUES(status), source = VALUES(source), note = VALUES(note),
    entered_by = VALUES(entered_by), confirmed_by = VALUES(confirmed_by), confirmed_at = VALUES(confirmed_at);

INSERT INTO meter_readings
    (meter_id, billing_period_id, previous_reading, current_reading, consumption, status, source, note, entered_by, confirmed_by, confirmed_at)
SELECT t.meter_id, p.id, t.base_reading + t.c7 + t.c8, t.base_reading + t.c7 + t.c8 + t.c9,
       t.c9, 'da_xac_nhan', 'thu_cong', 'Số liệu mô phỏng cho bản demo',
       t.entered_by, t.confirmed_by, '2026-09-30 10:00:00'
FROM tmp_demo_backfill_07_09 t
JOIN billing_periods p ON p.period_code = '09/2026'
WHERE t.c9 > 0
ON DUPLICATE KEY UPDATE previous_reading = VALUES(previous_reading), current_reading = VALUES(current_reading),
    consumption = VALUES(consumption), status = VALUES(status), source = VALUES(source), note = VALUES(note),
    entered_by = VALUES(entered_by), confirmed_by = VALUES(confirmed_by), confirmed_at = VALUES(confirmed_at);

DROP TEMPORARY TABLE IF EXISTS tmp_demo_backfill_07_09;
COMMIT;
