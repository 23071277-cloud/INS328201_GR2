-- READ ONLY. Run with: mysql -u root energy_dss < tools/demo/period_demo_preview.sql
-- Exact preview for the requested 04-12/2026 demo-period work.

SELECT id, period_code, start_date, end_date, status, locked_at, reopened_at
FROM billing_periods
WHERE period_code IN ('04/2026','05/2026','06/2026','07/2026','08/2026','09/2026','10/2026','11/2026','12/2026')
ORDER BY start_date;

SELECT p.period_code, 'meter_readings' table_name, COUNT(r.id) row_count
FROM billing_periods p LEFT JOIN meter_readings r ON r.billing_period_id=p.id
WHERE p.period_code IN ('10/2026','11/2026','12/2026') GROUP BY p.id
UNION ALL SELECT p.period_code,'apartment_charges',COUNT(x.id) FROM billing_periods p LEFT JOIN apartment_charges x ON x.billing_period_id=p.id WHERE p.period_code IN ('10/2026','11/2026','12/2026') GROUP BY p.id
UNION ALL SELECT p.period_code,'alerts',COUNT(x.id) FROM billing_periods p LEFT JOIN alerts x ON x.billing_period_id=p.id WHERE p.period_code IN ('10/2026','11/2026','12/2026') GROUP BY p.id
UNION ALL SELECT p.period_code,'consumption_targets',COUNT(x.id) FROM billing_periods p LEFT JOIN consumption_targets x ON x.billing_period_id=p.id WHERE p.period_code IN ('10/2026','11/2026','12/2026') GROUP BY p.id
UNION ALL SELECT p.period_code,'email_notifications',COUNT(x.id) FROM billing_periods p LEFT JOIN email_notifications x ON x.billing_period_id=p.id WHERE p.period_code IN ('10/2026','11/2026','12/2026') GROUP BY p.id
UNION ALL SELECT p.period_code,'zalo_notifications',COUNT(x.id) FROM billing_periods p LEFT JOIN zalo_notifications x ON x.billing_period_id=p.id WHERE p.period_code IN ('10/2026','11/2026','12/2026') GROUP BY p.id
ORDER BY period_code,table_name;

SELECT p.period_code,COUNT(DISTINCT pt.id) payments,COALESCE(SUM(pt.amount),0) payment_amount,
 COUNT(DISTINCT bar.id) adjustments,COUNT(DISTINCT br.id) reconciliations,
 COUNT(DISTINCT sd.id) supplementary_debits,COUNT(DISTINCT td.id) charge_tiers
FROM billing_periods p
LEFT JOIN apartment_charges c ON c.billing_period_id=p.id
LEFT JOIN payment_transactions pt ON pt.apartment_charge_id=c.id
LEFT JOIN billing_adjustment_requests bar ON bar.charge_id=c.id
LEFT JOIN billing_reconciliations br ON br.charge_id=c.id
LEFT JOIN supplementary_debits sd ON sd.charge_id=c.id
LEFT JOIN charge_tier_details td ON td.apartment_charge_id=c.id
WHERE p.period_code IN ('10/2026','11/2026','12/2026') GROUP BY p.id ORDER BY p.start_date;

SELECT p.period_code,COUNT(DISTINCT ae.id) alert_events,COUNT(DISTINCT ic.id) inspection_cases,
 COUNT(DISTINCT rec.id) recommendations,COUNT(DISTINCT rr.id) revisions,
 COUNT(DISTINCT rd.id) decisions,COUNT(DISTINCT ra.id) actions
FROM billing_periods p
LEFT JOIN alerts a ON a.billing_period_id=p.id
LEFT JOIN alert_events ae ON ae.alert_id=a.id
LEFT JOIN inspection_cases ic ON ic.alert_id=a.id
LEFT JOIN recommendations rec ON rec.alert_id=a.id
LEFT JOIN recommendation_revisions rr ON rr.alert_id=a.id
LEFT JOIN recommendation_decisions rd ON rd.inspection_case_id=ic.id OR rd.recommendation_id=rec.id OR rd.recommendation_revision_id=rr.id
LEFT JOIN recommendation_actions ra ON ra.recommendation_decision_id=rd.id
WHERE p.period_code IN ('10/2026','11/2026','12/2026') GROUP BY p.id ORDER BY p.start_date;

SELECT p.period_code,m.utility_type,COUNT(*) readings,
 SUM(ABS(r.consumption-(r.current_reading-r.previous_reading))>0.005) inconsistent_consumption,
 SUM(r.consumption) stored_total,SUM(r.current_reading-r.previous_reading) index_delta_total
FROM meter_readings r JOIN billing_periods p ON p.id=r.billing_period_id
JOIN meters m ON m.id=r.meter_id JOIN apartments a ON a.id=m.apartment_id
WHERE a.building_id=(SELECT id FROM buildings WHERE code='TEST-DSS')
 AND a.zone_id=(SELECT id FROM zones WHERE code='ZONE-TEST' AND building_id=a.building_id)
 AND p.period_code IN ('07/2026','08/2026','09/2026')
GROUP BY p.id,m.utility_type ORDER BY p.start_date,m.utility_type;

SELECT MAX(end_date) AS latest_locked_end_date FROM billing_periods WHERE status='da_khoa';
