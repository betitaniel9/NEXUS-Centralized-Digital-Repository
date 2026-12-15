-- Reports: a signed-in student flags a library file (it won't open, wrong details, inappropriate, copyright, other).
-- Every Student Council role sees them on the "Reports" page and marks each one resolved or dismissed.
-- Run once in phpMyAdmin (local `nexus` and the live database).
CREATE TABLE IF NOT EXISTS `material_reports` (
  `report_id` int(11) NOT NULL AUTO_INCREMENT,
  `material_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `reason` enum('broken','wrong_info','inappropriate','copyright','other') NOT NULL,
  `details` text DEFAULT NULL,
  `status` enum('open','resolved','dismissed') NOT NULL DEFAULT 'open',
  `handled_by` int(11) DEFAULT NULL,
  `handled_note` varchar(1000) DEFAULT NULL,
  `handled_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`report_id`),
  KEY `idx_material_reports_material` (`material_id`),
  KEY `idx_material_reports_user` (`user_id`),
  KEY `idx_material_reports_status` (`status`),
  CONSTRAINT `fk_material_reports_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`material_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_material_reports_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_material_reports_handler` FOREIGN KEY (`handled_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
