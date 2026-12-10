-- Guest likes, archived materials, and the committee's semester review.
-- Run once on the live database (after account_status.sql):
--   mysql -u root nexus < app/Database/guest_likes_archive_semester.sql

-- Likes from visitors who are not signed in. guest_key is a random id kept in a cookie
-- (one like per browser per material). Signing in moves these into material_likes.
CREATE TABLE IF NOT EXISTS `material_guest_likes` (
  `guest_key` char(32) NOT NULL,
  `material_id` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`guest_key`,`material_id`),
  KEY `idx_material_guest_likes_material` (`material_id`),
  CONSTRAINT `fk_material_guest_likes_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`material_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Old materials removed during the semester review are archived, not deleted:
-- students no longer see them, but their submission / approval history is kept.
ALTER TABLE `materials`
  ADD COLUMN IF NOT EXISTS `archived_at` timestamp NULL DEFAULT NULL AFTER `file_size`;

-- Semester review tasks the committee finished (fixed a missing file, removed an old material).
-- term = e.g. '2026-2027-1' (see SemesterReview::term()).
CREATE TABLE IF NOT EXISTS `semester_tasks` (
  `task_id` int(11) NOT NULL AUTO_INCREMENT,
  `term` varchar(20) NOT NULL,
  `task` enum('link','old') NOT NULL,
  `material_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `done_by` int(11) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `done_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`task_id`),
  UNIQUE KEY `uq_semester_task` (`term`,`task`,`material_id`),
  KEY `idx_semester_tasks_category` (`category_id`),
  CONSTRAINT `fk_semester_tasks_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`material_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_semester_tasks_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_semester_tasks_user` FOREIGN KEY (`done_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Sections marked as reviewed, once per semester.
CREATE TABLE IF NOT EXISTS `semester_reviews` (
  `term` varchar(20) NOT NULL,
  `category_id` int(11) NOT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`term`,`category_id`),
  KEY `idx_semester_reviews_category` (`category_id`),
  CONSTRAINT `fk_semester_reviews_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_semester_reviews_user` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
