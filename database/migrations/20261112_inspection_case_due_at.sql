-- Inspection task due date. Existing rows remain NULL and stay in the unscheduled group.
ALTER TABLE inspection_cases
  ADD COLUMN due_at DATETIME NULL AFTER assigned_to,
  ADD INDEX idx_case_due_status (due_at, status, assigned_to);