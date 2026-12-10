/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.11.16-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: nexus
-- ------------------------------------------------------
-- Server version	10.11.16-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `activity_logs`
--

DROP TABLE IF EXISTS `activity_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `activity_logs` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `entity_type` varchar(100) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `idx_activity_user` (`user_id`),
  KEY `idx_activity_action` (`action`),
  KEY `idx_activity_date` (`created_at`),
  CONSTRAINT `fk_activity_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `activity_logs`
--

LOCK TABLES `activity_logs` WRITE;
/*!40000 ALTER TABLE `activity_logs` DISABLE KEYS */;
INSERT INTO `activity_logs` VALUES
(1,5,'folder_added','Section \"Programming Cheat Sheets\" added.','categories',1,'::1','2026-11-14 04:36:05'),
(2,5,'folder_added','Year level \"1st Year\" added.','year_levels',1,'::1','2026-11-14 04:36:17'),
(3,5,'folder_added','Subject \"Intro to Computing\" added.','subjects',1,'::1','2026-11-14 04:45:11'),
(4,5,'material_uploaded','Uploaded \"SET for e-commerce transactions\" for review.','submission',1,'::1','2026-11-14 04:45:26'),
(5,2,'submission_approved','Secretary approved \"SET for e-commerce transactions\": Ang Galing','submission',1,'::1','2026-11-14 04:51:53'),
(6,2,'submission_approved','Vice President approved \"SET for e-commerce transactions\": HEllo','submission',1,'::1','2026-11-14 04:52:47'),
(7,2,'submission_approved','President approved \"SET for e-commerce transactions\": Hello donut','submission',1,'::1','2026-11-14 04:53:46'),
(8,2,'user_created','Valentina Aquino was added as Secretary.','users',6,'::1','2026-12-02 06:31:01'),
(9,2,'user_created','Airho Calingasan was added as Vice-President.','users',7,'::1','2026-12-02 06:31:57'),
(10,2,'user_created','Pzyrell Shayne Pulido was added as President.','users',8,'::1','2026-12-05 10:02:02'),
(11,8,'roles_changed','Niel Francis Benedict Betita\'s roles: Repository Manager.','users',2,'::1','2026-12-05 10:15:38'),
(12,8,'roles_changed','Niel Francis Benedict Betita\'s roles: Technical Committee.','users',2,'::1','2026-12-05 10:17:16'),
(13,2,'material_file_replaced','\"SET for e-commerce transactions\" got a new file.','materials',1,'::1','2026-12-05 10:28:13'),
(14,2,'material_uploaded','Uploaded \"NG Logo@2x\" for review.','submission',2,'::1','2026-12-06 02:24:44'),
(15,6,'submission_approved','Secretary approved \"NG Logo@2x\"','submission',2,'::1','2026-12-06 02:26:02'),
(16,7,'submission_approved','Vice President approved \"NG Logo@2x\"','submission',2,'::1','2026-12-06 02:31:46'),
(17,8,'submission_approved','President approved \"NG Logo@2x\"','submission',2,'::1','2026-12-06 02:32:16'),
(18,8,'roles_changed','Niel Francis Benedict Betita\'s roles: Advisor.','users',2,'::1','2026-12-07 13:35:12'),
(19,8,'roles_changed','Niel Francis Benedict Betita\'s roles: Advisor.','users',2,'::1','2026-12-07 13:40:15'),
(20,2,'user_created','Althea Arinton was added as Contributor.','users',9,'::1','2026-12-07 14:16:11'),
(21,9,'material_submitted','Shared \"NEXUS-logo\" for review.','submission',3,'::1','2026-12-07 14:17:49'),
(22,2,'user_created','Alfred Corpuz was added as Technical Committee.','users',10,'::1','2026-12-07 14:21:56'),
(23,2,'user_deactivated','Ryan Palo kasi malupit ako is deactivated and can no longer sign in.','users',5,'::1','2026-12-07 14:22:06'),
(24,10,'submission_approved','Technical Committee approved \"NEXUS-logo\"','submission',3,'::1','2026-12-07 14:22:49'),
(25,6,'submission_approved','Secretary approved \"NEXUS-logo\": okay ayos','submission',3,'::1','2026-12-07 14:23:50'),
(26,2,'submission_approved','Advisor approved \"NEXUS-logo\"','submission',3,'::1','2026-12-07 14:24:37');
/*!40000 ALTER TABLE `activity_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `approvals`
--

DROP TABLE IF EXISTS `approvals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `approvals` (
  `approval_id` int(11) NOT NULL AUTO_INCREMENT,
  `submission_id` int(11) NOT NULL,
  `approver_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `approval_stage` enum('Technical Committee','Secretary','Vice President','President','Advisor') NOT NULL,
  `decision` enum('Pending','Approved','Rejected','Revision Required') NOT NULL DEFAULT 'Pending',
  `remarks` text DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`approval_id`),
  KEY `idx_approval_submission` (`submission_id`),
  KEY `idx_approval_approver` (`approver_id`),
  KEY `idx_approval_role` (`role_id`),
  KEY `idx_approval_stage` (`approval_stage`),
  CONSTRAINT `fk_approvals_approver` FOREIGN KEY (`approver_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_approvals_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`),
  CONSTRAINT `fk_approvals_submission` FOREIGN KEY (`submission_id`) REFERENCES `submissions` (`submission_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `approvals`
--

LOCK TABLES `approvals` WRITE;
/*!40000 ALTER TABLE `approvals` DISABLE KEYS */;
INSERT INTO `approvals` VALUES
(1,1,5,6,'Technical Committee','Approved','Uploaded and checked by the Technical Committee.','2026-11-14 04:45:26','2026-11-14 04:45:26'),
(2,1,2,5,'Secretary','Approved','Ang Galing','2026-11-14 04:51:53','2026-11-14 04:51:53'),
(3,1,2,4,'Vice President','Approved','HEllo','2026-11-14 04:52:47','2026-11-14 04:52:47'),
(4,1,2,3,'President','Approved','Hello donut','2026-11-14 04:53:46','2026-11-14 04:53:46'),
(5,2,2,6,'Technical Committee','Approved','Uploaded and checked by the Technical Committee.','2026-12-06 02:24:44','2026-12-06 02:24:44'),
(6,2,6,5,'Secretary','Approved',NULL,'2026-12-06 02:26:02','2026-12-06 02:26:02'),
(7,2,7,4,'Vice President','Approved',NULL,'2026-12-06 02:31:46','2026-12-06 02:31:46'),
(8,2,8,3,'President','Approved',NULL,'2026-12-06 02:32:16','2026-12-06 02:32:16'),
(9,3,10,6,'Technical Committee','Approved',NULL,'2026-12-07 14:22:49','2026-12-07 14:22:49'),
(10,3,6,5,'Secretary','Approved','okay ayos','2026-12-07 14:23:50','2026-12-07 14:23:50'),
(11,3,2,8,'Advisor','Approved',NULL,'2026-12-07 14:24:37','2026-12-07 14:24:37');
/*!40000 ALTER TABLE `approvals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `category_id` int(11) NOT NULL AUTO_INCREMENT,
  `category_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`category_id`),
  UNIQUE KEY `uq_categories_name` (`category_name`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES
(1,'Programming Cheat Sheets',NULL,'2026-11-14 04:36:05'),
(2,'Academic Reviewers','Reviewer PDFs, summary notes, practice questions and flashcards.','2026-11-14 04:39:03'),
(3,'Templates','Lab reports, capstone, thesis, resume and portfolio.','2026-11-14 04:39:03'),
(4,'Internship Guide','Requirements, interview tips and a portfolio checklist.','2026-11-14 04:39:03'),
(5,'Career Resources','Resume samples, LinkedIn and GitHub guides, free certifications.','2026-11-14 04:39:03'),
(6,'Learning Resources','General study materials for self paced learning.','2026-11-14 04:39:03'),
(7,'Software Repository','VS Code, GitHub Desktop, MySQL Workbench, XAMPP and Figma.','2026-11-14 04:39:03'),
(8,'Student Contributions','Reviewers and notes shared by your fellow students.','2026-11-14 04:39:03');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `folders`
--

DROP TABLE IF EXISTS `folders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `folders` (
  `folder_id` int(11) NOT NULL AUTO_INCREMENT,
  `folder_name` varchar(150) NOT NULL,
  `parent_folder_id` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`folder_id`),
  KEY `idx_folders_parent` (`parent_folder_id`),
  KEY `idx_folders_created_by` (`created_by`),
  CONSTRAINT `fk_folders_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_folders_parent` FOREIGN KEY (`parent_folder_id`) REFERENCES `folders` (`folder_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `folders`
--

LOCK TABLES `folders` WRITE;
/*!40000 ALTER TABLE `folders` DISABLE KEYS */;
/*!40000 ALTER TABLE `folders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `material_bookmarks`
--

DROP TABLE IF EXISTS `material_bookmarks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `material_bookmarks` (
  `user_id` int(11) NOT NULL,
  `material_id` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`material_id`),
  KEY `idx_material_bookmarks_material` (`material_id`),
  CONSTRAINT `fk_material_bookmarks_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`material_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_material_bookmarks_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `material_bookmarks`
--

LOCK TABLES `material_bookmarks` WRITE;
/*!40000 ALTER TABLE `material_bookmarks` DISABLE KEYS */;
/*!40000 ALTER TABLE `material_bookmarks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `material_likes`
--

DROP TABLE IF EXISTS `material_likes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `material_likes` (
  `user_id` int(11) NOT NULL,
  `material_id` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`material_id`),
  KEY `idx_material_likes_material` (`material_id`),
  CONSTRAINT `fk_material_likes_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`material_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_material_likes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `material_likes`
--

LOCK TABLES `material_likes` WRITE;
/*!40000 ALTER TABLE `material_likes` DISABLE KEYS */;
/*!40000 ALTER TABLE `material_likes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `materials`
--

DROP TABLE IF EXISTS `materials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `materials` (
  `material_id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `category_id` int(11) NOT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `year_level_id` int(11) DEFAULT NULL,
  `folder_id` int(11) DEFAULT NULL,
  `uploaded_by` int(11) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_type` varchar(50) NOT NULL,
  `file_size` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`material_id`),
  KEY `idx_material_title` (`title`),
  KEY `idx_material_category` (`category_id`),
  KEY `idx_material_subject` (`subject_id`),
  KEY `idx_material_year_level` (`year_level_id`),
  KEY `idx_material_folder` (`folder_id`),
  KEY `idx_material_uploaded_by` (`uploaded_by`),
  CONSTRAINT `fk_materials_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`),
  CONSTRAINT `fk_materials_folder` FOREIGN KEY (`folder_id`) REFERENCES `folders` (`folder_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_materials_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_materials_uploader` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_materials_year_level` FOREIGN KEY (`year_level_id`) REFERENCES `year_levels` (`year_level_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `materials`
--

LOCK TABLES `materials` WRITE;
/*!40000 ALTER TABLE `materials` DISABLE KEYS */;
INSERT INTO `materials` VALUES
(1,'SET for e-commerce transactions',NULL,1,1,1,NULL,5,'Philippine_Cybercrime_Law.pptx','uploads/materials/1796466493_ee487704e0eb09a36799.pptx','pptx',25254778,'2026-11-14 04:45:26','2026-12-05 10:28:13'),
(2,'NG Logo@2x',NULL,2,NULL,NULL,NULL,2,'NG Logo@2x.png','uploads/materials/1796523884_4226add8312c17872c48.png','png',41499,'2026-12-06 02:24:44','2026-12-06 02:24:44'),
(3,'NEXUS-logo',NULL,2,NULL,NULL,NULL,9,'NEXUS-logo.png','uploads/materials/1796653069_930197b077663bd2e3d9.png','png',142374,'2026-12-07 14:17:49','2026-12-07 14:17:49');
/*!40000 ALTER TABLE `materials` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `role_id` int(11) NOT NULL AUTO_INCREMENT,
  `role_name` enum('Admin','President','Vice-President','Secretary','Technical Committee','Student','Advisor','Contributor') NOT NULL DEFAULT 'Student',
  `description` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`role_id`),
  UNIQUE KEY `uq_roles_role_name` (`role_name`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES
(1,'Admin','Has complete control over the NEXUS system.'),
(3,'President','Provides final approval for submitted learning materials.'),
(4,'Vice-President','Reviews and approves submissions before presidential approval.'),
(5,'Secretary','Checks documentation and approves submissions.'),
(6,'Technical Committee','Evaluates submitted materials for quality, accuracy, and compliance.'),
(7,'Student','Can browse, view, and download published learning materials.'),
(8,'Advisor','Student Council adviser: final approval and publishing, together with the President'),
(9,'Contributor','Student who has shared notes: library access plus tracking of their own submissions');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `subjects`
--

DROP TABLE IF EXISTS `subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `subjects` (
  `subject_id` int(11) NOT NULL AUTO_INCREMENT,
  `subject_code` varchar(50) DEFAULT NULL,
  `subject_name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`subject_id`),
  UNIQUE KEY `uq_subjects_code` (`subject_code`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `subjects`
--

LOCK TABLES `subjects` WRITE;
/*!40000 ALTER TABLE `subjects` DISABLE KEYS */;
INSERT INTO `subjects` VALUES
(1,'IT-111','Intro to Computing',NULL,'2026-11-14 04:45:11');
/*!40000 ALTER TABLE `subjects` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `submissions`
--

DROP TABLE IF EXISTS `submissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `submissions` (
  `submission_id` int(11) NOT NULL AUTO_INCREMENT,
  `material_id` int(11) NOT NULL,
  `submitted_by` int(11) NOT NULL,
  `submission_status` enum('Pending Review','Under Technical Review','Pending Secretary','Pending Vice President','Pending President','Approved','Rejected','Revision Required','Published') NOT NULL DEFAULT 'Pending Review',
  `submission_notes` text DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`submission_id`),
  KEY `idx_submission_material` (`material_id`),
  KEY `idx_submission_status` (`submission_status`),
  KEY `idx_submission_user` (`submitted_by`),
  CONSTRAINT `fk_submissions_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`material_id`),
  CONSTRAINT `fk_submissions_submitter` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `submissions`
--

LOCK TABLES `submissions` WRITE;
/*!40000 ALTER TABLE `submissions` DISABLE KEYS */;
INSERT INTO `submissions` VALUES
(1,1,5,'Published','Uploaded by the Technical Committee.',NULL,'2026-11-14 04:45:26','2026-11-14 04:53:46'),
(2,2,2,'Published','Uploaded by the Technical Committee.',NULL,'2026-12-06 02:24:44','2026-12-06 02:32:16'),
(3,3,9,'Published','test 123 mama ko maganda papa ko pogi',NULL,'2026-12-07 14:17:49','2026-12-07 14:24:37');
/*!40000 ALTER TABLE `submissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_roles`
--

DROP TABLE IF EXISTS `user_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_roles` (
  `user_role_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  PRIMARY KEY (`user_role_id`),
  UNIQUE KEY `uq_user_role` (`user_id`,`role_id`),
  KEY `idx_user_roles_role` (`role_id`),
  CONSTRAINT `fk_user_roles_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_user_roles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_roles`
--

LOCK TABLES `user_roles` WRITE;
/*!40000 ALTER TABLE `user_roles` DISABLE KEYS */;
INSERT INTO `user_roles` VALUES
(13,2,8),
(7,5,6),
(8,6,5),
(9,7,4),
(10,8,3),
(14,9,9),
(15,10,6);
/*!40000 ALTER TABLE `user_roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `first_name` varchar(255) DEFAULT NULL,
  `Last_name` varchar(255) DEFAULT NULL,
  `nickname` varchar(100) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `password` varchar(255) NOT NULL COMMENT 'PHP password_hash() output; never plaintext',
  `account_status` enum('active','blocked','deactivated') NOT NULL DEFAULT 'active',
  `status_reason` varchar(500) DEFAULT NULL,
  `status_changed_at` timestamp NULL DEFAULT NULL,
  `status_changed_by` int(11) DEFAULT NULL,
  `date_changed` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `date_registered` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES
(2,'Niel Francis Benedict','Betita',NULL,'23-71674@g.batstate-u.edu.ph','$2y$12$7U8LmyH3nf03bK4u1l3GU.UAFDVD36wonEuU2t4E/.vHgcH.UHdp6','active',NULL,NULL,NULL,'2026-12-05 10:10:49','2026-11-12 16:18:32'),
(5,'Ryan Palo','kasi malupit ako',NULL,'test123-@g.batstate-u.edu.ph','$2y$12$YG7vyI4hpGy6CUZtANdOf.cGPAXsLttCTbL6dGmlLWINIs1ur4MWe','deactivated',NULL,'2026-12-07 14:22:06',2,'2026-12-07 14:22:06','2026-11-14 04:05:40'),
(6,'Valentina','Aquino',NULL,'24-72000@g.batstate-u.edu.ph','$2y$12$5f9y34BehNL5lRSdKC1NSeN6pS100HgqwZn7.d0wX5FpMKLYHBmNu','active',NULL,NULL,NULL,'2026-12-05 10:10:49','2026-12-02 06:31:01'),
(7,'Airho','Calingasan',NULL,'25-71179@g.batstate-u.edu.ph','$2y$12$kgRIw0OouSp0yYuHARVvpuD89y39rLIeS4fuaN0JX0pILw0CxGM9m','active',NULL,NULL,NULL,'2026-12-05 10:10:49','2026-12-02 06:31:57'),
(8,'Pzyrell Shayne','Pulido',NULL,'24-78437@g.batstate-u.edu.ph','$2y$12$7U8LmyH3nf03bK4u1l3GU.UAFDVD36wonEuU2t4E/.vHgcH.UHdp6','active',NULL,NULL,NULL,'2026-12-05 10:10:49','2026-12-05 10:02:02'),
(9,'Althea','Arinton',NULL,'25-76736@g.batstate-u.edu.ph','$2y$12$aDmXfVv29RcAGGQeKiOha.FWMCeSLpFSrGyElzoCcM7tNQ3o9P9Ki','active',NULL,NULL,NULL,'2026-12-07 14:16:11','2026-12-07 14:16:11'),
(10,'Alfred','Corpuz',NULL,'26-70336@g.batstate-u.edu.ph','$2y$12$iGK9VKcOUekPj6U41dmsleicvCdSusAIo/DKYNQ/JcZfi2Pn5IExm','active',NULL,NULL,NULL,'2026-12-07 14:21:56','2026-12-07 14:21:56');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `year_levels`
--

DROP TABLE IF EXISTS `year_levels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `year_levels` (
  `year_level_id` int(11) NOT NULL AUTO_INCREMENT,
  `year_level_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`year_level_id`),
  UNIQUE KEY `uq_year_levels_name` (`year_level_name`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `year_levels`
--

LOCK TABLES `year_levels` WRITE;
/*!40000 ALTER TABLE `year_levels` DISABLE KEYS */;
INSERT INTO `year_levels` VALUES
(1,'1st year',NULL,'2026-11-14 04:36:17'),
(2,'2nd year',NULL,'2026-11-14 04:39:03'),
(3,'3rd year',NULL,'2026-11-14 04:39:03'),
(4,'4th year',NULL,'2026-11-14 04:39:03');
/*!40000 ALTER TABLE `year_levels` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-07 22:29:12
