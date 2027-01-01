-- Student Enrollment System - database
-- Import in phpMyAdmin or run: mysql -u root < database.sql
DROP DATABASE IF EXISTS enrollment_db;
CREATE DATABASE enrollment_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE enrollment_db;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  role ENUM('admin','registrar') NOT NULL DEFAULT 'registrar'
) ENGINE=InnoDB;

CREATE TABLE programs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE terms (
  id INT AUTO_INCREMENT PRIMARY KEY,
  school_year VARCHAR(9) NOT NULL,          -- e.g. 2026-2027
  semester ENUM('1st Semester','2nd Semester','Summer') NOT NULL,
  is_current TINYINT(1) NOT NULL DEFAULT 0,
  tuition_per_unit DECIMAL(10,2) NOT NULL DEFAULT 0,
  misc_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  lab_fee DECIMAL(10,2) NOT NULL DEFAULT 0,  -- per subject with laboratory units
  UNIQUE KEY uq_term (school_year, semester)
) ENGINE=InnoDB;

CREATE TABLE subjects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  title VARCHAR(150) NOT NULL,
  lec_units TINYINT NOT NULL DEFAULT 3,
  lab_units TINYINT NOT NULL DEFAULT 0,
  program_id INT NULL,                       -- NULL = general education, open to all
  year_level TINYINT NOT NULL,
  semester ENUM('1st Semester','2nd Semester','Summer') NOT NULL,
  FOREIGN KEY (program_id) REFERENCES programs(id)
) ENGINE=InnoDB;

-- A class offering: one section of a subject in a term, with schedule and room
CREATE TABLE offerings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  term_id INT NOT NULL,
  subject_id INT NOT NULL,
  section VARCHAR(60) NOT NULL,
  days VARCHAR(100) NOT NULL,                -- الاحد، الاثنين، الثلاثاء، الاربعاء، الخميس
  time_start TIME NOT NULL,
  time_end TIME NOT NULL,
  room VARCHAR(30) NOT NULL,
  instructor VARCHAR(100) NOT NULL DEFAULT 'TBA',
  capacity SMALLINT NOT NULL DEFAULT 40,
  UNIQUE KEY uq_offering (term_id, subject_id, section),
  FOREIGN KEY (term_id) REFERENCES terms(id),
  FOREIGN KEY (subject_id) REFERENCES subjects(id)
) ENGINE=InnoDB;

CREATE TABLE students (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_no VARCHAR(20) NOT NULL UNIQUE,
  last_name VARCHAR(60) NOT NULL,
  first_name VARCHAR(60) NOT NULL,
  middle_name VARCHAR(60) NOT NULL DEFAULT '',
  gender ENUM('Male','Female') NOT NULL,
  birthdate DATE NOT NULL,
  program_id INT NOT NULL,
  year_level TINYINT NOT NULL DEFAULT 1,
  email VARCHAR(120) NOT NULL DEFAULT '',
  contact_no VARCHAR(20) NOT NULL DEFAULT '',
  address VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (program_id) REFERENCES programs(id)
) ENGINE=InnoDB;

CREATE TABLE enrollments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  term_id INT NOT NULL,
  year_level TINYINT NOT NULL,
  status ENUM('enrolled','cancelled') NOT NULL DEFAULT 'enrolled',
  enrolled_at DATETIME NOT NULL,
  enrolled_by INT NOT NULL,
  UNIQUE KEY uq_student_term (student_id, term_id),   -- one enrollment per student per term
  FOREIGN KEY (student_id) REFERENCES students(id),
  FOREIGN KEY (term_id) REFERENCES terms(id),
  FOREIGN KEY (enrolled_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE enrollment_subjects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  enrollment_id INT NOT NULL,
  offering_id INT NOT NULL,
  UNIQUE KEY uq_enrollment_offering (enrollment_id, offering_id),
  FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
  FOREIGN KEY (offering_id) REFERENCES offerings(id)
) ENGINE=InnoDB;

CREATE TABLE prerequisites (
  id INT AUTO_INCREMENT PRIMARY KEY,
  subject_id INT NOT NULL,
  prerequisite_id INT NOT NULL,
  UNIQUE KEY uq_prereq (subject_id, prerequisite_id),
  FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
  FOREIGN KEY (prerequisite_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE student_grades (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  subject_id INT NOT NULL,
  status ENUM('passed','failed','incomplete') NOT NULL DEFAULT 'passed',
  UNIQUE KEY uq_student_subject (student_id, subject_id),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notification_settings (
  setting_key VARCHAR(60) PRIMARY KEY,
  setting_value TEXT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE notification_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  enrollment_id INT NOT NULL,
  student_id INT NOT NULL,
  channel ENUM('email','sms') NOT NULL,
  recipient VARCHAR(150) NOT NULL,
  subject_line VARCHAR(255) NOT NULL DEFAULT '',
  body TEXT NOT NULL,
  status ENUM('sent','sandbox','failed') NOT NULL,
  error_message TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Default admin/registrar accounts are seeded below; change their passwords immediately after first login.
INSERT INTO users (username, password_hash, full_name, role) VALUES
('admin', '$2y$12$fWQvWu226nMgVap2gvEO/./F0BXoR6/7Dw3NiyMWbYYpOh9h1qT8u', 'System Administrator', 'admin'),
('registrar', '$2y$12$Z8RjnVwL.WG1iH1GM5oeoesOST4xAmL253Nnc1NwPRkpVVdnuUg3e', 'Maria Santos', 'registrar');

INSERT INTO programs (code, name) VALUES
('تكنولوجيا التعليم', 'برنامج تكنولوجيا التعليم'),
('حاسب الي', 'برنامج حاسب الي'),
('الاعلام التربوي', 'برنامج الاعلام التربوي'),
('التربية الموسيقية', 'برنامج التربية الموسيقية'),
('الاقتصاد المنزلي', 'برنامج الاقتصاد المنزلي');

INSERT INTO terms (school_year, semester, is_current, tuition_per_unit, misc_fee, lab_fee) VALUES
('2026-2027', '1st Semester', 0, 520.00, 3800.00, 1200.00),
('2026-2027', '2nd Semester', 1, 520.00, 3800.00, 1200.00);

INSERT INTO subjects (code, title, lec_units, lab_units, program_id, year_level, semester) VALUES
('GE 101', 'اساسيات البرمجة', 3, 0, NULL, 1, '1st Semester'),
('IT 101', 'Introduction to Computing', 2, 1, 1, 1, '1st Semester'),
('IT 100', 'Computer Programming 1', 2, 1, 1, 1, '1st Semester'),
('GE 104', 'Mathematics in the Modern World', 3, 0, NULL, 1, '2nd Semester'),
('GE 105', 'Purposive Communication', 3, 0, NULL, 1, '2nd Semester'),
('PE 102', 'Rhythmic Activities', 2, 0, NULL, 1, '2nd Semester'),
('NSTP 2', 'National Service Training Program 2', 3, 0, NULL, 1, '2nd Semester'),
('IT 102', 'Computer Programming 2', 2, 1, 1, 1, '2nd Semester'),
('IT 103', 'Discrete Mathematics', 3, 0, 1, 1, '2nd Semester'),
('IT 104', 'Introduction to Human Computer Interaction', 2, 1, 1, 1, '2nd Semester'),
('CS 102', 'Computer Programming 2 (Java)', 2, 1, 2, 1, '2nd Semester'),
('CS 103', 'Discrete Structures 1', 3, 0, 2, 1, '2nd Semester'),
('BA 102', 'Basic Microeconomics', 3, 0, 3, 1, '2nd Semester'),
('BA 103', 'Business Law (Obligations and Contracts)', 3, 0, 3, 1, '2nd Semester'),
('BA 104', 'Human Resource Management', 3, 0, 3, 1, '2nd Semester'),
('GE 106', 'Readings in Philippine History', 3, 0, NULL, 2, '2nd Semester'),
('PE 104', 'Team Sports', 2, 0, NULL, 2, '2nd Semester'),
('IT 201', 'Data Structures and Algorithms', 2, 1, 1, 2, '2nd Semester'),
('IT 202', 'Information Management', 2, 1, 1, 2, '2nd Semester'),
('IT 203', 'Networking 1', 2, 1, 1, 2, '2nd Semester'),
('IT 204', 'Quantitative Methods', 3, 0, 1, 2, '2nd Semester');

-- Class offerings for the current term (2nd Semester 2026-2027)
INSERT INTO offerings (term_id, subject_id, section, days, time_start, time_end, room, instructor, capacity) VALUES
(2, 8, 'شعبة اخصائي تكنولوجيا التعليم', 'الاحد، الثلاثاء', '08:00:00', '09:30:00', 'CL-1', 'Engr. Ramon Cruz', 40),
(2, 9, 'شعبة اخصائي تكنولوجيا التعليم', 'الاحد، الثلاثاء', '09:30:00', '11:00:00', 'RM 204', 'Prof. Liza Gomez', 40),
(2, 10, 'شعبة اخصائي تكنولوجيا التعليم', 'الاثنين، الاربعاء', '08:00:00', '09:30:00', 'CL-2', 'Prof. Mark Uy', 40),
(2, 4, 'شعبة اخصائي تكنولوجيا التعليم', 'الاثنين، الاربعاء', '09:30:00', '11:00:00', 'RM 101', 'Prof. Ana Reyes', 40),
(2, 5, 'شعبة اخصائي تكنولوجيا التعليم', 'الخميس', '08:00:00', '11:00:00', 'RM 102', 'Prof. Joy Dizon', 40),
(2, 6, 'شعبة اخصائي تكنولوجيا التعليم', 'الاحد', '08:00:00', '10:00:00', 'GYM', 'Coach Ben Lim', 45),
(2, 7, 'شعبة اخصائي تكنولوجيا التعليم', 'الاحد', '10:00:00', '13:00:00', 'RM 101', 'Mr. Paolo Garcia', 45),
(2, 8, 'شعبة معلم حاسب الي', 'الاحد، الثلاثاء', '13:00:00', '14:30:00', 'CL-1', 'Engr. Ramon Cruz', 40),
(2, 9, 'شعبة معلم حاسب الي', 'الاحد، الثلاثاء', '14:30:00', '16:00:00', 'RM 204', 'Prof. Liza Gomez', 40),
(2, 10, 'شعبة معلم حاسب الي', 'الاثنين، الاربعاء', '13:00:00', '14:30:00', 'CL-2', 'Prof. Mark Uy', 40),
(2, 4, 'شعبة معلم حاسب الي', 'الاثنين، الاربعاء', '14:30:00', '16:00:00', 'RM 101', 'Prof. Ana Reyes', 40),
(2, 5, 'شعبة معلم حاسب الي', 'الخميس', '13:00:00', '16:00:00', 'RM 102', 'Prof. Joy Dizon', 40),
(2, 11, 'شعبة معلم حاسب الي', 'الاحد، الثلاثاء', '08:00:00', '09:30:00', 'CL-3', 'Prof. Noel Tan', 35),
(2, 12, 'شعبة معلم حاسب الي', 'الاحد، الثلاثاء', '09:30:00', '11:00:00', 'RM 205', 'Prof. Liza Gomez', 35),
(2, 4, 'شعبة صحافة', 'الاثنين، الاربعاء', '08:00:00', '09:30:00', 'RM 103', 'Prof. Ana Reyes', 35),
(2, 5, 'شعبة مسرح', 'الاثنين، الاربعاء', '09:30:00', '11:00:00', 'RM 104', 'Prof. Joy Dizon', 35),
(2, 6, 'شعبة معلم حاسب الي', 'الخميس', '13:00:00', '15:00:00', 'GYM', 'Coach Ben Lim', 45),
(2, 13, 'شعبة صحافة', 'الاحد، الثلاثاء', '08:00:00', '09:30:00', 'RM 301', 'Prof. Carla Ramos', 45),
(2, 14, 'شعبة اذاعة', 'الاحد، الثلاثاء', '09:30:00', '11:00:00', 'RM 301', 'Atty. Jose Flores', 45),
(2, 15, 'شعبة مسرح', 'الاثنين، الاربعاء', '08:00:00', '09:30:00', 'RM 302', 'Prof. Carla Ramos', 45),
(2, 4, 'شعبة اذاعة', 'الاثنين، الاربعاء', '13:00:00', '14:30:00', 'RM 103', 'Prof. Ana Reyes', 45),
(2, 18, 'شعبة اخصائي تكنولوجيا التعليم', 'الاحد، الثلاثاء', '08:00:00', '09:30:00', 'CL-4', 'Engr. Ramon Cruz', 40),
(2, 19, 'شعبة اخصائي تكنولوجيا التعليم', 'الاحد، الثلاثاء', '10:00:00', '11:30:00', 'CL-2', 'Prof. Mark Uy', 40),
(2, 20, 'شعبة اخصائي تكنولوجيا التعليم', 'الاثنين، الاربعاء', '08:00:00', '09:30:00', 'NET LAB', 'Engr. Dennis Ocampo', 6),
(2, 21, 'شعبة اخصائي تكنولوجيا التعليم', 'الاثنين، الاربعاء', '10:00:00', '11:30:00', 'RM 205', 'Prof. Liza Gomez', 40),
(2, 16, 'شعبة اخصائي تكنولوجيا التعليم', 'الخميس', '08:00:00', '11:00:00', 'RM 103', 'Prof. Ana Reyes', 40),
(2, 17, 'شعبة اخصائي تكنولوجيا التعليم', 'الاحد', '08:00:00', '10:00:00', 'FIELD', 'Coach Ben Lim', 45);

INSERT INTO students (student_no, last_name, first_name, middle_name, gender, birthdate, program_id, year_level, email, contact_no, address) VALUES
('2026-00001', 'Dela Cruz', 'Juan', 'Santos', 'Male', '2007-03-14', 1, 1, 'juan.delacruz@example.com', '09171234501', 'Brgy. Poblacion, Tarlac City'),
('2026-00002', 'Reyes', 'Angelica', 'Mendoza', 'Female', '2007-07-22', 1, 1, 'angelica.reyes@example.com', '09171234502', 'Brgy. San Roque, Tarlac City'),
('2026-00003', 'Bautista', 'Mark Anthony', 'Villanueva', 'Male', '2006-11-02', 1, 1, 'mark.bautista@example.com', '09171234503', 'Capas, Tarlac'),
('2026-00004', 'Garcia', 'Kristine', 'Lopez', 'Female', '2007-01-30', 1, 1, 'kristine.garcia@example.com', '09171234504', 'Concepcion, Tarlac'),
('2026-00005', 'Mendoza', 'John Paul', 'Aquino', 'Male', '2007-05-18', 1, 1, 'jp.mendoza@example.com', '09171234505', 'Brgy. Matatalaib, Tarlac City'),
('2026-00006', 'Santos', 'Patricia', 'Ramos', 'Female', '2006-09-09', 1, 1, 'patricia.santos@example.com', '09171234506', 'Gerona, Tarlac'),
('2026-00007', 'Torres', 'Miguel', 'Castillo', 'Male', '2007-02-11', 2, 1, 'miguel.torres@example.com', '09171234507', 'Paniqui, Tarlac'),
('2026-00008', 'Navarro', 'Bea', 'Salazar', 'Female', '2007-08-25', 2, 1, 'bea.navarro@example.com', '09171234508', 'Brgy. Maliwalo, Tarlac City'),
('2026-00009', 'Flores', 'Carlo', 'Domingo', 'Male', '2006-12-05', 3, 1, 'carlo.flores@example.com', '09171234509', 'Victoria, Tarlac'),
('2026-00010', 'Aquino', 'Jasmine', 'Pascual', 'Female', '2007-04-17', 3, 1, 'jasmine.aquino@example.com', '09171234510', 'Bamban, Tarlac'),
('2025-00011', 'Villanueva', 'Rafael', 'Cruz', 'Male', '2006-02-28', 1, 2, 'rafael.villanueva@example.com', '09171234511', 'La Paz, Tarlac'),
('2025-00012', 'Castillo', 'Nicole', 'Fernandez', 'Female', '2005-10-12', 1, 2, 'nicole.castillo@example.com', '09171234512', 'Brgy. San Nicolas, Tarlac City'),
('2025-00013', 'Ramos', 'Kevin', 'Manalo', 'Male', '2006-06-06', 1, 2, 'kevin.ramos@example.com', '09171234513', 'Capas, Tarlac'),
('2025-00014', 'Pascual', 'Hannah', 'Gonzales', 'Female', '2006-03-21', 1, 2, 'hannah.pascual@example.com', '09171234514', 'Concepcion, Tarlac'),
('2025-00015', 'Domingo', 'Arvin', 'Soriano', 'Male', '2005-12-19', 1, 2, 'arvin.domingo@example.com', '09171234515', 'Brgy. Cut-Cut, Tarlac City'),
('2026-00016', 'Soriano', 'Lovely', 'Mercado', 'Female', '2007-09-03', 1, 1, 'lovely.soriano@example.com', '09171234516', 'Gerona, Tarlac');

INSERT INTO enrollments (student_id, term_id, year_level, status, enrolled_at, enrolled_by) VALUES
(1, 2, 1, 'enrolled', '2026-11-16 09:12:00', 2),
(2, 2, 1, 'enrolled', '2026-11-16 09:40:00', 2),
(3, 2, 1, 'enrolled', '2026-11-16 10:05:00', 2),
(4, 2, 1, 'enrolled', '2026-11-17 08:31:00', 2),
(7, 2, 1, 'enrolled', '2026-11-17 09:02:00', 2),
(9, 2, 1, 'enrolled', '2026-11-17 10:20:00', 2),
(11, 2, 2, 'enrolled', '2026-11-17 13:15:00', 2),
(12, 2, 2, 'enrolled', '2026-11-17 13:44:00', 2),
(13, 2, 2, 'enrolled', '2026-11-17 14:10:00', 2),
(14, 2, 2, 'enrolled', '2026-11-17 15:02:00', 2),
(15, 2, 2, 'enrolled', '2026-11-17 15:30:00', 2);

INSERT INTO enrollment_subjects (enrollment_id, offering_id) VALUES
(1, 1),
(1, 2),
(1, 3),
(1, 4),
(1, 5),
(1, 6),
(1, 7),
(2, 1),
(2, 2),
(2, 3),
(2, 4),
(2, 5),
(2, 6),
(2, 7),
(3, 8),
(3, 9),
(3, 10),
(3, 11),
(3, 12),
(4, 1),
(4, 2),
(4, 3),
(4, 4),
(4, 5),
(4, 6),
(4, 7),
(5, 13),
(5, 14),
(5, 15),
(5, 16),
(5, 17),
(6, 18),
(6, 19),
(6, 20),
(6, 21),
(7, 22),
(7, 23),
(7, 24),
(7, 25),
(7, 26),
(7, 27),
(8, 22),
(8, 23),
(8, 24),
(8, 25),
(8, 26),
(8, 27),
(9, 22),
(9, 23),
(9, 24),
(9, 25),
(9, 26),
(9, 27),
(10, 22),
(10, 23),
(10, 24),
(10, 25),
(10, 26),
(10, 27),
(11, 22),
(11, 23),
(11, 24),
(11, 25),
(11, 26),
(11, 27);
