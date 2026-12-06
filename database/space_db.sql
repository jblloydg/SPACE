-- =====================================================================
-- SPACE — full database export (schema + seed data), GENERATED.
-- Do not edit: the source is database/migrations + database/seeds.
-- Regenerate: php database/migrate.php --fresh --seed, then mysqldump.
-- For phpMyAdmin import and MySQL Workbench reverse-engineering (ERD).
-- =====================================================================

-- MariaDB dump 10.19  Distrib 10.11.14-MariaDB, for debian-linux-gnu (x86_64)
--
-- Host: localhost    Database: space
-- ------------------------------------------------------
-- Server version	10.11.14-MariaDB-0ubuntu0.24.04.1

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
-- Table structure for table `announcements`
--

DROP TABLE IF EXISTS `announcements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `announcements` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(150) NOT NULL,
  `body` text NOT NULL,
  `audience` enum('ALL','STUDENTS','FACULTY') NOT NULL DEFAULT 'ALL',
  `created_by` int(10) unsigned DEFAULT NULL,
  `published_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL COMMENT 'Set = hidden (soft delete)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_announcements_published` (`published_at`),
  KEY `fk_announcements_user` (`created_by`),
  CONSTRAINT `fk_announcements_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `announcements`
--

LOCK TABLES `announcements` WRITE;
/*!40000 ALTER TABLE `announcements` DISABLE KEYS */;
INSERT INTO `announcements` VALUES
(1,'Welcome to SPACE','Schedules, rooms and attendance for the IT Program are now in one place.','ALL',1,'2026-12-06 14:10:05',NULL,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `announcements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `api_keys`
--

DROP TABLE IF EXISTS `api_keys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_keys` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `name` varchar(100) NOT NULL,
  `key_prefix` char(12) NOT NULL COMMENT 'First 12 chars, shown in lists',
  `key_hash` char(64) NOT NULL COMMENT 'SHA-256 of the full key',
  `scopes` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`scopes`)),
  `last_used_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_api_keys_hash` (`key_hash`),
  KEY `fk_api_keys_user` (`user_id`),
  KEY `fk_api_keys_creator` (`created_by`),
  CONSTRAINT `fk_api_keys_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_api_keys_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `api_keys`
--

LOCK TABLES `api_keys` WRITE;
/*!40000 ALTER TABLE `api_keys` DISABLE KEYS */;
/*!40000 ALTER TABLE `api_keys` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `attendance_records`
--

DROP TABLE IF EXISTS `attendance_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `attendance_records` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `session_id` int(10) unsigned NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `status` enum('PRESENT','ABSENT','LATE','EXCUSED') NOT NULL DEFAULT 'PRESENT',
  `method` enum('MANUAL','QR') NOT NULL DEFAULT 'MANUAL',
  `remarks` varchar(255) DEFAULT NULL,
  `marked_by` int(10) unsigned DEFAULT NULL,
  `marked_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attendance_records` (`session_id`,`student_id`),
  KEY `idx_attendance_records_student` (`student_id`),
  KEY `fk_att_records_marker` (`marked_by`),
  CONSTRAINT `fk_att_records_marker` FOREIGN KEY (`marked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_att_records_session` FOREIGN KEY (`session_id`) REFERENCES `attendance_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_att_records_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attendance_records`
--

LOCK TABLES `attendance_records` WRITE;
/*!40000 ALTER TABLE `attendance_records` DISABLE KEYS */;
/*!40000 ALTER TABLE `attendance_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `attendance_sessions`
--

DROP TABLE IF EXISTS `attendance_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `attendance_sessions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `offering_id` int(10) unsigned NOT NULL,
  `meeting_slot_id` int(10) unsigned DEFAULT NULL,
  `room_id` int(10) unsigned DEFAULT NULL COMMENT 'Room actually used',
  `room_other` varchar(100) DEFAULT NULL COMMENT '"Others…" typed name',
  `session_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time DEFAULT NULL,
  `topic` varchar(255) DEFAULT NULL,
  `status` enum('OPEN','CLOSED') NOT NULL DEFAULT 'OPEN',
  `qr_mode` enum('OFF','TEACHER','TEACHER_MAYOR') NOT NULL DEFAULT 'OFF',
  `qr_opened_at` datetime DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attendance_sessions` (`offering_id`,`session_date`,`start_time`),
  KEY `fk_att_sessions_slot` (`meeting_slot_id`),
  KEY `fk_att_sessions_creator` (`created_by`),
  KEY `idx_att_sessions_room_date` (`room_id`,`session_date`),
  CONSTRAINT `fk_att_sessions_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_att_sessions_offering` FOREIGN KEY (`offering_id`) REFERENCES `offerings` (`id`),
  CONSTRAINT `fk_att_sessions_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`),
  CONSTRAINT `fk_att_sessions_slot` FOREIGN KEY (`meeting_slot_id`) REFERENCES `meeting_slots` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_att_sessions_room` CHECK (`room_id` is null <> (`room_other` is null))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attendance_sessions`
--

LOCK TABLES `attendance_sessions` WRITE;
/*!40000 ALTER TABLE `attendance_sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `attendance_sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(50) NOT NULL COMMENT 'e.g. join.confirm, offering.claim',
  `entity_type` varchar(50) NOT NULL COMMENT 'e.g. join_request, offering',
  `entity_id` int(10) unsigned DEFAULT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details`)),
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  KEY `idx_audit_actor` (`actor_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `fk_audit_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_logs`
--

LOCK TABLES `audit_logs` WRITE;
/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `blocked_dates`
--

DROP TABLE IF EXISTS `blocked_dates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `blocked_dates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `blocked_date` date NOT NULL,
  `type` enum('HOLIDAY','SUSPENSION','ADMIN') NOT NULL DEFAULT 'ADMIN',
  `source` enum('NAGER','MANUAL') NOT NULL DEFAULT 'MANUAL',
  `name` varchar(150) NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `room_id` int(10) unsigned DEFAULT NULL COMMENT 'NULL = all rooms',
  `start_time` time DEFAULT NULL COMMENT 'NULL = whole day',
  `created_by` int(10) unsigned DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL COMMENT 'Set = hidden (soft delete)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blocked_dates` (`blocked_date`,`source`,`name`),
  KEY `idx_blocked_dates` (`blocked_date`),
  KEY `fk_blocked_room` (`room_id`),
  KEY `fk_blocked_user` (`created_by`),
  CONSTRAINT `fk_blocked_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`),
  CONSTRAINT `fk_blocked_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `blocked_dates`
--

LOCK TABLES `blocked_dates` WRITE;
/*!40000 ALTER TABLE `blocked_dates` DISABLE KEYS */;
INSERT INTO `blocked_dates` VALUES
(1,'2026-12-08','HOLIDAY','NAGER','Feast of the Immaculate Conception',NULL,NULL,NULL,NULL,NULL,'2026-12-06 14:10:05'),
(2,'2026-12-24','HOLIDAY','NAGER','Christmas Eve',NULL,NULL,NULL,NULL,NULL,'2026-12-06 14:10:05'),
(3,'2026-12-25','HOLIDAY','NAGER','Christmas Day',NULL,NULL,NULL,NULL,NULL,'2026-12-06 14:10:05'),
(4,'2026-12-30','HOLIDAY','NAGER','Rizal Day',NULL,NULL,NULL,NULL,NULL,'2026-12-06 14:10:05'),
(5,'2026-12-31','HOLIDAY','NAGER','Last Day of the Year',NULL,NULL,NULL,NULL,NULL,'2026-12-06 14:10:05');
/*!40000 ALTER TABLE `blocked_dates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `calendar_events`
--

DROP TABLE IF EXISTS `calendar_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendar_events` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `source_type` enum('RESERVATION','PETITION_SLOT') NOT NULL,
  `source_id` int(10) unsigned NOT NULL,
  `event_id` varchar(100) NOT NULL,
  `payload_hash` char(32) DEFAULT NULL COMMENT 'md5 of what was sent; NULL = not sent yet',
  `synced_at` datetime DEFAULT NULL,
  `last_error` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_calendar_source` (`source_type`,`source_id`),
  UNIQUE KEY `uq_calendar_event` (`event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `calendar_events`
--

LOCK TABLES `calendar_events` WRITE;
/*!40000 ALTER TABLE `calendar_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `calendar_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `enrollments`
--

DROP TABLE IF EXISTS `enrollments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `enrollments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` int(10) unsigned NOT NULL,
  `offering_id` int(10) unsigned NOT NULL,
  `join_request_id` int(10) unsigned DEFAULT NULL,
  `status` enum('ACTIVE','REMOVED') NOT NULL DEFAULT 'ACTIVE',
  `enrolled_by` int(10) unsigned DEFAULT NULL COMMENT 'Who confirmed the join',
  `enrolled_at` datetime NOT NULL DEFAULT current_timestamp(),
  `removed_by` int(10) unsigned DEFAULT NULL,
  `removed_at` datetime DEFAULT NULL,
  `removal_reason` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_enrollments_student_offering` (`student_id`,`offering_id`),
  KEY `idx_enrollments_offering` (`offering_id`,`status`),
  KEY `fk_enrollments_request` (`join_request_id`),
  KEY `fk_enrollments_enroller` (`enrolled_by`),
  KEY `fk_enrollments_remover` (`removed_by`),
  CONSTRAINT `fk_enrollments_enroller` FOREIGN KEY (`enrolled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_enrollments_offering` FOREIGN KEY (`offering_id`) REFERENCES `offerings` (`id`),
  CONSTRAINT `fk_enrollments_remover` FOREIGN KEY (`removed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_enrollments_request` FOREIGN KEY (`join_request_id`) REFERENCES `join_requests` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_enrollments_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `enrollments`
--

LOCK TABLES `enrollments` WRITE;
/*!40000 ALTER TABLE `enrollments` DISABLE KEYS */;
INSERT INTO `enrollments` VALUES
(1,6,1,1,'ACTIVE',3,'2026-12-06 14:10:05',NULL,NULL,NULL),
(2,6,2,1,'ACTIVE',3,'2026-12-06 14:10:05',NULL,NULL,NULL),
(3,6,3,1,'ACTIVE',3,'2026-12-06 14:10:05',NULL,NULL,NULL),
(4,7,1,2,'ACTIVE',6,'2026-12-06 14:10:05',NULL,NULL,NULL),
(5,7,2,2,'ACTIVE',6,'2026-12-06 14:10:05',NULL,NULL,NULL),
(6,7,3,2,'ACTIVE',6,'2026-12-06 14:10:05',NULL,NULL,NULL);
/*!40000 ALTER TABLE `enrollments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `join_requests`
--

DROP TABLE IF EXISTS `join_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `join_requests` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` int(10) unsigned NOT NULL,
  `request_type` enum('REGULAR','IRREGULAR') NOT NULL,
  `section_id` int(10) unsigned DEFAULT NULL,
  `offering_id` int(10) unsigned DEFAULT NULL,
  `status` enum('PENDING','CONFIRMED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `message` varchar(255) DEFAULT NULL COMMENT 'Optional note from the student',
  `decided_by` int(10) unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_join_requests_student` (`student_id`,`status`),
  KEY `idx_join_requests_section` (`section_id`,`status`),
  KEY `idx_join_requests_offering` (`offering_id`,`status`),
  KEY `fk_join_requests_decider` (`decided_by`),
  CONSTRAINT `fk_join_requests_decider` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_join_requests_offering` FOREIGN KEY (`offering_id`) REFERENCES `offerings` (`id`),
  CONSTRAINT `fk_join_requests_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `fk_join_requests_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_join_requests_target` CHECK (`request_type` = 'REGULAR' and `section_id` is not null and `offering_id` is null or `request_type` = 'IRREGULAR' and `offering_id` is not null and `section_id` is null)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `join_requests`
--

LOCK TABLES `join_requests` WRITE;
/*!40000 ALTER TABLE `join_requests` DISABLE KEYS */;
INSERT INTO `join_requests` VALUES
(1,6,'REGULAR',1,NULL,'CONFIRMED',NULL,3,'2026-12-06 14:10:05',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(2,7,'REGULAR',1,NULL,'CONFIRMED',NULL,6,'2026-12-06 14:10:05',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(3,8,'IRREGULAR',NULL,4,'PENDING',NULL,NULL,NULL,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `join_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `meeting_slots`
--

DROP TABLE IF EXISTS `meeting_slots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `meeting_slots` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `offering_id` int(10) unsigned NOT NULL,
  `day_of_week` tinyint(3) unsigned NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `room_id` int(10) unsigned DEFAULT NULL,
  `slot_type` enum('LEC','LAB') NOT NULL DEFAULT 'LEC',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_meeting_slots_offering` (`offering_id`),
  KEY `idx_meeting_slots_room_day` (`room_id`,`day_of_week`),
  CONSTRAINT `fk_meeting_slots_offering` FOREIGN KEY (`offering_id`) REFERENCES `offerings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_meeting_slots_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_meeting_slots_day` CHECK (`day_of_week` between 1 and 7),
  CONSTRAINT `chk_meeting_slots_time` CHECK (`end_time` > `start_time`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `meeting_slots`
--

LOCK TABLES `meeting_slots` WRITE;
/*!40000 ALTER TABLE `meeting_slots` DISABLE KEYS */;
INSERT INTO `meeting_slots` VALUES
(1,1,1,'08:00:00','10:00:00',1,'LEC','2026-12-06 14:10:05','2026-12-06 14:10:05'),
(2,1,3,'08:00:00','09:00:00',1,'LEC','2026-12-06 14:10:05','2026-12-06 14:10:05'),
(3,2,2,'13:00:00','16:00:00',3,'LAB','2026-12-06 14:10:05','2026-12-06 14:10:05'),
(4,3,4,'10:00:00','12:00:00',2,'LEC','2026-12-06 14:10:05','2026-12-06 14:10:05'),
(5,4,1,'10:00:00','12:00:00',1,'LEC','2026-12-06 14:10:05','2026-12-06 14:10:05'),
(6,5,5,'13:00:00','16:00:00',4,'LAB','2026-12-06 14:10:05','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `meeting_slots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `filename` varchar(255) NOT NULL,
  `ran_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`filename`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES
('001_identity.sql','2026-12-06 14:10:05'),
('002_rooms.sql','2026-12-06 14:10:05'),
('003_academic.sql','2026-12-06 14:10:05'),
('004_attendance_audit.sql','2026-12-06 14:10:05'),
('005_scheduling.sql','2026-12-06 14:10:05'),
('006_subjects_attendance_qr.sql','2026-12-06 14:10:05'),
('007_toggle_queue_room_used.sql','2026-12-06 14:10:05'),
('008_booking_approval_toggle.sql','2026-12-06 14:10:05'),
('009_integrations.sql','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `type` varchar(50) NOT NULL,
  `title` varchar(150) NOT NULL,
  `body` varchar(500) DEFAULT NULL,
  `link` varchar(255) DEFAULT NULL,
  `read_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user` (`user_id`,`read_at`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `offerings`
--

DROP TABLE IF EXISTS `offerings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `offerings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `section_id` int(10) unsigned NOT NULL,
  `subject_id` int(10) unsigned NOT NULL,
  `teacher_id` int(10) unsigned DEFAULT NULL,
  `claimed_at` datetime DEFAULT NULL,
  `assigned_by` int(10) unsigned DEFAULT NULL COMMENT 'Adviser/admin who attached the subject to the section',
  `capacity` smallint(5) unsigned DEFAULT NULL COMMENT 'Optional cap for irregular joiners',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_offerings_section_subject` (`section_id`,`subject_id`),
  KEY `idx_offerings_teacher` (`teacher_id`),
  KEY `fk_offerings_subject` (`subject_id`),
  KEY `fk_offerings_assigner` (`assigned_by`),
  CONSTRAINT `fk_offerings_assigner` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_offerings_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `fk_offerings_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`),
  CONSTRAINT `fk_offerings_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `offerings`
--

LOCK TABLES `offerings` WRITE;
/*!40000 ALTER TABLE `offerings` DISABLE KEYS */;
INSERT INTO `offerings` VALUES
(1,1,1,4,'2026-12-06 14:10:05',3,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(2,1,2,NULL,NULL,3,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(3,1,3,5,'2026-12-06 14:10:05',3,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(4,2,1,4,'2026-12-06 14:10:05',3,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(5,3,4,NULL,NULL,3,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `offerings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `overwrites`
--

DROP TABLE IF EXISTS `overwrites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `overwrites` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `target_type` enum('RESERVATION','CLASS') NOT NULL,
  `source` enum('MANUAL','ATTENDANCE') NOT NULL DEFAULT 'MANUAL',
  `reservation_id` int(10) unsigned DEFAULT NULL COMMENT 'Target booking (RESERVATION)',
  `meeting_slot_id` int(10) unsigned DEFAULT NULL COMMENT 'Target class (CLASS)',
  `overwrite_date` date NOT NULL,
  `room_id` int(10) unsigned NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `reserved_by` int(10) unsigned DEFAULT NULL COMMENT 'Reserved · name (original holder)',
  `scheduled_by` int(10) unsigned NOT NULL COMMENT 'Scheduled · name (who took it)',
  `new_reservation_id` int(10) unsigned DEFAULT NULL COMMENT 'Booking created for scheduled_by (MANUAL)',
  `attendance_session_id` int(10) unsigned DEFAULT NULL COMMENT 'Session whose room used caused it (ATTENDANCE)',
  `previous_overwrite_id` int(10) unsigned DEFAULT NULL COMMENT 'Chain link',
  `reason` varchar(255) NOT NULL,
  `status` enum('ACTIVE','UNDONE') NOT NULL DEFAULT 'ACTIVE',
  `undone_by` int(10) unsigned DEFAULT NULL,
  `undone_at` datetime DEFAULT NULL,
  `undo_note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_overwrites_slot_date` (`meeting_slot_id`,`overwrite_date`),
  KEY `idx_overwrites_room_date` (`room_id`,`overwrite_date`),
  KEY `idx_overwrites_status` (`status`),
  KEY `fk_overwrites_reservation` (`reservation_id`),
  KEY `fk_overwrites_reserved` (`reserved_by`),
  KEY `fk_overwrites_scheduled` (`scheduled_by`),
  KEY `fk_overwrites_new_res` (`new_reservation_id`),
  KEY `fk_overwrites_session` (`attendance_session_id`),
  KEY `fk_overwrites_previous` (`previous_overwrite_id`),
  KEY `fk_overwrites_undone_by` (`undone_by`),
  CONSTRAINT `fk_overwrites_new_res` FOREIGN KEY (`new_reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_overwrites_previous` FOREIGN KEY (`previous_overwrite_id`) REFERENCES `overwrites` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_overwrites_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_overwrites_reserved` FOREIGN KEY (`reserved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_overwrites_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`),
  CONSTRAINT `fk_overwrites_scheduled` FOREIGN KEY (`scheduled_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_overwrites_session` FOREIGN KEY (`attendance_session_id`) REFERENCES `attendance_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_overwrites_slot` FOREIGN KEY (`meeting_slot_id`) REFERENCES `meeting_slots` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_overwrites_undone_by` FOREIGN KEY (`undone_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `overwrites`
--

LOCK TABLES `overwrites` WRITE;
/*!40000 ALTER TABLE `overwrites` DISABLE KEYS */;
/*!40000 ALTER TABLE `overwrites` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `petition_availability`
--

DROP TABLE IF EXISTS `petition_availability`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `petition_availability` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `signature_id` int(10) unsigned NOT NULL,
  `day_of_week` tinyint(3) unsigned NOT NULL COMMENT '1 = Monday ... 7 = Sunday',
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_availability_signature` (`signature_id`),
  CONSTRAINT `fk_availability_signature` FOREIGN KEY (`signature_id`) REFERENCES `petition_signatures` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_availability_day` CHECK (`day_of_week` between 1 and 7),
  CONSTRAINT `chk_availability_time` CHECK (`end_time` > `start_time`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `petition_availability`
--

LOCK TABLES `petition_availability` WRITE;
/*!40000 ALTER TABLE `petition_availability` DISABLE KEYS */;
INSERT INTO `petition_availability` VALUES
(1,1,2,'13:00:00','17:00:00'),
(2,1,4,'13:00:00','17:00:00'),
(3,2,2,'14:00:00','18:00:00'),
(4,2,5,'08:00:00','12:00:00');
/*!40000 ALTER TABLE `petition_availability` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `petition_signatures`
--

DROP TABLE IF EXISTS `petition_signatures`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `petition_signatures` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `petition_id` int(10) unsigned NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_petition_signatures` (`petition_id`,`student_id`),
  KEY `fk_signatures_student` (`student_id`),
  CONSTRAINT `fk_signatures_petition` FOREIGN KEY (`petition_id`) REFERENCES `petitions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_signatures_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `petition_signatures`
--

LOCK TABLES `petition_signatures` WRITE;
/*!40000 ALTER TABLE `petition_signatures` DISABLE KEYS */;
INSERT INTO `petition_signatures` VALUES
(1,1,7,'Failed last term','2026-12-06 14:10:05'),
(2,1,8,NULL,'2026-12-06 14:10:05');
/*!40000 ALTER TABLE `petition_signatures` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `petitions`
--

DROP TABLE IF EXISTS `petitions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `petitions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `term_id` int(10) unsigned NOT NULL,
  `subject_id` int(10) unsigned NOT NULL,
  `kind` enum('SUMMER','REGULAR') NOT NULL DEFAULT 'SUMMER',
  `status` enum('OPEN','THRESHOLD_REACHED','OPENED','FACULTY_ASSIGNED','SCHEDULED','CLOSED','CANCELLED') NOT NULL DEFAULT 'OPEN',
  `min_required` smallint(5) unsigned NOT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `claimed_by` int(10) unsigned DEFAULT NULL COMMENT 'Teacher who claimed the opened class',
  `claim_confirmed_by` int(10) unsigned DEFAULT NULL COMMENT 'Program Head who confirmed the claim',
  `offering_id` int(10) unsigned DEFAULT NULL COMMENT 'Set when the class is scheduled',
  `status_note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_petitions_term_status` (`term_id`,`status`),
  KEY `fk_petitions_subject` (`subject_id`),
  KEY `fk_petitions_creator` (`created_by`),
  KEY `fk_petitions_claimer` (`claimed_by`),
  KEY `fk_petitions_confirm` (`claim_confirmed_by`),
  KEY `fk_petitions_offering` (`offering_id`),
  CONSTRAINT `fk_petitions_claimer` FOREIGN KEY (`claimed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_petitions_confirm` FOREIGN KEY (`claim_confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_petitions_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_petitions_offering` FOREIGN KEY (`offering_id`) REFERENCES `offerings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_petitions_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`),
  CONSTRAINT `fk_petitions_term` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `petitions`
--

LOCK TABLES `petitions` WRITE;
/*!40000 ALTER TABLE `petitions` DISABLE KEYS */;
INSERT INTO `petitions` VALUES
(1,2,3,'REGULAR','OPEN',3,7,NULL,NULL,NULL,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `petitions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pre_electives`
--

DROP TABLE IF EXISTS `pre_electives`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pre_electives` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(10) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pre_electives_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pre_electives`
--

LOCK TABLES `pre_electives` WRITE;
/*!40000 ALTER TABLE `pre_electives` DISABLE KEYS */;
INSERT INTO `pre_electives` VALUES
(1,'BAN','BAN Track','Placeholder description — replace with the official track name',1,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(2,'MGD','MGD Track','Placeholder description — replace with the official track name',1,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(3,'MMD','MMD Track','Placeholder description — replace with the official track name',1,'2026-12-06 14:10:05','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `pre_electives` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `rate_limits`
--

DROP TABLE IF EXISTS `rate_limits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rate_limits` (
  `bucket` varchar(100) NOT NULL COMMENT 'user:4 / key:7 / ip:127.0.0.1',
  `window_start` datetime NOT NULL,
  `hits` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`bucket`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `rate_limits`
--

LOCK TABLES `rate_limits` WRITE;
/*!40000 ALTER TABLE `rate_limits` DISABLE KEYS */;
/*!40000 ALTER TABLE `rate_limits` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `remember_tokens`
--

DROP TABLE IF EXISTS `remember_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `remember_tokens` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `selector` char(24) NOT NULL COMMENT 'Public lookup key (12 random bytes as hex)',
  `token_hash` char(64) NOT NULL COMMENT 'SHA-256 of the secret validator',
  `user_agent` varchar(255) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `last_used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_remember_selector` (`selector`),
  KEY `idx_remember_user` (`user_id`),
  KEY `idx_remember_expires` (`expires_at`),
  CONSTRAINT `fk_remember_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `remember_tokens`
--

LOCK TABLES `remember_tokens` WRITE;
/*!40000 ALTER TABLE `remember_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `remember_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservation_queue`
--

DROP TABLE IF EXISTS `reservation_queue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservation_queue` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `room_id` int(10) unsigned NOT NULL,
  `queue_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `type` enum('MAKEUP','SPECIAL','DEFENSE','REVIEW','ORG','CLASS') NOT NULL COMMENT 'CLASS = a class owner waiting to turn their class back on',
  `purpose` varchar(255) NOT NULL,
  `offering_id` int(10) unsigned DEFAULT NULL,
  `section_id` int(10) unsigned DEFAULT NULL,
  `meeting_slot_id` int(10) unsigned DEFAULT NULL,
  `status` enum('WAITING','SCHEDULED','CANCELLED','EXPIRED') NOT NULL DEFAULT 'WAITING',
  `scheduled_reservation_id` int(10) unsigned DEFAULT NULL COMMENT 'The booking made when promoted',
  `created_at` datetime(3) NOT NULL DEFAULT current_timestamp(3) COMMENT 'Queue order (ms precision)',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_queue_slot` (`room_id`,`queue_date`,`status`),
  KEY `fk_queue_user` (`user_id`),
  KEY `fk_queue_offering` (`offering_id`),
  KEY `fk_queue_section` (`section_id`),
  KEY `fk_queue_reservation` (`scheduled_reservation_id`),
  KEY `idx_queue_meeting_slot` (`meeting_slot_id`,`queue_date`,`status`),
  CONSTRAINT `fk_queue_meeting_slot` FOREIGN KEY (`meeting_slot_id`) REFERENCES `meeting_slots` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_queue_offering` FOREIGN KEY (`offering_id`) REFERENCES `offerings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_queue_reservation` FOREIGN KEY (`scheduled_reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_queue_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`),
  CONSTRAINT `fk_queue_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_queue_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_queue`
--

LOCK TABLES `reservation_queue` WRITE;
/*!40000 ALTER TABLE `reservation_queue` DISABLE KEYS */;
/*!40000 ALTER TABLE `reservation_queue` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservations`
--

DROP TABLE IF EXISTS `reservations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `room_id` int(10) unsigned NOT NULL,
  `type` enum('MAKEUP','SPECIAL','DEFENSE','REVIEW','ORG') NOT NULL,
  `reservation_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `requested_by` int(10) unsigned NOT NULL,
  `purpose` varchar(255) NOT NULL,
  `offering_id` int(10) unsigned DEFAULT NULL COMMENT 'Class-related types (make-up, special class)',
  `section_id` int(10) unsigned DEFAULT NULL COMMENT 'Section involved',
  `source` enum('DIRECT','QUEUE','OVERWRITE') NOT NULL DEFAULT 'DIRECT',
  `on_overwrite_id` int(10) unsigned DEFAULT NULL COMMENT 'A new request made on an overwritten slot (§4.9)',
  `status` enum('PENDING','APPROVED','REJECTED','COMPLETED','CANCELLED','OVERWRITTEN') NOT NULL DEFAULT 'PENDING',
  `decided_by` int(10) unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_note` varchar(255) DEFAULT NULL,
  `cancelled_by` int(10) unsigned DEFAULT NULL,
  `cancel_reason` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `active_slot` varchar(40) GENERATED ALWAYS AS (if(`status` = 'APPROVED',concat(`room_id`,'|',`reservation_date`,'|',`start_time`),NULL)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reservations_active_slot` (`active_slot`),
  KEY `idx_reservations_room_date` (`room_id`,`reservation_date`),
  KEY `idx_reservations_requester` (`requested_by`),
  KEY `idx_reservations_status` (`status`),
  KEY `fk_reservations_offering` (`offering_id`),
  KEY `fk_reservations_section` (`section_id`),
  KEY `fk_reservations_decider` (`decided_by`),
  KEY `fk_reservations_canceller` (`cancelled_by`),
  KEY `fk_reservations_on_overwrite` (`on_overwrite_id`),
  CONSTRAINT `fk_reservations_canceller` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reservations_decider` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reservations_offering` FOREIGN KEY (`offering_id`) REFERENCES `offerings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reservations_on_overwrite` FOREIGN KEY (`on_overwrite_id`) REFERENCES `overwrites` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reservations_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`),
  CONSTRAINT `fk_reservations_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reservations_user` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`),
  CONSTRAINT `chk_reservations_time` CHECK (`end_time` > `start_time`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservations`
--

LOCK TABLES `reservations` WRITE;
/*!40000 ALTER TABLE `reservations` DISABLE KEYS */;
INSERT INTO `reservations` VALUES
(1,2,'MAKEUP','2026-12-09','13:00:00','15:00:00',4,'Make-up class for IT 101',1,1,'DIRECT',NULL,'APPROVED',NULL,NULL,NULL,NULL,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05','2|2026-12-09|13:00:00'),
(2,4,'DEFENSE','2026-12-10','13:00:00','15:00:00',5,'Capstone title defense',NULL,NULL,'DIRECT',NULL,'PENDING',NULL,NULL,NULL,NULL,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05',NULL),
(3,5,'REVIEW','2026-12-11','15:00:00','17:00:00',6,'Midterm review session',NULL,1,'DIRECT',NULL,'PENDING',NULL,NULL,NULL,NULL,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05',NULL);
/*!40000 ALTER TABLE `reservations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` tinyint(3) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(30) NOT NULL,
  `name` varchar(60) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES
(1,'STUDENT','Student','Joins sections/offerings, views own schedule and attendance'),
(2,'MAYOR','Mayor','Class mayor: can confirm join requests for their section'),
(3,'FACULTY','Faculty','Claims offerings, takes attendance'),
(4,'BATCH_ADVISER','Batch Adviser','Manages sections and assigns subjects to sections'),
(5,'PROGRAM_HEAD','Program Head','Manages terms, subjects and pre-electives; views reports'),
(6,'ADMIN','Admin','Full system access');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `room_photos`
--

DROP TABLE IF EXISTS `room_photos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `room_photos` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `room_id` int(10) unsigned NOT NULL,
  `file_path` varchar(255) NOT NULL COMMENT 'Relative path under public/uploads/rooms/',
  `caption` varchar(150) DEFAULT NULL,
  `sort_order` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_room_photos_room` (`room_id`),
  CONSTRAINT `fk_room_photos_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `room_photos`
--

LOCK TABLES `room_photos` WRITE;
/*!40000 ALTER TABLE `room_photos` DISABLE KEYS */;
/*!40000 ALTER TABLE `room_photos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `rooms`
--

DROP TABLE IF EXISTS `rooms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rooms` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `room_no` varchar(12) DEFAULT NULL COMMENT 'System tracing number, e.g. RM-0001 (never changes)',
  `code` varchar(20) NOT NULL COMMENT 'Short label shown on schedules, e.g. RM-201',
  `name` varchar(100) NOT NULL,
  `building` varchar(100) DEFAULT NULL,
  `floor` tinyint(4) DEFAULT NULL COMMENT '0 = ground floor, 1 = 1st floor, ...',
  `capacity` smallint(5) unsigned DEFAULT NULL,
  `room_type` enum('CLASSROOM','LABORATORY') NOT NULL DEFAULT 'CLASSROOM',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `notes` varchar(255) DEFAULT NULL COMMENT 'Amenities, e.g. projector, aircon',
  `deleted_at` datetime DEFAULT NULL COMMENT 'Set = hidden (soft delete)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rooms_code` (`code`),
  UNIQUE KEY `uq_rooms_room_no` (`room_no`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `rooms`
--

LOCK TABLES `rooms` WRITE;
/*!40000 ALTER TABLE `rooms` DISABLE KEYS */;
INSERT INTO `rooms` VALUES
(1,'RM-0001','RM-101','Room 101','IT Building',1,40,'CLASSROOM',1,'Projector',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(2,'RM-0002','RM-102','Room 102','IT Building',1,40,'CLASSROOM',1,NULL,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(3,'RM-0003','LAB-201','Computer Lab 1','IT Building',2,35,'LABORATORY',1,'PCs not working; used as a plain room',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(4,'RM-0004','LAB-202','Computer Lab 2','IT Building',2,35,'LABORATORY',1,NULL,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(5,'RM-0005','RM-103','Room 103','IT Building',1,30,'CLASSROOM',1,NULL,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `rooms` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sections`
--

DROP TABLE IF EXISTS `sections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sections` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `term_id` int(10) unsigned NOT NULL,
  `year_level` tinyint(3) unsigned NOT NULL,
  `pre_elective_id` int(10) unsigned DEFAULT NULL,
  `letter` char(1) NOT NULL,
  `code` varchar(20) NOT NULL,
  `adviser_id` int(10) unsigned DEFAULT NULL,
  `mayor_id` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sections_term_code` (`term_id`,`code`),
  KEY `idx_sections_adviser` (`adviser_id`),
  KEY `idx_sections_mayor` (`mayor_id`),
  KEY `fk_sections_pe` (`pre_elective_id`),
  CONSTRAINT `fk_sections_adviser` FOREIGN KEY (`adviser_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sections_mayor` FOREIGN KEY (`mayor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sections_pe` FOREIGN KEY (`pre_elective_id`) REFERENCES `pre_electives` (`id`),
  CONSTRAINT `fk_sections_term` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`),
  CONSTRAINT `chk_sections_year` CHECK (`year_level` between 1 and 4),
  CONSTRAINT `chk_sections_letter` CHECK (`letter` regexp '^[A-Z]$'),
  CONSTRAINT `chk_sections_pe` CHECK (`year_level` <= 2 and `pre_elective_id` is null or `year_level` >= 3 and `pre_elective_id` is not null)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sections`
--

LOCK TABLES `sections` WRITE;
/*!40000 ALTER TABLE `sections` DISABLE KEYS */;
INSERT INTO `sections` VALUES
(1,1,1,NULL,'X','IT1X',3,6,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(2,1,1,NULL,'Y','IT1Y',3,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(3,1,3,1,'X','ITBAN3X',3,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `sections` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `settings`
--

DROP TABLE IF EXISTS `settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `settings` (
  `setting_key` varchar(64) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`),
  KEY `fk_settings_user` (`updated_by`),
  CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `settings`
--

LOCK TABLES `settings` WRITE;
/*!40000 ALTER TABLE `settings` DISABLE KEYS */;
INSERT INTO `settings` VALUES
('api_rate_limit_per_minute','120','Requests per minute per user / API key / IP',NULL,'2026-12-06 14:10:05'),
('booking_approval_required','1','Do defense / special class / org activity bookings wait for the Program Head? 1 = yes, 0 = book directly',NULL,'2026-12-06 14:10:05'),
('booking_approval_types','SPECIAL,DEFENSE,ORG','Reservation types that wait for the Program Head',NULL,'2026-12-06 14:10:05'),
('booking_max_minutes','300','Longest single booking, in minutes',NULL,'2026-12-06 14:10:05'),
('booking_min_lead_minutes','30','A booking must be made at least this many minutes ahead',NULL,'2026-12-06 14:10:05'),
('default_signup_role','STUDENT','Role given to a brand-new Google login',NULL,'2026-12-06 14:10:05'),
('email_notifications','1','Also send notifications by email (Brevo)? 1 = yes, 0 = in-app only',NULL,'2026-12-06 14:10:05'),
('petition_min_default','15','Petitioners needed before a petition reaches its threshold',NULL,'2026-12-06 14:10:05'),
('qr_late_after_minutes','15','QR scans later than this after the start are marked LATE',NULL,'2026-12-06 14:10:05'),
('schedule_day_end','22:00','Latest time on the 15-minute grid (To)',NULL,'2026-12-06 14:10:05'),
('schedule_day_start','07:00','Earliest time on the 15-minute grid (From)',NULL,'2026-12-06 14:10:05'),
('slot_lock_seconds','90','How long \"[Name] is claiming this room…\" holds a slot',NULL,'2026-12-06 14:10:05'),
('student_id_example','2026-0001','Example shown to students on the profile form',NULL,'2026-12-06 14:10:05'),
('student_id_pattern','^[0-9]{4}-[0-9]{4}$','Regular expression a Student ID must match (no delimiters)',NULL,'2026-12-06 14:10:05');
/*!40000 ALTER TABLE `settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `slot_changes`
--

DROP TABLE IF EXISTS `slot_changes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `slot_changes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `meeting_slot_id` int(10) unsigned NOT NULL,
  `change_date` date NOT NULL,
  `change_type` enum('MOVED','ONLINE') NOT NULL,
  `new_room_id` int(10) unsigned DEFAULT NULL COMMENT 'MOVED only',
  `new_room_other` varchar(100) DEFAULT NULL COMMENT 'MOVED to a place outside the room list ("Others…")',
  `new_start_time` time DEFAULT NULL COMMENT 'MOVED only; NULL = same time',
  `new_end_time` time DEFAULT NULL,
  `meet_link` varchar(255) DEFAULT NULL COMMENT 'ONLINE only, e.g. https://meet.google.com/abc-defg-hij',
  `reason` varchar(255) DEFAULT NULL,
  `attendance_session_id` int(10) unsigned DEFAULT NULL COMMENT 'Set when the change came from the attendance "room used"',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_slot_changes` (`meeting_slot_id`,`change_date`),
  KEY `idx_slot_changes_room_date` (`new_room_id`,`change_date`),
  KEY `fk_slot_changes_creator` (`created_by`),
  KEY `fk_slot_changes_session` (`attendance_session_id`),
  CONSTRAINT `fk_slot_changes_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_slot_changes_room` FOREIGN KEY (`new_room_id`) REFERENCES `rooms` (`id`),
  CONSTRAINT `fk_slot_changes_session` FOREIGN KEY (`attendance_session_id`) REFERENCES `attendance_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_slot_changes_slot` FOREIGN KEY (`meeting_slot_id`) REFERENCES `meeting_slots` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `slot_changes`
--

LOCK TABLES `slot_changes` WRITE;
/*!40000 ALTER TABLE `slot_changes` DISABLE KEYS */;
/*!40000 ALTER TABLE `slot_changes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `slot_locks`
--

DROP TABLE IF EXISTS `slot_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `slot_locks` (
  `lock_key` varchar(64) NOT NULL COMMENT 'room:3:2026-12-07 or offering:5',
  `action` enum('RESERVE','OVERWRITE','QUEUE','CLAIM') NOT NULL,
  `locked_by` int(10) unsigned NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`lock_key`),
  KEY `idx_slot_locks_expiry` (`expires_at`),
  KEY `fk_slot_locks_user` (`locked_by`),
  CONSTRAINT `fk_slot_locks_user` FOREIGN KEY (`locked_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `slot_locks`
--

LOCK TABLES `slot_locks` WRITE;
/*!40000 ALTER TABLE `slot_locks` DISABLE KEYS */;
/*!40000 ALTER TABLE `slot_locks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `slot_releases`
--

DROP TABLE IF EXISTS `slot_releases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `slot_releases` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `meeting_slot_id` int(10) unsigned NOT NULL,
  `release_date` date NOT NULL,
  `reason` varchar(255) DEFAULT NULL COMMENT 'Never shown to students',
  `released_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_slot_releases` (`meeting_slot_id`,`release_date`),
  KEY `idx_slot_releases_date` (`release_date`),
  KEY `fk_slot_releases_user` (`released_by`),
  CONSTRAINT `fk_slot_releases_slot` FOREIGN KEY (`meeting_slot_id`) REFERENCES `meeting_slots` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_slot_releases_user` FOREIGN KEY (`released_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `slot_releases`
--

LOCK TABLES `slot_releases` WRITE;
/*!40000 ALTER TABLE `slot_releases` DISABLE KEYS */;
/*!40000 ALTER TABLE `slot_releases` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_profiles`
--

DROP TABLE IF EXISTS `student_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_profiles` (
  `user_id` int(10) unsigned NOT NULL,
  `student_id` varchar(30) NOT NULL,
  `year_level` tinyint(3) unsigned NOT NULL,
  `pre_elective_id` int(10) unsigned DEFAULT NULL,
  `student_type` enum('REGULAR','IRREGULAR') NOT NULL DEFAULT 'REGULAR',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_student_profiles_sid` (`student_id`),
  KEY `idx_student_profiles_pe` (`pre_elective_id`),
  CONSTRAINT `fk_student_profiles_pe` FOREIGN KEY (`pre_elective_id`) REFERENCES `pre_electives` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_student_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_student_year` CHECK (`year_level` between 1 and 4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_profiles`
--

LOCK TABLES `student_profiles` WRITE;
/*!40000 ALTER TABLE `student_profiles` DISABLE KEYS */;
INSERT INTO `student_profiles` VALUES
(6,'2026-0001',1,NULL,'REGULAR','2026-12-06 14:10:05','2026-12-06 14:10:05'),
(7,'2026-0002',1,NULL,'REGULAR','2026-12-06 14:10:05','2026-12-06 14:10:05'),
(8,'2025-0003',2,NULL,'IRREGULAR','2026-12-06 14:10:05','2026-12-06 14:10:05'),
(9,'2024-0004',3,1,'REGULAR','2026-12-06 14:10:05','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `student_profiles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `subjects`
--

DROP TABLE IF EXISTS `subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `subjects` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `subject_no` varchar(12) DEFAULT NULL COMMENT 'System tracing number, e.g. SUBJ-0001',
  `code` varchar(20) NOT NULL COMMENT 'e.g. IT 101',
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `subject_type` enum('LECTURE','LABORATORY','LEC_LAB') NOT NULL DEFAULT 'LECTURE',
  `units` decimal(3,1) NOT NULL DEFAULT 3.0,
  `lecture_hours` decimal(3,1) NOT NULL DEFAULT 0.0,
  `lab_hours` decimal(3,1) NOT NULL DEFAULT 0.0,
  `year_level` tinyint(3) unsigned DEFAULT NULL,
  `semester` enum('FIRST','SECOND','SUMMER') DEFAULT NULL,
  `pre_elective_id` int(10) unsigned DEFAULT NULL COMMENT 'Set only for track-specific subjects',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `deleted_at` datetime DEFAULT NULL COMMENT 'Set = hidden (soft delete)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subjects_code` (`code`),
  UNIQUE KEY `uq_subjects_subject_no` (`subject_no`),
  KEY `fk_subjects_pe` (`pre_elective_id`),
  CONSTRAINT `fk_subjects_pe` FOREIGN KEY (`pre_elective_id`) REFERENCES `pre_electives` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_subjects_units` CHECK (`units` >= 0 and `units` <= 10)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `subjects`
--

LOCK TABLES `subjects` WRITE;
/*!40000 ALTER TABLE `subjects` DISABLE KEYS */;
INSERT INTO `subjects` VALUES
(1,'SUBJ-0001','IT 101','Introduction to Computing','Placeholder description','LEC_LAB',3.0,2.0,3.0,1,'FIRST',NULL,1,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(2,'SUBJ-0002','IT 102','Computer Programming 1','Placeholder description','LEC_LAB',3.0,2.0,3.0,1,'FIRST',NULL,1,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(3,'SUBJ-0003','IT 103','Discrete Mathematics','Placeholder description','LECTURE',3.0,3.0,0.0,1,'FIRST',NULL,1,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(4,'SUBJ-0004','IT 301','Sample Track Subject (BAN)','Placeholder description','LEC_LAB',3.0,2.0,3.0,3,'FIRST',1,1,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `subjects` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `terms`
--

DROP TABLE IF EXISTS `terms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `terms` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `school_year` char(9) NOT NULL COMMENT 'Format YYYY-YYYY, e.g. 2026-2027',
  `semester` enum('FIRST','SECOND','SUMMER') NOT NULL,
  `label` varchar(60) DEFAULT NULL COMMENT 'Display text, e.g. "1st Sem 2026-2027"',
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `active_marker` tinyint(4) GENERATED ALWAYS AS (if(`is_active` = 1,1,NULL)) STORED,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_terms_year_sem` (`school_year`,`semester`),
  UNIQUE KEY `uq_terms_one_active` (`active_marker`),
  CONSTRAINT `chk_terms_dates` CHECK (`end_date` > `start_date`),
  CONSTRAINT `chk_terms_year` CHECK (`school_year` regexp '^[0-9]{4}-[0-9]{4}$')
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `terms`
--

LOCK TABLES `terms` WRITE;
/*!40000 ALTER TABLE `terms` DISABLE KEYS */;
INSERT INTO `terms` VALUES
(1,'2026-2027','FIRST','1st Sem 2026-2027','2026-08-10','2026-12-18',1,1,'2026-12-06 14:10:05','2026-12-06 14:10:05'),
(2,'2026-2027','SECOND','2nd Sem 2026-2027','2027-01-11','2027-05-28',0,NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05');
/*!40000 ALTER TABLE `terms` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_roles`
--

DROP TABLE IF EXISTS `user_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_roles` (
  `user_id` int(10) unsigned NOT NULL,
  `role_id` tinyint(3) unsigned NOT NULL,
  `assigned_by` int(10) unsigned DEFAULT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`role_id`),
  KEY `idx_user_roles_role` (`role_id`),
  KEY `fk_user_roles_assigner` (`assigned_by`),
  CONSTRAINT `fk_user_roles_assigner` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_user_roles_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_user_roles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_roles`
--

LOCK TABLES `user_roles` WRITE;
/*!40000 ALTER TABLE `user_roles` DISABLE KEYS */;
INSERT INTO `user_roles` VALUES
(1,6,NULL,'2026-12-06 14:10:05'),
(2,3,1,'2026-12-06 14:10:05'),
(2,5,1,'2026-12-06 14:10:05'),
(3,3,1,'2026-12-06 14:10:05'),
(3,4,1,'2026-12-06 14:10:05'),
(4,3,1,'2026-12-06 14:10:05'),
(5,3,1,'2026-12-06 14:10:05'),
(6,1,1,'2026-12-06 14:10:05'),
(6,2,1,'2026-12-06 14:10:05'),
(7,1,1,'2026-12-06 14:10:05'),
(8,1,1,'2026-12-06 14:10:05'),
(9,1,1,'2026-12-06 14:10:05');
/*!40000 ALTER TABLE `user_roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `google_sub` varchar(255) DEFAULT NULL COMMENT 'Google account ID ("sub" claim). NULL until first Google login.',
  `email` varchar(255) NOT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `first_name` varchar(100) DEFAULT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `no_middle_name` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = user confirmed they have no middle name',
  `suffix` varchar(10) DEFAULT NULL COMMENT 'Jr., Sr., III, ...',
  `avatar_url` varchar(500) DEFAULT NULL,
  `status` enum('ACTIVE','DISABLED') NOT NULL DEFAULT 'ACTIVE',
  `profile_completed_at` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `qr_token` varchar(64) DEFAULT NULL COMMENT 'Random account QR token (attendance only)',
  `qr_token_rotated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_google_sub` (`google_sub`),
  UNIQUE KEY `uq_users_qr_token` (`qr_token`),
  CONSTRAINT `chk_users_middle` CHECK (`no_middle_name` = 0 or `middle_name` is null)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES
(1,NULL,'admin@school.edu.ph','Admin','System',NULL,1,NULL,NULL,'ACTIVE','2026-12-06 14:10:05',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05',NULL,NULL),
(2,NULL,'programhead@school.edu.ph','Head','Program','Sample',0,NULL,NULL,'ACTIVE','2026-12-06 14:10:05',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05',NULL,NULL),
(3,NULL,'adviser1@school.edu.ph','Adviser','Batch','Sample',0,NULL,NULL,'ACTIVE','2026-12-06 14:10:05',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05',NULL,NULL),
(4,NULL,'faculty1@school.edu.ph','Faculty','One','Sample',0,NULL,NULL,'ACTIVE','2026-12-06 14:10:05',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05',NULL,NULL),
(5,NULL,'faculty2@school.edu.ph','Faculty','Two',NULL,1,'Jr.',NULL,'ACTIVE','2026-12-06 14:10:05',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05',NULL,NULL),
(6,NULL,'mayor1@school.edu.ph','Mayor','Class','Sample',0,NULL,NULL,'ACTIVE','2026-12-06 14:10:05',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05',NULL,NULL),
(7,NULL,'student1@school.edu.ph','Student','One','Sample',0,NULL,NULL,'ACTIVE','2026-12-06 14:10:05',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05',NULL,NULL),
(8,NULL,'student2@school.edu.ph','Student','Two',NULL,1,NULL,NULL,'ACTIVE','2026-12-06 14:10:05',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05',NULL,NULL),
(9,NULL,'student3@school.edu.ph','Student','Three','Sample',0,NULL,NULL,'ACTIVE','2026-12-06 14:10:05',NULL,'2026-12-06 14:10:05','2026-12-06 14:10:05',NULL,NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-06 14:10:06
