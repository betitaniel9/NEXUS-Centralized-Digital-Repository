-- Block / deactivate accounts (User Management, Advisor only).
--   active      = normal
--   blocked     = misuse; cannot sign in, sees the reason
--   deactivated = account no longer used (graduated, left the council); cannot sign in
-- Either one can be undone with "Reactivate". Existing accounts all start as active.
--
-- Run once on the `nexus` database (phpMyAdmin → nexus → SQL). Safe to run again.

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS account_status ENUM('active','blocked','deactivated') NOT NULL DEFAULT 'active' AFTER password,
  ADD COLUMN IF NOT EXISTS status_reason VARCHAR(500) NULL AFTER account_status,
  ADD COLUMN IF NOT EXISTS status_changed_at TIMESTAMP NULL DEFAULT NULL AFTER status_reason,
  ADD COLUMN IF NOT EXISTS status_changed_by INT(11) NULL AFTER status_changed_at;

-- Check: every account should be listed as active
SELECT account_status, COUNT(*) AS accounts FROM users GROUP BY account_status;
