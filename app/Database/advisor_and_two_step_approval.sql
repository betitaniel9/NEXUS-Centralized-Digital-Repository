-- New approval flow + Advisor role.
--   Before: Committee → Secretary → Vice President → President → Published
--   After:  Committee → Secretary OR Vice President → President OR Advisor → Published
--
-- submissions.submission_status keeps its old values:
--   'Pending Secretary' = waiting for the Secretary or the Vice President
--   'Pending President' = waiting for the President or the Advisor
--   'Pending Vice President' is no longer used.
--
-- Run once on the `nexus` database (phpMyAdmin → nexus → SQL). Safe to run again.

-- 1. Allow the new role name and the new approval stage (new values go at the end, existing data is untouched)
ALTER TABLE roles
  MODIFY role_name ENUM('Admin','President','Vice-President','Secretary','Technical Committee','Student','Advisor')
  NOT NULL DEFAULT 'Student';

ALTER TABLE approvals
  MODIFY approval_stage ENUM('Technical Committee','Secretary','Vice President','President','Advisor') NOT NULL;

START TRANSACTION;

-- 2. Add the Advisor role (skipped if it already exists)
INSERT IGNORE INTO roles (role_name, description)
VALUES ('Advisor', 'Student Council adviser: final approval and publishing, together with the President');

-- 3. Files the Secretary already approved under the old flow were waiting for the VP.
--    Under the new flow the Secretary's approval completes step 2, so they move on to the President / Advisor.
UPDATE submissions
SET submission_status = 'Pending President'
WHERE submission_status = 'Pending Vice President';

COMMIT;

-- Check: Advisor should be listed, and no submission should still be 'Pending Vice President'
SELECT role_id, role_name FROM roles ORDER BY role_id;
SELECT COUNT(*) AS still_pending_vp FROM submissions WHERE submission_status = 'Pending Vice President';
