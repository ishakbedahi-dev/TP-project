-- ============================================================================
-- DSS: Decision Support System for University Specialization Selection
-- Database Schema (MySQL / MariaDB for XAMPP)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `dss_specialization`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `dss_specialization`;

SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Users (Authentication & Role-Based Access Control)
--    No public registration; Admin initializes first account via setup script
--    and creates student accounts through the Admin panel.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'student') NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Students (Linked 1-to-1 with a user account of role 'student')
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `students` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `student_code` VARCHAR(30) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `academic_year` VARCHAR(50) NOT NULL,
  `department` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_students_user_id` (`user_id`),
  UNIQUE KEY `uq_students_code` (`student_code`),
  KEY `idx_students_department` (`department`),
  KEY `idx_students_year` (`academic_year`),
  CONSTRAINT `fk_students_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Academic Subjects (University modules / courses)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subjects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(20) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `coefficient` DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  `category` VARCHAR(60) NOT NULL DEFAULT 'General',
  `description` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subjects_code` (`code`),
  KEY `idx_subjects_category` (`category`),
  CONSTRAINT `chk_subjects_coefficient` CHECK (`coefficient` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Student Grades (0.00 to 20.00 university grading scale)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `grades` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `score` DECIMAL(5,2) NOT NULL,
  `semester` VARCHAR(20) NOT NULL DEFAULT 'S1',
  `academic_year` VARCHAR(20) NOT NULL DEFAULT '2025-2026',
  `remarks` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_grades_student_subject_term` (`student_id`, `subject_id`, `semester`, `academic_year`),
  KEY `idx_grades_student` (`student_id`),
  KEY `idx_grades_subject` (`subject_id`),
  CONSTRAINT `fk_grades_student`
    FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_grades_subject`
    FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_grades_score` CHECK (`score` >= 0 AND `score` <= 20)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. University Specializations (Decision Alternatives)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `specializations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(20) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT NOT NULL,
  `department` VARCHAR(100) NOT NULL,
  `min_gpa` DECIMAL(4,2) NOT NULL DEFAULT 10.00,
  `required_background` VARCHAR(255) NULL,
  `career_prospects` TEXT NULL,
  `is_available` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_specializations_code` (`code`),
  KEY `idx_specializations_available` (`is_available`),
  CONSTRAINT `chk_specializations_min_gpa` CHECK (`min_gpa` >= 0 AND `min_gpa` <= 20)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Evaluation Criteria (Benefit = Maximize, Cost = Minimize)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `criteria` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `description` TEXT NULL,
  `type` ENUM('benefit', 'cost') NOT NULL DEFAULT 'benefit',
  `weight` DECIMAL(6,4) NOT NULL,
  `linked_category` VARCHAR(60) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_criteria_name` (`name`),
  CONSTRAINT `chk_criteria_weight` CHECK (`weight` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Specialization Evaluations (Baseline matrix: 1 to 10 scale)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `specialization_evaluations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `specialization_id` INT UNSIGNED NOT NULL,
  `criterion_id` INT UNSIGNED NOT NULL,
  `score` DECIMAL(5,2) NOT NULL,
  `notes` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_spec_eval_pair` (`specialization_id`, `criterion_id`),
  KEY `idx_spec_eval_criterion` (`criterion_id`),
  CONSTRAINT `fk_spec_eval_specialization`
    FOREIGN KEY (`specialization_id`) REFERENCES `specializations` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_spec_eval_criterion`
    FOREIGN KEY (`criterion_id`) REFERENCES `criteria` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_spec_eval_score` CHECK (`score` >= 1 AND `score` <= 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Student-Specific Criterion Overrides (Optional per-student WSM scores)
--    Used by Admin when a student has specific scores (e.g., Personal Interest
--    or Competency Alignment) that differ from the baseline evaluation matrix.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `student_evaluations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `specialization_id` INT UNSIGNED NOT NULL,
  `criterion_id` INT UNSIGNED NOT NULL,
  `score` DECIMAL(5,2) NOT NULL,
  `notes` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_eval_triple` (`student_id`, `specialization_id`, `criterion_id`),
  KEY `idx_student_eval_spec` (`specialization_id`),
  KEY `idx_student_eval_crit` (`criterion_id`),
  CONSTRAINT `fk_student_eval_student`
    FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_student_eval_spec`
    FOREIGN KEY (`specialization_id`) REFERENCES `specializations` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_student_eval_crit`
    FOREIGN KEY (`criterion_id`) REFERENCES `criteria` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_student_eval_score` CHECK (`score` >= 1 AND `score` <= 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. DSS Results (Persisted WSM scores, rankings, tie flags & explanations)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `dss_results` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `specialization_id` INT UNSIGNED NOT NULL,
  `final_score` DECIMAL(8,6) NOT NULL,
  `rank_position` INT UNSIGNED NOT NULL,
  `is_tied` TINYINT(1) NOT NULL DEFAULT 0,
  `is_recommended` TINYINT(1) NOT NULL DEFAULT 0,
  `meets_min_gpa` TINYINT(1) NOT NULL DEFAULT 1,
  `student_gpa` DECIMAL(5,2) NULL,
  `breakdown_json` LONGTEXT NULL,
  `explanation` TEXT NULL,
  `calculated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dss_results_student_spec` (`student_id`, `specialization_id`),
  KEY `idx_dss_results_student_rank` (`student_id`, `rank_position`),
  CONSTRAINT `fk_dss_results_student`
    FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_dss_results_specialization`
    FOREIGN KEY (`specialization_id`) REFERENCES `specializations` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
