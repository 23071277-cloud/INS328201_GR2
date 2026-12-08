-- NOT AUTHORIZED FOR EXECUTION. No DELETE statements are enabled in this file.
-- Period 10/2026 is locked and has charges/tier details.
-- Period 11/2026 has charges, an email, immutable adjustment/reconciliation/debit history.
-- Period 12/2026 has an alert, events, inspection case, recommendation and immutable revision.
-- audit_logs are intentionally not deleted and must never be rewritten.
--
-- Supported current action: retain all three periods. Run period_demo_preview.sql to
-- re-evaluate blockers. A destructive script must not be prepared/enabled unless a
-- separately reviewed retention policy explains how immutable history is preserved.
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Blocked: protected dependencies exist; no deletion authorized';
