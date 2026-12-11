-- Spelling fix: the "Advisor" role is renamed "Adviser" (roles.role_name and approvals.approval_stage).
-- Run once on the `nexus` database (phpMyAdmin → nexus → SQL). Safe to run again.
-- Run it together with the code update: the app now looks for 'Adviser' only.
-- Anyone signed in as the Adviser should log out and back in afterwards.

-- 1. Allow both spellings for a moment, so the rows can be renamed
ALTER TABLE roles
  MODIFY role_name ENUM('Admin','President','Vice-President','Secretary','Technical Committee','Student','Advisor','Contributor','Adviser')
  NOT NULL DEFAULT 'Student';

ALTER TABLE approvals
  MODIFY approval_stage ENUM('Technical Committee','Secretary','Vice President','President','Advisor','Adviser') NOT NULL;

START TRANSACTION;

-- 2. Rename the role (user_roles points at role_id, so every Adviser keeps the role)
UPDATE roles
SET role_name = 'Adviser',
    description = 'Student Council adviser: final approval and publishing, together with the President'
WHERE role_name = 'Advisor';

-- 3. Past approvals recorded at the Adviser's stage
UPDATE approvals
SET approval_stage = 'Adviser'
WHERE approval_stage = 'Advisor';

COMMIT;

-- 4. Remove the old spelling from the allowed values, so it can't come back
ALTER TABLE roles
  MODIFY role_name ENUM('Admin','President','Vice-President','Secretary','Technical Committee','Student','Adviser','Contributor')
  NOT NULL DEFAULT 'Student';

ALTER TABLE approvals
  MODIFY approval_stage ENUM('Technical Committee','Secretary','Vice President','President','Adviser') NOT NULL;

-- Check: 'Adviser' is listed, and nothing still says 'Advisor'
SELECT role_id, role_name FROM roles ORDER BY role_id;
SELECT COUNT(*) AS old_spelling_left FROM approvals WHERE approval_stage = 'Advisor';
