-- =================================================================
-- Migration: 3 New Features
-- 1. Prerequisites & Student Grades
-- 2. Auto-schedule generation support
-- 3. Notification settings & log
-- Run: mysql -u root enrollment_db < migration_features.sql
-- Or import via phpMyAdmin
-- =================================================================

USE enrollment_db;

-- ─────────────────────────────────────────────────
-- Feature 1: Prerequisites (المتطلبات السابقة)
-- ─────────────────────────────────────────────────

-- Links a subject to its prerequisite subject(s)
CREATE TABLE IF NOT EXISTS prerequisites (
  id INT AUTO_INCREMENT PRIMARY KEY,
  subject_id INT NOT NULL,                     -- المادة التي لها متطلب سابق
  prerequisite_id INT NOT NULL,                -- المتطلب السابق نفسه
  UNIQUE KEY uq_prereq (subject_id, prerequisite_id),
  FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
  FOREIGN KEY (prerequisite_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Student grades per subject per term (درجات الطلاب)
CREATE TABLE IF NOT EXISTS student_grades (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  subject_id INT NOT NULL,
  term_id INT NOT NULL,
  grade DECIMAL(5,2) NULL,                     -- e.g. 1.0, 1.25, 2.0 ... 5.0 (or percentage)
  status ENUM('passed','failed','in_progress','incomplete') NOT NULL DEFAULT 'in_progress',
  graded_at DATETIME NULL,
  UNIQUE KEY uq_student_subject_term (student_id, subject_id, term_id),
  FOREIGN KEY (student_id) REFERENCES students(id),
  FOREIGN KEY (subject_id) REFERENCES subjects(id),
  FOREIGN KEY (term_id) REFERENCES terms(id)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────────
-- Feature 3: Notification settings & log (الإشعارات)
-- ─────────────────────────────────────────────────

-- Global notification settings (email/SMS provider keys)
CREATE TABLE IF NOT EXISTS notification_settings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  setting_key VARCHAR(60) NOT NULL UNIQUE,
  setting_value TEXT NOT NULL DEFAULT ''
) ENGINE=InnoDB;

-- Default settings (safe sandbox mode)
INSERT IGNORE INTO notification_settings (setting_key, setting_value) VALUES
('notification_enabled', '1'),
('notification_channel', 'email'),            -- email | sms | both
('smtp_host', ''),
('smtp_port', '587'),
('smtp_user', ''),
('smtp_pass', ''),
('smtp_from_email', 'noreply@university.edu'),
('smtp_from_name', 'نظام التسجيل'),
('smtp_encryption', 'tls'),                   -- tls | ssl | none
('sms_provider', 'twilio'),                   -- twilio
('sms_account_sid', ''),
('sms_auth_token', ''),
('sms_from_number', ''),
('sandbox_mode', '1');                         -- 1 = log only, don't actually send

-- Log of sent (or attempted) notifications
CREATE TABLE IF NOT EXISTS notification_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  enrollment_id INT NOT NULL,
  student_id INT NOT NULL,
  channel ENUM('email','sms') NOT NULL,
  recipient VARCHAR(150) NOT NULL,             -- email address or phone number
  subject_line VARCHAR(255) NOT NULL DEFAULT '',
  body TEXT NOT NULL,
  status ENUM('sent','failed','sandbox') NOT NULL DEFAULT 'sandbox',
  error_message TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (enrollment_id) REFERENCES enrollments(id),
  FOREIGN KEY (student_id) REFERENCES students(id)
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────────
-- Sample prerequisite data (IT 102 requires IT 100, etc.)
-- ─────────────────────────────────────────────────

-- IT 102 (Computer Programming 2) requires IT 100 (Computer Programming 1)
INSERT IGNORE INTO prerequisites (subject_id, prerequisite_id)
SELECT s1.id, s2.id FROM subjects s1, subjects s2
WHERE s1.code = 'IT 102' AND s2.code = 'IT 100';

-- IT 201 (Data Structures) requires IT 102 (Computer Programming 2)
INSERT IGNORE INTO prerequisites (subject_id, prerequisite_id)
SELECT s1.id, s2.id FROM subjects s1, subjects s2
WHERE s1.code = 'IT 201' AND s2.code = 'IT 102';

-- IT 202 (Information Management) requires IT 101 (Introduction to Computing)
INSERT IGNORE INTO prerequisites (subject_id, prerequisite_id)
SELECT s1.id, s2.id FROM subjects s1, subjects s2
WHERE s1.code = 'IT 202' AND s2.code = 'IT 101';

-- CS 102 requires IT 100 (shared programming base)
INSERT IGNORE INTO prerequisites (subject_id, prerequisite_id)
SELECT s1.id, s2.id FROM subjects s1, subjects s2
WHERE s1.code = 'CS 102' AND s2.code = 'IT 100';

-- Sample grades: students 1-4 passed 1st semester subjects (so they can enroll in 2nd semester)
-- Student 1 (Juan Dela Cruz) passed IT 100, IT 101, GE 101
INSERT IGNORE INTO student_grades (student_id, subject_id, term_id, grade, status, graded_at)
SELECT 1, s.id, 1, 1.50, 'passed', '2026-10-30 00:00:00'
FROM subjects s WHERE s.code IN ('IT 100', 'IT 101', 'GE 101');

-- Student 2 (Angelica Reyes) passed IT 100 & IT 101
INSERT IGNORE INTO student_grades (student_id, subject_id, term_id, grade, status, graded_at)
SELECT 2, s.id, 1, 1.75, 'passed', '2026-10-30 00:00:00'
FROM subjects s WHERE s.code IN ('IT 100', 'IT 101', 'GE 101');

-- Student 3 (Mark Anthony Bautista) FAILED IT 100 (to test prerequisite blocking)
INSERT IGNORE INTO student_grades (student_id, subject_id, term_id, grade, status, graded_at)
SELECT 3, s.id, 1, 5.00, 'failed', '2026-10-30 00:00:00'
FROM subjects s WHERE s.code = 'IT 100';

INSERT IGNORE INTO student_grades (student_id, subject_id, term_id, grade, status, graded_at)
SELECT 3, s.id, 1, 2.00, 'passed', '2026-10-30 00:00:00'
FROM subjects s WHERE s.code IN ('IT 101', 'GE 101');

-- Students 11-15 (year 2) passed all year 1 subjects
INSERT IGNORE INTO student_grades (student_id, subject_id, term_id, grade, status, graded_at)
SELECT 11, s.id, 1, 1.50, 'passed', '2025-10-30 00:00:00'
FROM subjects s WHERE s.code IN ('IT 100', 'IT 101', 'GE 101', 'IT 102', 'IT 103', 'IT 104', 'GE 104', 'GE 105', 'PE 102', 'NSTP 2');
