Student Enrollment System (PHP + MySQL)
=======================================
Free source code from SourceCodester.

Requirements
- PHP 8.0 or newer with PDO MySQL (XAMPP, Laragon or WAMP)
- MySQL 5.7+ or MariaDB 10.4+

Installation (XAMPP)
1. Copy the "student-enrollment-system" folder to C:\xampp\htdocs\
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Open http://localhost/phpmyadmin, click Import and import database.sql
   (it creates the enrollment_db database with sample students, subjects and classes).
4. If your MySQL root account has a password, edit config.php.
5. Open http://localhost/student-enrollment-system/

Logins: use the admin / registrar accounts created by database.sql and change their passwords immediately after first login.

Without XAMPP:
   mysql -u root < database.sql
   php -S localhost:8000
   then open http://localhost:8000

The current term in the sample data is 2nd Semester, A.Y. 2026-2027.
Tuition is 520.00 per unit, the miscellaneous fee is 3,800.00 per enrollment,
and the laboratory fee is 1,200.00 per subject that has laboratory units.
Change these on the Settings page (admin only). A student may carry 3 to 26
units, set as MIN_UNITS and MAX_UNITS in config.php.

Features
- Dashboard: students, enrollments this term and today, seats taken,
  enrolled students by program and year, classes that are almost full
- Student records: add, edit, search, automatic student numbers (2026-00017)
- Enrollment: recommended subjects for the student's program and year,
  or every offering; the server rejects schedule conflicts, duplicate
  subjects, over/under-load and full classes
- Study load: add or drop a subject, cancel an enrollment, assessment of fees
- Printable Certificate of Registration (COR) with the fee breakdown
- Class schedule: add and edit offerings, room-conflict check, class lists
- Subjects (curriculum) with lecture and laboratory units
- Settings: current term and fees (administrator only)
- CSV export for enrollments and class lists
- Security: password_hash login, PDO prepared statements, CSRF tokens,
  output escaping, SELECT ... FOR UPDATE so two registrars cannot take
  the last seat twice, CSV formula-injection protection

Tests
   php tests/logic_test.php                      (schedule, load rules and fees, no database needed)
   python3 tests/test_app.py http://localhost:8000   (import a fresh database.sql first)
