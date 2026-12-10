-- Contributors + likes + bookmarks.
--   * Students must have an account to share notes. Their first shared file turns their
--     'Student' role into 'Contributor' (same library access, plus "My submissions").
--   * Signed-in students can like and bookmark (save) published materials.
--
-- Run once on the `nexus` database (phpMyAdmin → nexus → SQL), AFTER advisor_and_two_step_approval.sql.
-- Safe to run again.

-- 1. Allow the new role name (added at the end, existing data is untouched)
ALTER TABLE roles
  MODIFY role_name ENUM('Admin','President','Vice-President','Secretary','Technical Committee','Student','Advisor','Contributor')
  NOT NULL DEFAULT 'Student';

INSERT IGNORE INTO roles (role_name, description)
VALUES ('Contributor', 'Student who has shared notes: library access plus tracking of their own submissions');

-- 2. Likes: one per student per material
CREATE TABLE IF NOT EXISTS material_likes (
  user_id     INT(11)   NOT NULL,
  material_id INT(11)   NOT NULL,
  created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, material_id),
  KEY idx_material_likes_material (material_id),
  CONSTRAINT fk_material_likes_user     FOREIGN KEY (user_id)     REFERENCES users (user_id)         ON DELETE CASCADE,
  CONSTRAINT fk_material_likes_material FOREIGN KEY (material_id) REFERENCES materials (material_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Bookmarks ("Saved"): one per student per material
CREATE TABLE IF NOT EXISTS material_bookmarks (
  user_id     INT(11)   NOT NULL,
  material_id INT(11)   NOT NULL,
  created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, material_id),
  KEY idx_material_bookmarks_material (material_id),
  CONSTRAINT fk_material_bookmarks_user     FOREIGN KEY (user_id)     REFERENCES users (user_id)         ON DELETE CASCADE,
  CONSTRAINT fk_material_bookmarks_material FOREIGN KEY (material_id) REFERENCES materials (material_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Check: Contributor should be listed, and both tables should exist
SELECT role_id, role_name FROM roles ORDER BY role_id;
SHOW TABLES LIKE 'material_%';
