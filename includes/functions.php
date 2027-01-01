<?php
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        sync_default_programs($pdo);
        ensure_feature_tables($pdo);
        migrate_offerings_format($pdo);
    }
    return $pdo;
}

/**
 * Ensure optional feature tables exist in existing databases created from base schema.
 */
function ensure_feature_tables(PDO $pdo): void
{
    try {
        $count = (int) $pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE()
               AND table_name IN ('prerequisites', 'student_grades', 'notification_settings', 'notification_log')"
        )->fetchColumn();
        if ($count === 4) {
            return;
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS prerequisites (
                id INT AUTO_INCREMENT PRIMARY KEY,
                subject_id INT NOT NULL,
                prerequisite_id INT NOT NULL,
                UNIQUE KEY uq_prereq (subject_id, prerequisite_id),
                FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
                FOREIGN KEY (prerequisite_id) REFERENCES subjects(id) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS student_grades (
                id INT AUTO_INCREMENT PRIMARY KEY,
                student_id INT NOT NULL,
                subject_id INT NOT NULL,
                status ENUM('passed','failed','incomplete') NOT NULL DEFAULT 'passed',
                UNIQUE KEY uq_student_subject (student_id, subject_id),
                FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
                FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
            ) ENGINE=InnoDB"
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS notification_settings (
                setting_key VARCHAR(60) PRIMARY KEY,
                setting_value TEXT NOT NULL
            ) ENGINE=InnoDB'
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS notification_log (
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
            ) ENGINE=InnoDB"
        );
    } catch (Throwable $e) {
        error_log('ensure_feature_tables error: ' . $e->getMessage());
    }
}

/**
 * One-time safe migration from legacy sample programs (BSIT/BSCS/BSBA)
 * to the 5 college programs without breaking existing foreign keys.
 */
function sync_default_programs(PDO $pdo): void
{
    try {
        $legacy = $pdo->query("SELECT id, code FROM programs WHERE code IN ('BSIT', 'BSCS', 'BSBA')")->fetchAll();
        if (!$legacy) {
            return;
        }
        $renameMap = [
            'BSIT' => ['تكنولوجيا التعليم', 'برنامج تكنولوجيا التعليم'],
            'BSCS' => ['حاسب الي', 'برنامج حاسب الي'],
            'BSBA' => ['الاعلام التربوي', 'برنامج الاعلام التربوي'],
        ];
        $defaults = [
            ['تكنولوجيا التعليم', 'برنامج تكنولوجيا التعليم'],
            ['حاسب الي', 'برنامج حاسب الي'],
            ['الاعلام التربوي', 'برنامج الاعلام التربوي'],
            ['التربية الموسيقية', 'برنامج التربية الموسيقية'],
            ['الاقتصاد المنزلي', 'برنامج الاقتصاد المنزلي'],
        ];
        $pdo->beginTransaction();
        $check = $pdo->prepare('SELECT id FROM programs WHERE code = ?');
        $upd = $pdo->prepare('UPDATE programs SET code = ?, name = ? WHERE id = ?');
        foreach ($legacy as $row) {
            $target = $renameMap[strtoupper($row['code'])] ?? null;
            if (!$target) {
                continue;
            }
            $check->execute([$target[0]]);
            if (!$check->fetch()) {
                $upd->execute([$target[0], $target[1], $row['id']]);
            }
        }
        $ins = $pdo->prepare('INSERT INTO programs (code, name) VALUES (?, ?)');
        foreach ($defaults as [$code, $name]) {
            $check->execute([$code]);
            if (!$check->fetch()) {
                $ins->execute([$code, $name]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

/**
 * Widen offerings.section / offerings.days for Arabic names and migrate legacy sample values once.
 */
function migrate_offerings_format(PDO $pdo): void
{
    try {
        $cols = $pdo->query(
            "SELECT column_name, character_maximum_length
             FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'offerings'
               AND column_name IN ('section', 'days')"
        )->fetchAll();
        $needsAlter = false;
        foreach ($cols as $c) {
            if ($c['column_name'] === 'section' && (int) $c['character_maximum_length'] < 60) {
                $needsAlter = true;
            }
            if ($c['column_name'] === 'days' && (int) $c['character_maximum_length'] < 100) {
                $needsAlter = true;
            }
        }
        if ($needsAlter) {
            $pdo->exec('ALTER TABLE offerings MODIFY section VARCHAR(60) NOT NULL, MODIFY days VARCHAR(100) NOT NULL');
        }

        // Migrate legacy English days (MW, TTh, F, S, etc.)
        $dayLegacy = $pdo->query("SELECT id, days FROM offerings WHERE days REGEXP '^(Th|M|T|W|F|S)+$'")->fetchAll();
        if ($dayLegacy) {
            $legacyMap = [
                'M' => 'الاثنين',
                'T' => 'الثلاثاء',
                'W' => 'الاربعاء',
                'Th' => 'الخميس',
                'F' => 'الخميس',
                'S' => 'الاحد',
            ];
            $updDays = $pdo->prepare('UPDATE offerings SET days = ? WHERE id = ?');
            foreach ($dayLegacy as $row) {
                preg_match_all('/Th|M|T|W|F|S/', $row['days'], $m);
                $mapped = [];
                foreach ($m[0] as $tok) {
                    $ar = $legacyMap[$tok] ?? null;
                    if ($ar && !in_array($ar, $mapped, true)) {
                        $mapped[] = $ar;
                    }
                }
                if ($mapped) {
                    $updDays->execute([implode('، ', $mapped), $row['id']]);
                }
            }
        }

        // Migrate legacy sample section names (BSIT 1-A, 1-A, CS 1-A, etc.) safely
        $secRows = $pdo->query(
            "SELECT id, term_id, subject_id, section FROM offerings
             WHERE section IN ('BSIT 1-A','BSIT 1-B','BSIT 2-A','BSCS 1-A','BSBA 1-A','1-A','1-B','2-A','CS 1-A','EM 1-A')"
        )->fetchAll();
        if ($secRows) {
            $allSections = available_sections();
            $prefMap = [
                'BSIT 1-A' => 'شعبة اخصائي تكنولوجيا التعليم',
                '1-A'      => 'شعبة اخصائي تكنولوجيا التعليم',
                'BSIT 2-A' => 'شعبة اخصائي تكنولوجيا التعليم',
                '2-A'      => 'شعبة اخصائي تكنولوجيا التعليم',
                'BSIT 1-B' => 'شعبة معلم حاسب الي',
                '1-B'      => 'شعبة معلم حاسب الي',
                'BSCS 1-A' => 'شعبة معلم حاسب الي',
                'CS 1-A'   => 'شعبة معلم حاسب الي',
                'BSBA 1-A' => 'شعبة صحافة',
                'EM 1-A'   => 'شعبة صحافة',
            ];
            $existsStmt = $pdo->prepare('SELECT id FROM offerings WHERE term_id = ? AND subject_id = ? AND section = ? LIMIT 1');
            $updSec = $pdo->prepare('UPDATE offerings SET section = ? WHERE id = ?');
            foreach ($secRows as $row) {
                $pref = $prefMap[$row['section']] ?? $allSections[0];
                $candidates = array_values(array_unique([$pref, ...$allSections]));
                foreach ($candidates as $cand) {
                    $existsStmt->execute([$row['term_id'], $row['subject_id'], $cand]);
                    if (!$existsStmt->fetch()) {
                        $updSec->execute([$cand, $row['id']]);
                        break;
                    }
                }
            }
        }
    } catch (Throwable $e) {
        error_log('migrate_offerings_format error: ' . $e->getMessage());
    }
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function money($amount): string
{
    return CURRENCY . number_format((float) $amount, 2);
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $message = null, string $type = 'success')
{
    if ($message !== null) {
        $_SESSION['flash'] = ['msg' => $message, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function verify_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('رمز النموذج غير صالح. يرجى الرجوع والمحاولة مرة أخرى.');
    }
}

function require_login(): void
{
    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }
}

function require_admin(): void
{
    require_login();
    if (($_SESSION['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('هذه الصفحة متاحة للمسؤول فقط.');
    }
}

function valid_date(string $value): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}

function age_on(string $birthdate, string $date = 'today'): int
{
    return (new DateTimeImmutable($birthdate))->diff(new DateTimeImmutable($date))->y;
}

/** Keep CSV cells that start with = + - @ from running as spreadsheet formulas. */
function csv_safe($value): string
{
    $value = (string) $value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

/* ---------------- Schedules ---------------- */

function week_days(): array
{
    return ['الاحد', 'الاثنين', 'الثلاثاء', 'الاربعاء', 'الخميس'];
}

function available_sections(): array
{
    return [
        'شعبة معلم حاسب الي',
        'شعبة اخصائي تكنولوجيا التعليم',
        'شعبة صحافة',
        'شعبة اذاعة',
        'شعبة مسرح',
    ];
}

function format_days(array $days): string
{
    return implode('، ', $days);
}

/**
 * Parse Arabic day names (e.g. "الاحد، الثلاثاء" or "الاحد والاثنين") into canonical day names.
 * Also supports legacy M/T/W/Th/F/S codes for backward compatibility.
 * Returns null when empty, duplicate, or invalid.
 */
function parse_days(string $days): ?array
{
    $days = trim($days);
    if ($days === '') {
        return null;
    }

    if (preg_match('/^(Th|M|T|W|F|S)+$/', $days)) {
        preg_match_all('/Th|M|T|W|F|S/', $days, $m);
        if (count($m[0]) !== count(array_unique($m[0]))) {
            return null;
        }
        $legacyMap = ['M' => 'الاثنين', 'T' => 'الثلاثاء', 'W' => 'الاربعاء', 'Th' => 'الخميس', 'F' => 'الجمعة', 'S' => 'السبت'];
        return array_map(fn($tok) => $legacyMap[$tok], $m[0]);
    }

    $dayMap = [
        'الاحد' => 'الاحد', 'احد' => 'الاحد',
        'الاثنين' => 'الاثنين', 'اثنين' => 'الاثنين',
        'الثلاثاء' => 'الثلاثاء', 'ثلاثاء' => 'الثلاثاء',
        'الاربعاء' => 'الاربعاء', 'اربعاء' => 'الاربعاء',
        'الخميس' => 'الخميس', 'خميس' => 'الخميس',
    ];

    $parts = preg_split('/[\s,،\/\-+|]+/u', $days, -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) {
        return null;
    }

    $result = [];
    foreach ($parts as $raw) {
        $tok = str_replace(['أ', 'إ', 'آ'], 'ا', trim($raw));
        if ($tok === 'و') {
            continue;
        }
        $tok = preg_replace('/^و(?=ال|ا|ث|خ)/u', '', $tok);
        if (!isset($dayMap[$tok])) {
            return null;
        }
        $canon = $dayMap[$tok];
        if (in_array($canon, $result, true)) {
            return null;
        }
        $result[] = $canon;
    }

    return $result ?: null;
}

/** Two classes conflict when they share a day and their times overlap (8:00-9:00 and 9:00-10:00 do not). */
function schedules_conflict(array $a, array $b): bool
{
    if (!array_intersect(parse_days($a['days']) ?? [], parse_days($b['days']) ?? [])) {
        return false;
    }
    return $a['time_start'] < $b['time_end'] && $b['time_start'] < $a['time_end'];
}

function fmt_time(string $t): string
{
    $ts = strtotime($t);
    return date('g:i', $ts) . ' ' . (date('A', $ts) === 'AM' ? 'ص' : 'م');
}

function fmt_sched(array $o): string
{
    return $o['days'] . ' ' . fmt_time($o['time_start']) . ' - ' . fmt_time($o['time_end']);
}

/* ---------------- Terms, students, offerings ---------------- */

function current_term(): array
{
    $t = db()->query('SELECT * FROM terms WHERE is_current = 1 LIMIT 1')->fetch();
    if (!$t) {
        exit('لم يُحدد الفصل الحالي. افتح الإعدادات واختر الفصل الدراسي الحالي.');
    }
    return $t;
}

function semester_label(string $sem): string
{
    return match ($sem) {
        '1st Semester' => 'الفصل الأول',
        '2nd Semester' => 'الفصل الثاني',
        'Summer' => 'الفصل الصيفي',
        default => $sem,
    };
}

function term_label(array $t): string
{
    return semester_label($t['semester']) . '، العام الدراسي ' . $t['school_year'];
}

function gender_label(string $g): string
{
    return match ($g) {
        'Male' => 'ذكر',
        'Female' => 'أنثى',
        default => $g,
    };
}

function status_label(string $s): string
{
    return match ($s) {
        'enrolled' => 'مسجّل',
        'cancelled' => 'ملغى',
        default => $s,
    };
}

function instructor_label(string $name): string
{
    return $name === '' || $name === 'TBA' ? 'يُحدد لاحقاً' : $name;
}

function fmt_date(string $dt, bool $withTime = false): string
{
    $ts = strtotime($dt);
    return $withTime ? date('Y/m/d g:i ', $ts) . (date('A', $ts) === 'AM' ? 'ص' : 'م') : date('Y/m/d', $ts);
}

function programs(): array
{
    return db()->query('SELECT * FROM programs ORDER BY id')->fetchAll();
}

function find_student(int $id): ?array
{
    $s = db()->prepare('SELECT s.*, p.code AS program_code, p.name AS program_name
                        FROM students s JOIN programs p ON p.id = s.program_id WHERE s.id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function full_name(array $s): string
{
    $middle = trim((string) ($s['middle_name'] ?? ''));
    return trim($s['first_name'] . ($middle !== '' ? ' ' . $middle : '') . ' ' . $s['last_name']);
}

/** Offerings with subject details and the number of students currently enrolled. */
function offerings_query(string $where = '1', array $params = []): array
{
    $sql = "SELECT o.*, sub.code, sub.title, sub.lec_units, sub.lab_units, sub.program_id, sub.year_level,
                   sub.lec_units + sub.lab_units AS units,
                   (SELECT COUNT(*) FROM enrollment_subjects es JOIN enrollments en ON en.id = es.enrollment_id
                     WHERE es.offering_id = o.id AND en.status = 'enrolled') AS enrolled
            FROM offerings o JOIN subjects sub ON sub.id = o.subject_id
            WHERE $where ORDER BY sub.code, o.section";
    $s = db()->prepare($sql);
    $s->execute($params);
    return $s->fetchAll();
}

function find_enrollment(int $id): ?array
{
    $s = db()->prepare('SELECT * FROM enrollments WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function enrollment_offerings(int $enrollmentId): array
{
    return offerings_query('o.id IN (SELECT offering_id FROM enrollment_subjects WHERE enrollment_id = ?)', [$enrollmentId]);
}

/**
 * Check a complete study load. Returns a list of error messages (empty = OK).
 * Rules: no subject twice, no schedule conflicts, total units between MIN_UNITS and MAX_UNITS.
 */
function check_load(array $load): array
{
    $errors = [];
    $units = 0;
    $seen = [];
    foreach ($load as $i => $o) {
        $units += (int) $o['units'];
        if (isset($seen[$o['subject_id']])) {
            $errors[] = "تم اختيار {$o['code']} مرتين (الشعبتان {$seen[$o['subject_id']]} و{$o['section']}).";
        }
        $seen[$o['subject_id']] = $o['section'];
        for ($j = $i + 1; $j < count($load); $j++) {
            $p = array_values($load)[$j];
            if (schedules_conflict($o, $p)) {
                $errors[] = "تعارض في الجدول: {$o['code']} ({$o['section']}، " . fmt_sched($o) . ") و{$p['code']} ({$p['section']}، " . fmt_sched($p) . ').';
            }
        }
    }
    if ($units > MAX_UNITS) {
        $errors[] = "مجموع عدد الساعات $units يتجاوز الحد الأقصى وهو " . MAX_UNITS . ' وحدات.';
    }
    if ($units < MIN_UNITS) {
        $errors[] = 'يجب اختيار ' . MIN_UNITS . ' عدد الساعاتعلى الأقل.';
    }
    return $errors;
}

/**
 * Save a study load for a student in the current term inside ONE transaction.
 * Offerings are locked with SELECT ... FOR UPDATE so two registrars cannot fill the last seat twice.
 * $enrollmentId = null creates (or re-activates) the enrollment; otherwise the new subjects are added to it.
 */
function save_load(int $studentId, array $offeringIds, ?int $enrollmentId = null): int
{
    $pdo = db();
    $term = current_term();
    $offeringIds = array_values(array_unique(array_map('intval', $offeringIds)));
    if (!$offeringIds) {
        throw new RuntimeException('اختر مقرراً واحداً على الأقل.');
    }
    $pdo->beginTransaction();
    try {
        $student = $pdo->prepare('SELECT * FROM students WHERE id = ? FOR UPDATE');
        $student->execute([$studentId]);
        $student = $student->fetch();
        if (!$student) {
            throw new RuntimeException('الطالب غير موجود.');
        }
        $marks = implode(',', array_fill(0, count($offeringIds), '?'));
        // Lock the class rows first (in id order to avoid deadlocks). A second registrar saving the
        // same class waits here until we commit, and then counts the seats we just took.
        $pdo->prepare("SELECT id FROM offerings WHERE id IN ($marks) ORDER BY id FOR UPDATE")->execute($offeringIds);
        $new = offerings_query("o.id IN ($marks) AND o.term_id = ?", [...$offeringIds, $term['id']]);
        if (count($new) !== count($offeringIds)) {
            throw new RuntimeException('أحد الفصول المختارة غير مطروح في هذا الفصل الدراسي.');
        }
        $current = [];
        if ($enrollmentId !== null) {
            $en = find_enrollment($enrollmentId);
            if (!$en || $en['status'] !== 'enrolled' || (int) $en['student_id'] !== $studentId) {
                throw new RuntimeException('سجل التسجيل غير موجود.');
            }
            $current = enrollment_offerings($enrollmentId);
            foreach ($new as $o) {
                foreach ($current as $c) {
                    if ($c['id'] === $o['id']) {
                        throw new RuntimeException("{$o['code']} {$o['section']} موجود مسبقاً في العبء الدراسي.");
                    }
                }
            }
        }
        foreach ($new as $o) {
            if ($o['enrolled'] >= $o['capacity']) {
                throw new RuntimeException("{$o['code']} الشعبة {$o['section']} مكتملة ({$o['enrolled']}/{$o['capacity']}).");
            }
        }
        // Feature 1: Validate prerequisites before enrollment
        $prereqErrors = validate_prerequisites($studentId, $new);
        if ($prereqErrors) {
            throw new RuntimeException(implode(' ', $prereqErrors));
        }
        $errors = check_load(array_merge($current, $new));
        if ($errors) {
            throw new RuntimeException(implode(' ', $errors));
        }

        if ($enrollmentId === null) {
            $old = $pdo->prepare('SELECT * FROM enrollments WHERE student_id = ? AND term_id = ?');
            $old->execute([$studentId, $term['id']]);
            $old = $old->fetch();
            if ($old && $old['status'] === 'enrolled') {
                throw new RuntimeException('هذا الطالب مسجّل مسبقاً في هذا الفصل الدراسي.');
            }
            if ($old) { // re-enroll after a cancelled enrollment
                $pdo->prepare('DELETE FROM enrollment_subjects WHERE enrollment_id = ?')->execute([$old['id']]);
                $pdo->prepare("UPDATE enrollments SET status = 'enrolled', year_level = ?, enrolled_at = NOW(), enrolled_by = ? WHERE id = ?")
                    ->execute([$student['year_level'], $_SESSION['user_id'], $old['id']]);
                $enrollmentId = (int) $old['id'];
            } else {
                $pdo->prepare("INSERT INTO enrollments (student_id, term_id, year_level, status, enrolled_at, enrolled_by)
                               VALUES (?, ?, ?, 'enrolled', NOW(), ?)")
                    ->execute([$studentId, $term['id'], $student['year_level'], $_SESSION['user_id']]);
                $enrollmentId = (int) $pdo->lastInsertId();
            }
        }
        $ins = $pdo->prepare('INSERT INTO enrollment_subjects (enrollment_id, offering_id) VALUES (?, ?)');
        foreach ($new as $o) {
            $ins->execute([$enrollmentId, $o['id']]);
        }
        $pdo->commit();
        // Feature 3: Send enrollment notification (non-blocking)
        send_enrollment_notification($enrollmentId);
        return $enrollmentId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Tuition per unit, miscellaneous fee and laboratory fee per subject with lab units. */
function assessment(array $load, array $term): array
{
    $units = array_sum(array_column($load, 'units'));
    $labs = count(array_filter($load, fn($o) => $o['lab_units'] > 0));
    $tuition = $units * (float) $term['tuition_per_unit'];
    $lab = $labs * (float) $term['lab_fee'];
    $misc = $load ? (float) $term['misc_fee'] : 0.0;
    return ['units' => $units, 'labs' => $labs, 'tuition' => $tuition, 'lab' => $lab, 'misc' => $misc,
            'total' => round($tuition + $lab + $misc, 2)];
}

/* ============================================================
   Feature 1: Prerequisites – المتطلبات السابقة
   ============================================================ */

/**
 * Get all prerequisites for a given subject.
 * Returns array of prerequisite subject rows.
 */
function get_prerequisites(int $subjectId): array
{
    try {
        $s = db()->prepare(
            'SELECT s.* FROM prerequisites p
             JOIN subjects s ON s.id = p.prerequisite_id
             WHERE p.subject_id = ?
             ORDER BY s.code'
        );
        $s->execute([$subjectId]);
        return $s->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Check which prerequisites a student has NOT yet passed for a subject.
 * Returns array of unmet prerequisite subject rows (empty = all met).
 */
function unmet_prerequisites(int $studentId, int $subjectId): array
{
    $prereqs = get_prerequisites($subjectId);
    if (!$prereqs) {
        return [];
    }
    try {
        $unmet = [];
        $s = db()->prepare(
            "SELECT id FROM student_grades
             WHERE student_id = ? AND subject_id = ? AND status = 'passed'
             LIMIT 1"
        );
        foreach ($prereqs as $req) {
            $s->execute([$studentId, $req['id']]);
            if (!$s->fetch()) {
                $unmet[] = $req;
            }
        }
        return $unmet;
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Check prerequisites for multiple offerings against a student.
 * Returns associative array: offering_id => [unmet prerequisite subjects]
 */
function check_prerequisites_for_offerings(int $studentId, array $offerings): array
{
    $result = [];
    foreach ($offerings as $o) {
        $subjectId = (int) ($o['subject_id'] ?? 0);
        $unmet = unmet_prerequisites($studentId, $subjectId);
        $result[$o['id']] = $unmet;
    }
    return $result;
}

/**
 * Validate that a student meets all prerequisites before enrollment.
 * Returns array of error messages (empty = OK).
 */
function validate_prerequisites(int $studentId, array $offerings): array
{
    $errors = [];
    foreach ($offerings as $o) {
        $unmet = unmet_prerequisites($studentId, (int) $o['subject_id']);
        if ($unmet) {
            $names = array_map(fn($r) => $r['code'] . ' (' . $r['title'] . ')', $unmet);
            $errors[] = "لا يمكن تسجيل {$o['code']}: يجب اجتياز المتطلب(ات) السابقة أولاً: " . implode('، ', $names) . '.';
        }
    }
    return $errors;
}

/* ============================================================
   Feature 2: Auto-schedule Generator – التسجيل التلقائي
   ============================================================ */

/**
 * Generate a conflict-free schedule for a first-year student.
 * Uses backtracking to find a valid combination of sections.
 *
 * @param int $studentId   The student
 * @param int $termId      The term to generate for
 * @return array|null      Array of offering rows or null if impossible
 */
function generate_auto_schedule(int $studentId, int $termId): ?array
{
    $student = find_student($studentId);
    if (!$student) {
        return null;
    }

    // Get subjects for this student's program and year level, plus general ed
    $subjects = db()->prepare(
        'SELECT * FROM subjects
         WHERE (program_id = ? OR program_id IS NULL) AND year_level = ? AND semester = (
             SELECT semester FROM terms WHERE id = ?
         )
         ORDER BY code'
    );
    $subjects->execute([$student['program_id'], $student['year_level'], $termId]);
    $subjects = $subjects->fetchAll();

    if (!$subjects) {
        return null;
    }

    // For each subject, get available offerings (not full, in this term)
    $subjectOfferings = [];
    foreach ($subjects as $sub) {
        // Skip subjects with unmet prerequisites
        $unmet = unmet_prerequisites($studentId, $sub['id']);
        if ($unmet) {
            continue;
        }

        $offerings = offerings_query(
            'o.term_id = ? AND o.subject_id = ?',
            [$termId, $sub['id']]
        );
        // Filter out full sections
        $available = array_filter($offerings, fn($o) => $o['enrolled'] < $o['capacity']);
        if ($available) {
            $subjectOfferings[] = array_values($available);
        }
    }

    if (!$subjectOfferings) {
        return null;
    }

    // Backtracking algorithm to find conflict-free combination
    $result = [];
    if (backtrack_schedule($subjectOfferings, 0, $result)) {
        // Validate total units
        $units = array_sum(array_column($result, 'units'));
        if ($units > MAX_UNITS) {
            // Try removing optional subjects to fit within limit
            return trim_schedule_to_limit($subjectOfferings, $result);
        }
        return $result;
    }

    return null;
}

/**
 * Recursive backtracking: pick one section per subject without conflicts.
 */
function backtrack_schedule(array $subjectOfferings, int $index, array &$chosen): bool
{
    if ($index >= count($subjectOfferings)) {
        return true; // All subjects assigned
    }

    foreach ($subjectOfferings[$index] as $offering) {
        // Check for duplicate subject
        foreach ($chosen as $c) {
            if ((int) $c['subject_id'] === (int) $offering['subject_id']) {
                continue 2; // Subject already chosen, skip
            }
        }

        // Check for schedule conflicts with already-chosen offerings
        $conflict = false;
        foreach ($chosen as $c) {
            if (schedules_conflict($offering, $c)) {
                $conflict = true;
                break;
            }
        }

        if (!$conflict) {
            $chosen[] = $offering;
            if (backtrack_schedule($subjectOfferings, $index + 1, $chosen)) {
                return true;
            }
            array_pop($chosen);
        }
    }

    // If we can't find a slot for this subject, skip it and try the rest
    return backtrack_schedule($subjectOfferings, $index + 1, $chosen);
}

/**
 * If total units exceed MAX_UNITS, remove subjects from the end until it fits.
 */
function trim_schedule_to_limit(array $subjectOfferings, array $schedule): ?array
{
    $units = array_sum(array_column($schedule, 'units'));
    while ($units > MAX_UNITS && count($schedule) > 0) {
        $removed = array_pop($schedule);
        $units -= (int) $removed['units'];
    }
    return ($units >= MIN_UNITS && $units <= MAX_UNITS) ? $schedule : null;
}

/* ============================================================
   Feature 3: Notification System – نظام الإشعارات
   ============================================================ */

/**
 * Get all notification settings as key => value.
 */
function get_notification_settings(): array
{
    try {
        $rows = db()->query('SELECT setting_key, setting_value FROM notification_settings')->fetchAll();
        $settings = [];
        foreach ($rows as $r) {
            $settings[$r['setting_key']] = $r['setting_value'];
        }
        return $settings;
    } catch (PDOException $e) {
        // Table might not exist yet
        return ['notification_enabled' => '0', 'sandbox_mode' => '1'];
    }
}

/**
 * Update notification settings.
 */
function save_notification_settings(array $data): void
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'INSERT INTO notification_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    foreach ($data as $key => $value) {
        $stmt->execute([$key, (string) $value]);
    }
}

/**
 * Send enrollment confirmation notification (non-blocking).
 * This function never throws – errors are logged to notification_log.
 *
 * @param int $enrollmentId  The enrollment record
 */
function send_enrollment_notification(int $enrollmentId): void
{
    try {
        $settings = get_notification_settings();

        if (empty($settings['notification_enabled']) || $settings['notification_enabled'] === '0') {
            return; // Notifications disabled
        }

        $en = find_enrollment($enrollmentId);
        if (!$en) return;

        $student = find_student($en['student_id']);
        if (!$student) return;

        $load = enrollment_offerings($enrollmentId);
        $term = db()->prepare('SELECT * FROM terms WHERE id = ?');
        $term->execute([$en['term_id']]);
        $term = $term->fetch();

        // Build message content
        $subjectLines = [];
        foreach ($load as $o) {
            $subjectLines[] = "  • {$o['code']} - {$o['title']} ({$o['section']}, " . fmt_sched($o) . ")";
        }
        $totalUnits = array_sum(array_column($load, 'units'));

        $body = "مرحباً " . full_name($student) . "،\n\n";
        $body .= "تم تسجيلك بنجاح في " . term_label($term) . ".\n\n";
        $body .= "ملخص التسجيل:\n";
        $body .= "━━━━━━━━━━━━━━━━━━━━\n";
        $body .= "رقم الطالب: {$student['student_no']}\n";
        $body .= "الاسم: " . full_name($student) . "\n";
        $body .= "البرنامج: {$student['program_code']} - المستوى {$en['year_level']}\n\n";
        $body .= "المقررات المسجلة (" . count($load) . " مقرر، {$totalUnits} وحدة):\n";
        $body .= implode("\n", $subjectLines) . "\n\n";
        $body .= "━━━━━━━━━━━━━━━━━━━━\n";
        $body .= "وقت التسجيل: " . fmt_date($en['enrolled_at'], true) . "\n\n";
        $body .= "بالتوفيق في دراستك!\n";
        $body .= e(SITE_NAME);

        $subjectLine = "تأكيد التسجيل - " . term_label($term);

        $channel = $settings['notification_channel'] ?? 'email';
        $isSandbox = !empty($settings['sandbox_mode']) && $settings['sandbox_mode'] === '1';

        // Send via Email
        if ($channel === 'email' || $channel === 'both') {
            $email = trim($student['email'] ?? '');
            if ($email !== '') {
                send_email_notification(
                    $enrollmentId, $student['id'], $email,
                    $subjectLine, $body, $settings, $isSandbox
                );
            }
        }

        // Send via SMS
        if ($channel === 'sms' || $channel === 'both') {
            $phone = trim($student['contact_no'] ?? '');
            if ($phone !== '') {
                // SMS body is shorter
                $smsBody = "تم تسجيلك بنجاح - " . count($load) . " مقرر، {$totalUnits} وحدة. "
                         . term_label($term) . ". " . e(SITE_NAME);
                send_sms_notification(
                    $enrollmentId, $student['id'], $phone,
                    $smsBody, $settings, $isSandbox
                );
            }
        }
    } catch (Throwable $e) {
        // Never let notification failures affect the enrollment process
        error_log("Notification error for enrollment #{$enrollmentId}: " . $e->getMessage());
    }
}

/**
 * Send email notification (or log in sandbox mode).
 */
function send_email_notification(int $enrollmentId, int $studentId, string $to,
                                  string $subject, string $body, array $settings, bool $sandbox): void
{
    $status = 'sandbox';
    $error = null;

    if (!$sandbox) {
        $smtpHost = $settings['smtp_host'] ?? '';
        $smtpPort = (int) ($settings['smtp_port'] ?? 587);
        $smtpUser = $settings['smtp_user'] ?? '';
        $smtpPass = $settings['smtp_pass'] ?? '';
        $fromEmail = $settings['smtp_from_email'] ?? 'noreply@university.edu';
        $fromName = $settings['smtp_from_name'] ?? 'نظام التسجيل';
        $encryption = $settings['smtp_encryption'] ?? 'tls';

        if ($smtpHost === '') {
            $status = 'failed';
            $error = 'SMTP host not configured';
        } else {
            // Use PHP mail() as fallback, or SMTP socket
            try {
                $sent = send_smtp_email($smtpHost, $smtpPort, $smtpUser, $smtpPass,
                                         $fromEmail, $fromName, $to, $subject, $body, $encryption);
                $status = $sent ? 'sent' : 'failed';
                if (!$sent) $error = 'SMTP send failed';
            } catch (Throwable $e) {
                $status = 'failed';
                $error = $e->getMessage();
            }
        }
    }

    // Log the notification
    log_notification($enrollmentId, $studentId, 'email', $to, $subject, $body, $status, $error);
}

/**
 * Send email via SMTP using PHP's built-in mail() or fsockopen.
 * For production, consider using PHPMailer. This is a minimal implementation.
 */
function send_smtp_email(string $host, int $port, string $user, string $pass,
                          string $fromEmail, string $fromName, string $to,
                          string $subject, string $body, string $encryption): bool
{
    // Build email headers
    $headers = "From: {$fromName} <{$fromEmail}>\r\n";
    $headers .= "Reply-To: {$fromEmail}\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $headers .= "MIME-Version: 1.0\r\n";

    // Try PHP mail() first (works with most XAMPP/hosting setups)
    if ($host === 'localhost' || $host === '127.0.0.1') {
        return @mail($to, "=?UTF-8?B?" . base64_encode($subject) . "?=", $body, $headers);
    }

    // For remote SMTP: use stream socket
    $prefix = $encryption === 'ssl' ? 'ssl://' : '';
    $socket = @fsockopen($prefix . $host, $port, $errno, $errstr, 10);
    if (!$socket) {
        throw new RuntimeException("SMTP connection failed: {$errstr} ({$errno})");
    }

    $response = fgets($socket, 512);
    fputs($socket, "EHLO localhost\r\n"); fgets($socket, 512);

    if ($encryption === 'tls') {
        fputs($socket, "STARTTLS\r\n"); fgets($socket, 512);
        stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        fputs($socket, "EHLO localhost\r\n"); fgets($socket, 512);
    }

    if ($user !== '') {
        fputs($socket, "AUTH LOGIN\r\n"); fgets($socket, 512);
        fputs($socket, base64_encode($user) . "\r\n"); fgets($socket, 512);
        fputs($socket, base64_encode($pass) . "\r\n"); fgets($socket, 512);
    }

    fputs($socket, "MAIL FROM:<{$fromEmail}>\r\n"); fgets($socket, 512);
    fputs($socket, "RCPT TO:<{$to}>\r\n"); fgets($socket, 512);
    fputs($socket, "DATA\r\n"); fgets($socket, 512);
    fputs($socket, "{$headers}Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n\r\n{$body}\r\n.\r\n");
    $result = fgets($socket, 512);
    fputs($socket, "QUIT\r\n");
    fclose($socket);

    return str_starts_with(trim($result), '250');
}

/**
 * Send SMS notification (or log in sandbox mode).
 */
function send_sms_notification(int $enrollmentId, int $studentId, string $to,
                                string $body, array $settings, bool $sandbox): void
{
    $status = 'sandbox';
    $error = null;

    if (!$sandbox) {
        $sid = $settings['sms_account_sid'] ?? '';
        $token = $settings['sms_auth_token'] ?? '';
        $from = $settings['sms_from_number'] ?? '';

        if ($sid === '' || $token === '' || $from === '') {
            $status = 'failed';
            $error = 'Twilio credentials not configured';
        } else {
            try {
                $url = "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json";
                $data = http_build_query(['To' => $to, 'From' => $from, 'Body' => $body]);
                $ctx = stream_context_create([
                    'http' => [
                        'method' => 'POST',
                        'header' => "Authorization: Basic " . base64_encode("{$sid}:{$token}") . "\r\n"
                                  . "Content-Type: application/x-www-form-urlencoded\r\n",
                        'content' => $data,
                        'timeout' => 10,
                    ]
                ]);
                $result = @file_get_contents($url, false, $ctx);
                if ($result !== false) {
                    $json = json_decode($result, true);
                    $status = isset($json['sid']) ? 'sent' : 'failed';
                    if ($status === 'failed') $error = $json['message'] ?? 'Unknown Twilio error';
                } else {
                    $status = 'failed';
                    $error = 'Twilio API request failed';
                }
            } catch (Throwable $e) {
                $status = 'failed';
                $error = $e->getMessage();
            }
        }
    }

    log_notification($enrollmentId, $studentId, 'sms', $to, 'SMS', $body, $status, $error);
}

/**
 * Log a notification attempt to the database.
 */
function log_notification(int $enrollmentId, int $studentId, string $channel,
                           string $recipient, string $subject, string $body,
                           string $status, ?string $error): void
{
    try {
        // For test notifications (enrollmentId=0), skip logging to DB (FK constraint)
        if ($enrollmentId < 1 || $studentId < 1) {
            error_log("[Notification {$status}] {$channel} -> {$recipient}: {$subject}");
            return;
        }
        db()->prepare(
            'INSERT INTO notification_log (enrollment_id, student_id, channel, recipient, subject_line, body, status, error_message)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$enrollmentId, $studentId, $channel, $recipient, $subject, $body, $status, $error]);
    } catch (Throwable $e) {
        error_log("Failed to log notification: " . $e->getMessage());
    }
}

/* ---------------- Layout ---------------- */

function page_header(string $title): void
{
    $f = flash();
    $current = basename($_SERVER['SCRIPT_NAME']);
    $links = ['index.php' => 'لوحة التحكم', 'students.php' => 'الطلاب', 'enrollments.php' => 'التسجيلات',
              'offerings.php' => 'جدول الفصول', 'subjects.php' => 'المقررات', 'import.php' => 'استيراد Excel'];
    if (($_SESSION['role'] ?? '') === 'admin') {
        $links['settings.php'] = 'الإعدادات';
        $links['notification_settings.php'] = 'الإشعارات';
    }
    echo '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' - ' . e(SITE_NAME) . '</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    echo '<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="assets/style.css?v=2"></head><body>';
    echo '<header class="topbar"><div class="brand"><img src="assets/logo.png" alt="شعار كلية التربية النوعية - جامعة المنيا"></div><nav>';
    foreach ($links as $file => $label) {
        echo '<a href="' . $file . '"' . ($current === $file ? ' class="active"' : '') . '>' . $label . '</a>';
    }
    echo '</nav><div class="user">' . e($_SESSION['full_name'] ?? '') . ' &middot; <a href="logout.php">تسجيل الخروج</a></div></header><main>';
    if ($f) echo '<div class="alert ' . e($f['type']) . '">' . e($f['msg']) . '</div>';
}

function page_footer(): void
{
    echo '</main><footer>&copy; ' . date('Y') . ' ' . e(SITE_NAME) . ' &middot; نظام تسجيل الطلاب الساعات المعتمدة</footer></body></html>';
}
