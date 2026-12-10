-- One committee role: removes "Repository Manager" and keeps only "Technical Committee".
-- Run once on the `nexus` database (phpMyAdmin → nexus → SQL). Safe to run again.

START TRANSACTION;

-- 1. Anyone who was a Repository Manager becomes Technical Committee (skips people who already are)
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT ur.user_id, tc.role_id
FROM user_roles ur
JOIN roles rm ON rm.role_id = ur.role_id AND rm.role_name = 'Repository Manager'
JOIN roles tc ON tc.role_name = 'Technical Committee';

-- 2. Delete the old role (its user_roles rows go with it: ON DELETE CASCADE)
DELETE FROM roles WHERE role_name = 'Repository Manager';

COMMIT;

-- 3. Remove the name from the allowed values, so it can't come back
ALTER TABLE roles
  MODIFY role_name ENUM('Admin','President','Vice-President','Secretary','Technical Committee','Student')
  NOT NULL DEFAULT 'Student';

-- Check: should list Admin, President, Vice-President, Secretary, Technical Committee, Student
SELECT role_id, role_name FROM roles ORDER BY role_id;
