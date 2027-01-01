<?php
// ---- Database settings (edit for your XAMPP / hosting account) ----
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'enrollment_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

define('SITE_NAME', 'كلية  التربية النوعية جامعة المنيا ');
define('MAX_UNITS', 26);   // maximum units a student can carry in one term
define('MIN_UNITS', 3);    // smallest allowed load
define('CURRENCY', 'جنية');
date_default_timezone_set('Asia/Manila');

require __DIR__ . '/includes/functions.php';
