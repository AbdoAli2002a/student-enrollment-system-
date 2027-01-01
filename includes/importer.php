<?php
/**
 * Excel (.xlsx) Template Generator, Exporter, and Database Importer
 * Covers all core site entities in dependency order:
 *   1. programs (البرامج)
 *   2. subjects (المقررات)
 *   3. students (الطلاب)
 *   4. offerings (جدول_الفصول)
 *   5. enrollments (التسجيلات)
 */

require_once __DIR__ . '/xlsx.php';

/**
 * Sheet metadata and bilingual header aliases.
 */
function import_schema(): array
{
    return [
        'programs' => [
            'sheet' => 'البرامج',
            'label' => 'البرامج الدراسية',
            'sheet_aliases' => ['البرامج', 'البرامج الدراسية', 'programs', 'program'],
            'columns' => [
                'code' => ['label' => 'رمز البرنامج *', 'aliases' => ['رمز البرنامج', 'رمز البرنامج *', 'الرمز', 'code', 'program_code']],
                'name' => ['label' => 'اسم البرنامج *', 'aliases' => ['اسم البرنامج', 'اسم البرنامج *', 'الاسم', 'name', 'program_name']],
            ],
            'widths' => [20, 48],
        ],
        'subjects' => [
            'sheet' => 'المقررات',
            'label' => 'المقررات الدراسية',
            'sheet_aliases' => ['المقررات', 'المقررات الدراسية', 'المواد', 'subjects', 'subject', 'courses'],
            'columns' => [
                'code'         => ['label' => 'رمز المقرر *', 'aliases' => ['رمز المقرر', 'رمز المقرر *', 'الرمز', 'code', 'subject_code']],
                'title'        => ['label' => 'اسم المقرر *', 'aliases' => ['اسم المقرر', 'اسم المقرر *', 'الوصف', 'العنوان', 'title', 'subject_title']],
                'lec_units'    => ['label' => 'ساعات نظري *', 'aliases' => ['ساعات نظري', 'ساعات نظري *', 'نظري', 'lec_units', 'lecture_units']],
                'lab_units'    => ['label' => 'ساعات عملي', 'aliases' => ['ساعات عملي', 'عملي', 'lab_units']],
                'program_code' => ['label' => 'رمز البرنامج', 'aliases' => ['رمز البرنامج', 'البرنامج', 'program_code', 'program']],
                'year_level'   => ['label' => 'المستوى الدراسي *', 'aliases' => ['المستوى الدراسي', 'المستوى الدراسي *', 'المستوى', 'year_level', 'year']],
                'semester'     => ['label' => 'الفصل الدراسي *', 'aliases' => ['الفصل الدراسي', 'الفصل الدراسي *', 'الفصل', 'semester']],
            ],
            'widths' => [18, 38, 15, 15, 18, 18, 20],
        ],
        'students' => [
            'sheet' => 'الطلاب',
            'label' => 'بيانات الطلاب',
            'sheet_aliases' => ['الطلاب', 'بيانات الطلاب', 'students', 'student'],
            'columns' => [
                'student_no'   => ['label' => 'رقم الطالب', 'aliases' => ['رقم الطالب', 'student_no', 'student_id']],
                'first_name'   => ['label' => 'الاسم الأول *', 'aliases' => ['الاسم الأول', 'الاسم الأول *', 'الاسم الاول', 'first_name']],
                'middle_name'  => ['label' => 'الاسم الأوسط', 'aliases' => ['الاسم الأوسط', 'الاسم الاوسط', 'اسم الأب', 'middle_name']],
                'last_name'    => ['label' => 'اسم العائلة *', 'aliases' => ['اسم العائلة', 'اسم العائلة *', 'اللقب', 'last_name']],
                'gender'       => ['label' => 'الجنس *', 'aliases' => ['الجنس', 'الجنس *', 'النوع', 'gender']],
                'birthdate'    => ['label' => 'تاريخ الميلاد *', 'aliases' => ['تاريخ الميلاد', 'تاريخ الميلاد *', 'birthdate', 'dob']],
                'program_code' => ['label' => 'رمز البرنامج *', 'aliases' => ['رمز البرنامج', 'رمز البرنامج *', 'البرنامج', 'program_code', 'program']],
                'year_level'   => ['label' => 'المستوى الدراسي *', 'aliases' => ['المستوى الدراسي', 'المستوى الدراسي *', 'المستوى', 'year_level', 'year']],
                'email'        => ['label' => 'البريد الإلكتروني', 'aliases' => ['البريد الإلكتروني', 'البريد الالكتروني', 'البريد', 'email']],
                'contact_no'   => ['label' => 'رقم التواصل', 'aliases' => ['رقم التواصل', 'الهاتف', 'الموبايل', 'contact_no', 'phone', 'mobile']],
                'address'      => ['label' => 'العنوان', 'aliases' => ['العنوان', 'address']],
            ],
            'widths' => [16, 18, 18, 18, 12, 16, 16, 18, 28, 18, 32],
        ],
        'offerings' => [
            'sheet' => 'جدول_الفصول',
            'label' => 'جدول الفصول (الشُعب)',
            'sheet_aliases' => ['جدول_الفصول', 'جدول الفصول', 'الفصول', 'الشعب', 'offerings', 'offering', 'schedule'],
            'columns' => [
                'subject_code' => ['label' => 'رمز المقرر *', 'aliases' => ['رمز المقرر', 'رمز المقرر *', 'المقرر', 'subject_code', 'code']],
                'section'      => ['label' => 'الشعبة *', 'aliases' => ['الشعبة', 'الشعبة *', 'section']],
                'days'         => ['label' => 'الأيام *', 'aliases' => ['الأيام', 'الأيام *', 'الايام', 'days']],
                'time_start'   => ['label' => 'وقت البداية *', 'aliases' => ['وقت البداية', 'وقت البداية *', 'البداية', 'time_start', 'start_time']],
                'time_end'     => ['label' => 'وقت النهاية *', 'aliases' => ['وقت النهاية', 'وقت النهاية *', 'النهاية', 'time_end', 'end_time']],
                'room'         => ['label' => 'القاعة *', 'aliases' => ['القاعة', 'القاعة *', 'room']],
                'instructor'   => ['label' => 'استاذ المقرر', 'aliases' => ['استاذ المقرر', 'أستاذ المقرر', 'المدرّس', 'المدرس', 'instructor']],
                'capacity'     => ['label' => 'السعة', 'aliases' => ['السعة', 'capacity']],
                'school_year'  => ['label' => 'العام الدراسي', 'aliases' => ['العام الدراسي', 'school_year']],
                'semester'     => ['label' => 'الفصل الدراسي', 'aliases' => ['الفصل الدراسي', 'الفصل', 'semester']],
            ],
            'widths' => [16, 30, 26, 15, 15, 16, 24, 12, 16, 18],
        ],
        'enrollments' => [
            'sheet' => 'التسجيلات',
            'label' => 'تسجيل الطلاب في المقررات',
            'sheet_aliases' => ['التسجيلات', 'تسجيل الطلاب', 'enrollments', 'enrollment'],
            'columns' => [
                'student_no'   => ['label' => 'رقم الطالب *', 'aliases' => ['رقم الطالب', 'رقم الطالب *', 'student_no']],
                'subject_code' => ['label' => 'رمز المقرر *', 'aliases' => ['رمز المقرر', 'رمز المقرر *', 'المقرر', 'subject_code', 'code']],
                'section'      => ['label' => 'الشعبة *', 'aliases' => ['الشعبة', 'الشعبة *', 'section']],
            ],
            'widths' => [18, 18, 30],
        ],
    ];
}

/**
 * Build workbook sheets for either an empty template (with instructions) or full DB export.
 */
function build_excel_workbook(bool $withCurrentData = false): array
{
    $schema = import_schema();
    $term = current_term();
    $sheets = [];

    // Instructions sheet first (ignored automatically during import)
    $instructionsRows = [
        ['دليل استخدام ملف استيراد البيانات - نظام تسجيل الطلاب', 'القيمة / الشرح'],
        ['الفصل الدراسي الحالي في النظام', term_label($term) . ' (' . $term['school_year'] . ' / ' . $term['semester'] . ')'],
        ['ملاحظة مهمة', 'الأعمدة المنتهية بعلامة (*) مطلوبة. لا تغيّر أسماء أوراق العمل أو صف العناوين الأول.'],
        ['ترتيب المعالجة التلقائي', 'يتم استيراد الأوراق تلقائياً بالترتيب: البرامج ← المقررات ← الطلاب ← جدول_الفصول ← التسجيلات.'],
        ['الأوراق الفارغة', 'يمكنك تعبئة الورقة التي تريدها فقط وترك باقي الأوراق فارغة دون حذفها.'],
        ['', ''],
        ['تفاصيل كل ورقة والقيم المقبولة:', ''],
        ['1) البرامج', 'رمز البرنامج (مثل: تكنولوجيا التعليم)، اسم البرنامج (مثل: برنامج تكنولوجيا التعليم).'],
        ['2) المقررات', 'الرمز (IT 102)، الاسم، نظري (0-6)، عملي (0-6)، رمز البرنامج (اتركه فارغاً أو اكتب «عام» للمتطلب العام)، المستوى (1-4)، الفصل (الفصل الأول / الفصل الثاني / الفصل الصيفي أو 1st Semester / 2nd Semester / Summer).'],
        ['3) الطلاب', 'رقم الطالب (اتركه فارغاً للتوليد التلقائي)، الاسم الأول، الأوسط، العائلة، الجنس (ذكر/أنثى أو Male/Female)، تاريخ الميلاد (YYYY-MM-DD مثل 2007-03-14)، رمز البرنامج، المستوى (1-4)، البريد، رقم التواصل، العنوان.'],
        ['4) جدول_الفصول', 'رمز المقرر، الشعبة (' . implode(' / ', available_sections()) . ')، الأيام (' . implode('، ', week_days()) . ' مثل: الاحد، الثلاثاء)، وقت البداية (08:00)، وقت النهاية (09:30)، القاعة، استاذ المقرر، السعة (1-200)، العام الدراسي والفصل (اختياريان، الافتراضي الفصل الحالي).'],
        ['5) التسجيلات', 'رقم الطالب، رمز المقرر، الشعبة (يتم التسجيل في الفصل الدراسي الحالي مع التحقق من السعة والتعارضات والمتطلبات وحد الساعات ' . MIN_UNITS . '-' . MAX_UNITS . ').'],
    ];

    $sheets[] = [
        'name' => 'التعليمات',
        'rows' => $instructionsRows,
        'header_rows' => 1,
        'hint_rows' => [6],
        'col_widths' => [34, 95],
        'rtl' => true,
    ];

    if ($withCurrentData) {
        $pdo = db();

        $programs = $pdo->query('SELECT code, name FROM programs ORDER BY code')->fetchAll();
        $programRows = [array_column($schema['programs']['columns'], 'label')];
        foreach ($programs as $p) {
            $programRows[] = [$p['code'], $p['name']];
        }

        $subjects = $pdo->query(
            'SELECT s.code, s.title, s.lec_units, s.lab_units, COALESCE(p.code, "عام") AS program_code, s.year_level, s.semester
             FROM subjects s LEFT JOIN programs p ON p.id = s.program_id ORDER BY s.year_level, s.semester, s.code'
        )->fetchAll();
        $subjectRows = [array_column($schema['subjects']['columns'], 'label')];
        foreach ($subjects as $s) {
            $subjectRows[] = [
                $s['code'], $s['title'], (int) $s['lec_units'], (int) $s['lab_units'],
                $s['program_code'], (int) $s['year_level'], semester_label($s['semester']),
            ];
        }

        $students = $pdo->query(
            'SELECT st.student_no, st.first_name, st.middle_name, st.last_name, st.gender, st.birthdate,
                    p.code AS program_code, st.year_level, st.email, st.contact_no, st.address
             FROM students st JOIN programs p ON p.id = st.program_id ORDER BY st.student_no'
        )->fetchAll();
        $studentRows = [array_column($schema['students']['columns'], 'label')];
        foreach ($students as $st) {
            $studentRows[] = [
                $st['student_no'], $st['first_name'], $st['middle_name'], $st['last_name'],
                gender_label($st['gender']), $st['birthdate'], $st['program_code'],
                (int) $st['year_level'], $st['email'], $st['contact_no'], $st['address'],
            ];
        }

        $offerings = $pdo->prepare(
            'SELECT sub.code AS subject_code, o.section, o.days, o.time_start, o.time_end,
                    o.room, o.instructor, o.capacity, t.school_year, t.semester
             FROM offerings o
             JOIN subjects sub ON sub.id = o.subject_id
             JOIN terms t ON t.id = o.term_id
             WHERE o.term_id = ?
             ORDER BY sub.code, o.section'
        );
        $offerings->execute([$term['id']]);
        $offeringRows = [array_column($schema['offerings']['columns'], 'label')];
        foreach ($offerings->fetchAll() as $o) {
            $offeringRows[] = [
                $o['subject_code'], $o['section'], $o['days'],
                substr($o['time_start'], 0, 5), substr($o['time_end'], 0, 5),
                $o['room'], $o['instructor'], (int) $o['capacity'],
                $o['school_year'], semester_label($o['semester']),
            ];
        }

        $enrollments = $pdo->prepare(
            "SELECT st.student_no, sub.code AS subject_code, o.section
             FROM enrollments e
             JOIN students st ON st.id = e.student_id
             JOIN enrollment_subjects es ON es.enrollment_id = e.id
             JOIN offerings o ON o.id = es.offering_id
             JOIN subjects sub ON sub.id = o.subject_id
             WHERE e.term_id = ? AND e.status = 'enrolled'
             ORDER BY st.student_no, sub.code"
        );
        $enrollments->execute([$term['id']]);
        $enrollmentRows = [array_column($schema['enrollments']['columns'], 'label')];
        foreach ($enrollments->fetchAll() as $en) {
            $enrollmentRows[] = [$en['student_no'], $en['subject_code'], $en['section']];
        }

        $dataMap = [
            'programs'    => $programRows,
            'subjects'    => $subjectRows,
            'students'    => $studentRows,
            'offerings'   => $offeringRows,
            'enrollments' => $enrollmentRows,
        ];
    } else {
        // Clean blank template with headers + optional comment example row starting with '#'
        $dataMap = [
            'programs' => [
                array_column($schema['programs']['columns'], 'label'),
                ['# مثال: تكنولوجيا التعليم', 'برنامج تكنولوجيا التعليم'],
            ],
            'subjects' => [
                array_column($schema['subjects']['columns'], 'label'),
                ['# مثال: IT 105', 'برمجة الويب', 2, 1, 'تكنولوجيا التعليم', 1, 'الفصل الثاني'],
            ],
            'students' => [
                array_column($schema['students']['columns'], 'label'),
                ['# مثال: 2026-00099', 'أحمد', 'محمد', 'علي', 'ذكر', '2007-05-10', 'تكنولوجيا التعليم', 1, 'ahmed@example.com', '01012345678', 'المنيا'],
            ],
            'offerings' => [
                array_column($schema['offerings']['columns'], 'label'),
                ['# مثال: IT 102', 'شعبة اخصائي تكنولوجيا التعليم', 'الاحد، الثلاثاء', '10:00', '11:30', 'CL-3', 'د. أحمد حسن', 40, $term['school_year'], semester_label($term['semester'])],
            ],
            'enrollments' => [
                array_column($schema['enrollments']['columns'], 'label'),
                ['# مثال: 2026-00016', 'IT 102', 'شعبة معلم حاسب الي'],
            ],
        ];
    }

    foreach ($schema as $key => $meta) {
        $rows = $dataMap[$key];
        $sheets[] = [
            'name' => $meta['sheet'],
            'rows' => $rows,
            'header_rows' => 1,
            'hint_rows' => $withCurrentData ? [] : [1],
            'col_widths' => $meta['widths'],
            'rtl' => true,
        ];
    }

    return $sheets;
}

/**
 * Import an uploaded .xlsx file into the database.
 *
 * @param string $filePath Path to uploaded .xlsx temp file
 * @param string $scope    'auto' or one of: programs, subjects, students, offerings, enrollments
 * @param string $mode     'skip' (insert new only) | 'update' (insert + update existing)
 * @return array{results: array, totals: array{inserted: int, updated: int, skipped: int, errors: int}}
 */
function import_excel_file(string $filePath, string $scope = 'auto', string $mode = 'update'): array
{
    $rawSheets = xlsx_read($filePath);
    $schema = import_schema();
    $matchedSheets = [];

    if ($scope !== 'auto' && isset($schema[$scope])) {
        // Explicit target entity selected by user
        $targetRows = null;
        foreach ($rawSheets as $sheetName => $rows) {
            if (import_match_sheet($sheetName, $schema[$scope]['sheet_aliases'])) {
                $targetRows = $rows;
                break;
            }
        }
        if ($targetRows === null) {
            // Fallback: pick first non-instruction sheet
            foreach ($rawSheets as $sheetName => $rows) {
                if (!import_is_instruction_sheet($sheetName)) {
                    $targetRows = $rows;
                    break;
                }
            }
        }
        if ($targetRows !== null) {
            $matchedSheets[$scope] = ['name' => $schema[$scope]['sheet'], 'rows' => $targetRows];
        }
    } else {
        // Auto-match sheets in dependency order
        foreach ($schema as $entity => $meta) {
            foreach ($rawSheets as $sheetName => $rows) {
                if (import_match_sheet($sheetName, $meta['sheet_aliases'])) {
                    $matchedSheets[$entity] = ['name' => $sheetName, 'rows' => $rows];
                    break;
                }
            }
        }
    }

    if (!$matchedSheets) {
        throw new RuntimeException('لم تتطابق أوراق العمل في الملف مع أوراق القالب (البرامج، المقررات، الطلاب، جدول_الفصول، التسجيلات). استخدم قالب الموقع أو اختر نوع البيانات يدوياً.');
    }

    $results = [];
    $totals = ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];

    foreach ($schema as $entity => $meta) {
        if (!isset($matchedSheets[$entity])) {
            continue;
        }
        $sheetData = $matchedSheets[$entity];
        $res = match ($entity) {
            'programs'    => import_programs_sheet($sheetData['rows'], $mode),
            'subjects'    => import_subjects_sheet($sheetData['rows'], $mode),
            'students'    => import_students_sheet($sheetData['rows'], $mode),
            'offerings'   => import_offerings_sheet($sheetData['rows'], $mode),
            'enrollments' => import_enrollments_sheet($sheetData['rows'], $mode),
        };
        $res['label'] = $meta['label'];
        $res['sheet'] = $sheetData['name'];
        $results[$entity] = $res;

        $totals['inserted'] += $res['inserted'];
        $totals['updated']  += $res['updated'];
        $totals['skipped']  += $res['skipped'];
        $totals['errors']   += count($res['errors']);
    }

    return ['results' => $results, 'totals' => $totals];
}

/* ---------------- Sheet & Header Matching Helpers ---------------- */

function import_norm(string $text): string
{
    $t = trim(str_replace('*', '', $text));
    $t = preg_replace('/\s+/u', ' ', $t);
    return mb_strtolower($t);
}

function import_match_sheet(string $name, array $aliases): bool
{
    $norm = import_norm(str_replace('_', ' ', $name));
    foreach ($aliases as $a) {
        if ($norm === import_norm(str_replace('_', ' ', $a))) {
            return true;
        }
    }
    return false;
}

function import_is_instruction_sheet(string $name): bool
{
    $norm = import_norm($name);
    return in_array($norm, ['التعليمات', 'instructions', 'guide', 'readme'], true);
}

/**
 * Map row 0 headers to canonical field names.
 *
 * @return array{map: array<string, int>, rows: array<int, array{row_num: int, data: array<string, string>}>}
 */
function import_extract_rows(array $rows, string $entity): array
{
    $schema = import_schema()[$entity];
    if (!$rows) {
        return ['map' => [], 'rows' => []];
    }

    $headerRow = array_shift($rows);
    $colMap = [];

    foreach ($headerRow as $idx => $cell) {
        $normCell = import_norm((string) $cell);
        if ($normCell === '') {
            continue;
        }
        foreach ($schema['columns'] as $field => $def) {
            if (isset($colMap[$field])) {
                continue;
            }
            foreach ($def['aliases'] as $alias) {
                if ($normCell === import_norm($alias)) {
                    $colMap[$field] = $idx;
                    break 2;
                }
            }
        }
    }

    // If header names didn't match at all, fall back to positional order if column count looks right
    if (!$colMap) {
        throw new RuntimeException("تعذر التعرف على عناوين الأعمدة في ورقة «{$schema['sheet']}». تأكد من استخدام صف العناوين من القالب.");
    }

    $parsed = [];
    foreach ($rows as $i => $raw) {
        $rowNum = $i + 2; // 1-based Excel row number (header was row 1)
        $firstNonEmpty = '';
        foreach ($raw as $v) {
            if (trim((string) $v) !== '') {
                $firstNonEmpty = trim((string) $v);
                break;
            }
        }
        if ($firstNonEmpty === '' || str_starts_with($firstNonEmpty, '#')) {
            continue; // skip empty or example/comment rows
        }

        $record = [];
        foreach ($schema['columns'] as $field => $def) {
            $idx = $colMap[$field] ?? null;
            $record[$field] = $idx !== null ? trim((string) ($raw[$idx] ?? '')) : '';
        }
        $parsed[] = ['row_num' => $rowNum, 'data' => $record];
    }

    return ['map' => $colMap, 'rows' => $parsed];
}

/* ---------------- Value Parsers ---------------- */

function import_parse_semester(string $val): ?string
{
    $v = import_norm($val);
    return match ($v) {
        '1st semester', '1st', 'first', '1', 'الفصل الأول', 'الفصل الاول', 'الأول', 'الاول', 'ترم أول', 'ترم اول' => '1st Semester',
        '2nd semester', '2nd', 'second', '2', 'الفصل الثاني', 'الفصل الثانى', 'الثاني', 'الثانى', 'ترم ثاني', 'ترم ثانى' => '2nd Semester',
        'summer', '3', 'الفصل الصيفي', 'الفصل الصيفى', 'الصيفي', 'الصيفى', 'صيفي', 'صيفى' => 'Summer',
        default => null,
    };
}

function import_parse_gender(string $val): ?string
{
    $v = import_norm($val);
    return match ($v) {
        'male', 'm', 'ذكر', 'ولد' => 'Male',
        'female', 'f', 'أنثى', 'انثى', 'انثي', 'أنثي', 'بنت' => 'Female',
        default => null,
    };
}

function import_parse_date(string $val): ?string
{
    $val = trim($val);
    if ($val === '') {
        return null;
    }
    if (is_numeric($val) && (float) $val > 1000) {
        return xlsx_serial_to_string((float) $val, 'date');
    }
    $val = str_replace(['/', '.'], '-', $val);
    if (valid_date($val)) {
        return $val;
    }
    foreach (['!d-m-Y', '!m-d-Y', '!Y-n-j', '!j-n-Y'] as $fmt) {
        $d = DateTime::createFromFormat($fmt, $val);
        $err = DateTime::getLastErrors();
        $hasErr = is_array($err) && ($err['warning_count'] > 0 || $err['error_count'] > 0);
        if ($d && !$hasErr && (int) $d->format('Y') >= 1900 && (int) $d->format('Y') <= 2100) {
            return $d->format('Y-m-d');
        }
    }
    return null;
}

function import_parse_time(string $val): ?string
{
    $val = trim($val);
    if ($val === '') {
        return null;
    }
    if (is_numeric($val) && (float) $val >= 0 && (float) $val < 1) {
        return xlsx_serial_to_string((float) $val, 'time') . ':00';
    }
    if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $val, $m)) {
        $h = (int) $m[1];
        $i = (int) $m[2];
        $s = isset($m[3]) ? (int) $m[3] : 0;
        if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59 && $s >= 0 && $s <= 59) {
            return sprintf('%02d:%02d:%02d', $h, $i, $s);
        }
    }
    $ts = strtotime($val);
    if ($ts !== false) {
        return date('H:i:00', $ts);
    }
    return null;
}

function import_empty_result(): array
{
    return ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
}

function import_norm_program_key(string $val): string
{
    $norm = import_norm($val);
    return str_replace(['أ', 'إ', 'آ', 'ى'], ['ا', 'ا', 'ا', 'ي'], $norm);
}

/**
 * Map normalized program codes AND program names to their database IDs.
 *
 * @return array<string, int>
 */
function import_program_map(): array
{
    $map = [];
    foreach (programs() as $p) {
        $id = (int) $p['id'];
        $map[import_norm_program_key($p['code'])] = $id;
        $map[import_norm_program_key($p['name'])] = $id;
    }
    return $map;
}

/* ---------------- Entity Importers ---------------- */

function import_programs_sheet(array $rows, string $mode): array
{
    $res = import_empty_result();
    $extracted = import_extract_rows($rows, 'programs');
    $pdo = db();

    $findStmt = $pdo->prepare('SELECT id, name FROM programs WHERE code = ?');
    $insStmt = $pdo->prepare('INSERT INTO programs (code, name) VALUES (?, ?)');
    $updStmt = $pdo->prepare('UPDATE programs SET name = ? WHERE id = ?');

    foreach ($extracted['rows'] as $item) {
        $rowNum = $item['row_num'];
        $d = $item['data'];
        $code = strtoupper($d['code']);
        $name = $d['name'];

        if ($code === '' || mb_strlen($code) > 20 || !preg_match('/^[\p{L}\p{N} _-]{2,20}$/u', $code)) {
            $res['errors'][] = "صف {$rowNum}: رمز البرنامج غير صالح (من 2 إلى 20 حرفاً/رقماً).";
            continue;
        }
        if ($name === '' || mb_strlen($name) > 120) {
            $res['errors'][] = "صف {$rowNum}: اسم البرنامج مطلوب (120 حرفاً كحد أقصى).";
            continue;
        }

        $findStmt->execute([$code]);
        $existing = $findStmt->fetch();
        if ($existing) {
            if ($mode === 'update') {
                $updStmt->execute([$name, $existing['id']]);
                $res['updated']++;
            } else {
                $res['skipped']++;
            }
        } else {
            $insStmt->execute([$code, $name]);
            $res['inserted']++;
        }
    }

    return $res;
}

function import_subjects_sheet(array $rows, string $mode): array
{
    $res = import_empty_result();
    $extracted = import_extract_rows($rows, 'subjects');
    $pdo = db();

    $progMap = import_program_map();

    $findStmt = $pdo->prepare('SELECT id FROM subjects WHERE code = ?');
    $insStmt = $pdo->prepare('INSERT INTO subjects (code, title, lec_units, lab_units, program_id, year_level, semester) VALUES (?,?,?,?,?,?,?)');
    $updStmt = $pdo->prepare('UPDATE subjects SET title=?, lec_units=?, lab_units=?, program_id=?, year_level=?, semester=? WHERE id=?');

    foreach ($extracted['rows'] as $item) {
        $rowNum = $item['row_num'];
        $d = $item['data'];
        $code = mb_strtoupper($d['code'], 'UTF-8');
        $title = $d['title'];
        $lec = $d['lec_units'] === '' ? -1 : (int) $d['lec_units'];
        $lab = $d['lab_units'] === '' ? 0 : (int) $d['lab_units'];
        $year = (int) $d['year_level'];
        $sem = import_parse_semester($d['semester']);

        $rowErrors = [];
        if (!preg_match('/^[A-Z0-9 \-]{2,20}$/', $code)) {
            $rowErrors[] = 'رمز المقرر يجب أن يكون من 2 إلى 20 حرفاً إنجليزياً أو رقماً';
        }
        if ($title === '' || mb_strlen($title) > 150) {
            $rowErrors[] = 'اسم المقرر مطلوب (150 حرفاً كحد أقصى)';
        }
        if (!is_numeric($d['lec_units']) || ($d['lab_units'] !== '' && !is_numeric($d['lab_units'])) || $lec < 0 || $lab < 0 || ($lec + $lab) < 1 || ($lec + $lab) > 6) {
            $rowErrors[] = 'مجموع الساعات (نظري + عملي) يجب أن يكون من 1 إلى 6';
        }
        if (!in_array($year, [1, 2, 3, 4], true)) {
            $rowErrors[] = 'المستوى الدراسي يجب أن يكون من 1 إلى 4';
        }
        if ($sem === null) {
            $rowErrors[] = 'الفصل الدراسي غير معروف';
        }

        $progKey = import_norm_program_key($d['program_code']);
        $programId = null;
        if ($progKey !== '' && !in_array(import_norm($d['program_code']), ['عام', 'متطلبات عامة', 'all', 'general', 'none', '-'], true)) {
            if (!isset($progMap[$progKey])) {
                $rowErrors[] = "البرنامج «{$d['program_code']}» غير موجود";
            } else {
                $programId = $progMap[$progKey];
            }
        }

        if ($rowErrors) {
            $res['errors'][] = "صف {$rowNum} ({$code}): " . implode('؛ ', $rowErrors) . '.';
            continue;
        }

        $findStmt->execute([$code]);
        $existingId = $findStmt->fetchColumn();
        if ($existingId) {
            if ($mode === 'update') {
                $updStmt->execute([$title, $lec, $lab, $programId, $year, $sem, $existingId]);
                $res['updated']++;
            } else {
                $res['skipped']++;
            }
        } else {
            $insStmt->execute([$code, $title, $lec, $lab, $programId, $year, $sem]);
            $res['inserted']++;
        }
    }

    return $res;
}

function import_students_sheet(array $rows, string $mode): array
{
    $res = import_empty_result();
    $extracted = import_extract_rows($rows, 'students');
    $pdo = db();
    $termYear = substr(current_term()['school_year'], 0, 4);

    $progMap = import_program_map();

    $findStmt = $pdo->prepare('SELECT id FROM students WHERE student_no = ?');
    $insStmt = $pdo->prepare(
        'INSERT INTO students (student_no, last_name, first_name, middle_name, gender, birthdate, program_id, year_level, email, contact_no, address)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)'
    );
    $updNoStmt = $pdo->prepare('UPDATE students SET student_no = ? WHERE id = ?');
    $updStmt = $pdo->prepare(
        'UPDATE students SET last_name=?, first_name=?, middle_name=?, gender=?, birthdate=?, program_id=?, year_level=?, email=?, contact_no=?, address=? WHERE id=?'
    );

    foreach ($extracted['rows'] as $item) {
        $rowNum = $item['row_num'];
        $d = $item['data'];
        $studentNo = $d['student_no'];
        $first = $d['first_name'];
        $middle = $d['middle_name'];
        $last = $d['last_name'];
        $gender = import_parse_gender($d['gender']);
        $birth = import_parse_date($d['birthdate']);
        $progKey = import_norm_program_key($d['program_code']);
        $year = (int) $d['year_level'];
        $email = $d['email'];
        $contact = $d['contact_no'];
        $address = $d['address'];

        $rowErrors = [];
        if ($studentNo !== '' && mb_strlen($studentNo) > 20) {
            $rowErrors[] = 'رقم الطالب يتجاوز 20 حرفاً';
        }
        if ($first === '' || $last === '') {
            $rowErrors[] = 'الاسم الأول واسم العائلة مطلوبان';
        }
        if (mb_strlen($first) > 60 || mb_strlen($middle) > 60 || mb_strlen($last) > 60) {
            $rowErrors[] = 'الاسم يتجاوز 60 حرفاً';
        }
        if ($gender === null) {
            $rowErrors[] = 'الجنس يجب أن يكون ذكر/أنثى أو Male/Female';
        }
        if ($birth === null) {
            $rowErrors[] = 'تاريخ الميلاد غير صالح (استخدم YYYY-MM-DD)';
        } elseif (age_on($birth) < 15 || age_on($birth) > 80) {
            $rowErrors[] = 'عمر الطالب يجب أن يكون بين 15 و80 سنة';
        }
        if (!isset($progMap[$progKey])) {
            $rowErrors[] = "البرنامج «{$d['program_code']}» غير موجود";
        }
        if (!in_array($year, [1, 2, 3, 4], true)) {
            $rowErrors[] = 'المستوى الدراسي يجب أن يكون من 1 إلى 4';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $rowErrors[] = 'البريد الإلكتروني غير صالح';
        }
        if ($contact !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $contact)) {
            $rowErrors[] = 'رقم التواصل غير صالح';
        }
        if (mb_strlen($address) > 255) {
            $rowErrors[] = 'العنوان يتجاوز 255 حرفاً';
        }

        if ($rowErrors) {
            $res['errors'][] = "صف {$rowNum}: " . implode('؛ ', $rowErrors) . '.';
            continue;
        }

        $existingId = false;
        if ($studentNo !== '') {
            $findStmt->execute([$studentNo]);
            $existingId = $findStmt->fetchColumn();
        }

        if ($existingId) {
            if ($mode === 'update') {
                $updStmt->execute([
                    $last, $first, $middle, $gender, $birth,
                    $progMap[$progKey], $year, $email, $contact, $address, $existingId
                ]);
                $res['updated']++;
            } else {
                $res['skipped']++;
            }
        } else {
            $pdo->beginTransaction();
            try {
                $tempNo = $studentNo !== '' ? $studentNo : ('TMP-' . bin2hex(random_bytes(6)));
                $insStmt->execute([
                    $tempNo, $last, $first, $middle, $gender, $birth,
                    $progMap[$progKey], $year, $email, $contact, $address
                ]);
                if ($studentNo === '') {
                    $newId = (int) $pdo->lastInsertId();
                    $updNoStmt->execute([sprintf('%s-%05d', $termYear, $newId), $newId]);
                }
                $pdo->commit();
                $res['inserted']++;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $res['errors'][] = "صف {$rowNum}: تعذر الحفظ ({$e->getMessage()}).";
            }
        }
    }

    return $res;
}

function import_offerings_sheet(array $rows, string $mode): array
{
    $res = import_empty_result();
    $extracted = import_extract_rows($rows, 'offerings');
    $pdo = db();
    $curTerm = current_term();

    $subjectsMap = [];
    foreach ($pdo->query('SELECT id, code FROM subjects')->fetchAll() as $s) {
        $subjectsMap[strtoupper($s['code'])] = (int) $s['id'];
    }

    $termsMap = [];
    foreach ($pdo->query('SELECT id, school_year, semester FROM terms')->fetchAll() as $t) {
        $termsMap[$t['school_year'] . '|' . $t['semester']] = (int) $t['id'];
    }

    $sectionMap = [];
    foreach (available_sections() as $sec) {
        $sectionMap[import_norm_program_key($sec)] = $sec;
    }

    $findStmt = $pdo->prepare('SELECT id FROM offerings WHERE term_id = ? AND subject_id = ? AND section = ?');
    $insStmt = $pdo->prepare('INSERT INTO offerings (term_id, subject_id, section, days, time_start, time_end, room, instructor, capacity) VALUES (?,?,?,?,?,?,?,?,?)');
    $updStmt = $pdo->prepare('UPDATE offerings SET days=?, time_start=?, time_end=?, room=?, instructor=?, capacity=? WHERE id=?');

    foreach ($extracted['rows'] as $item) {
        $rowNum = $item['row_num'];
        $d = $item['data'];
        $subCode = strtoupper($d['subject_code']);
        $rawSection = trim($d['section']);
        $section = $sectionMap[import_norm_program_key($rawSection)] ?? $rawSection;
        $days = $d['days'];
        $parsedDays = parse_days($days);
        $start = import_parse_time($d['time_start']);
        $end = import_parse_time($d['time_end']);
        $room = $d['room'];
        $instructor = $d['instructor'] !== '' ? $d['instructor'] : 'TBA';
        $capacity = $d['capacity'] === '' ? 40 : (int) $d['capacity'];

        $termId = (int) $curTerm['id'];
        $rowErrors = [];

        if ($d['school_year'] !== '' || $d['semester'] !== '') {
            $sy = $d['school_year'] !== '' ? $d['school_year'] : $curTerm['school_year'];
            $sem = $d['semester'] !== '' ? import_parse_semester($d['semester']) : $curTerm['semester'];
            if ($sem === null || !isset($termsMap[$sy . '|' . $sem])) {
                $rowErrors[] = "الفصل الدراسي ({$sy} - {$d['semester']}) غير موجود في الإعدادات";
            } else {
                $termId = $termsMap[$sy . '|' . $sem];
            }
        }

        if (!isset($subjectsMap[$subCode])) {
            $rowErrors[] = "المقرر «{$d['subject_code']}» غير موجود";
        }
        if ($section === '' || mb_strlen($section) > 60) {
            $rowErrors[] = 'الشعبة غير صالحة (60 حرفاً كحد أقصى)';
        }
        if ($parsedDays === null) {
            $rowErrors[] = 'الأيام غير صالحة (استخدم: ' . implode('، ', week_days()) . ' مثل: الاحد، الثلاثاء)';
        } else {
            $days = format_days($parsedDays);
        }
        if ($start === null || $end === null || $start >= $end) {
            $rowErrors[] = 'وقت البداية والنهاية غير صالح (يجب أن يكون النهاية بعد البداية)';
        }
        if ($room === '' || mb_strlen($room) > 30) {
            $rowErrors[] = 'القاعة مطلوبة (30 حرفاً كحد أقصى)';
        }
        if ($capacity < 1 || $capacity > 200) {
            $rowErrors[] = 'السعة يجب أن تكون بين 1 و200';
        }

        if ($rowErrors) {
            $res['errors'][] = "صف {$rowNum} ({$subCode} {$section}): " . implode('؛ ', $rowErrors) . '.';
            continue;
        }

        $subjectId = $subjectsMap[$subCode];
        $findStmt->execute([$termId, $subjectId, $section]);
        $existingId = (int) ($findStmt->fetchColumn() ?: 0);

        if ($existingId && $mode === 'skip') {
            $res['skipped']++;
            continue;
        }

        if ($existingId) {
            $cur = offerings_query('o.id = ?', [$existingId])[0] ?? null;
            if ($cur && $capacity < (int) $cur['enrolled']) {
                $res['errors'][] = "صف {$rowNum}: السعة ({$capacity}) أقل من عدد المسجّلين حالياً ({$cur['enrolled']}).";
                continue;
            }
        }

        // Room conflict check
        $conflict = false;
        $candidate = ['days' => $days, 'time_start' => $start, 'time_end' => $end];
        foreach (offerings_query('o.term_id = ? AND o.room = ? AND o.id <> ?', [$termId, $room, $existingId]) as $other) {
            if (schedules_conflict($candidate, $other)) {
                $res['errors'][] = "صف {$rowNum}: تعارض في القاعة {$room} مع {$other['code']} {$other['section']} (" . fmt_sched($other) . ').';
                $conflict = true;
                break;
            }
        }
        if ($conflict) {
            continue;
        }

        if ($existingId) {
            $updStmt->execute([$days, $start, $end, $room, $instructor, $capacity, $existingId]);
            $res['updated']++;
        } else {
            $insStmt->execute([$termId, $subjectId, $section, $days, $start, $end, $room, $instructor, $capacity]);
            $res['inserted']++;
        }
    }

    return $res;
}

function import_enrollments_sheet(array $rows, string $mode): array
{
    $res = import_empty_result();
    $extracted = import_extract_rows($rows, 'enrollments');
    $pdo = db();
    $term = current_term();

    $studentsMap = [];
    foreach ($pdo->query('SELECT id, student_no FROM students')->fetchAll() as $st) {
        $studentsMap[$st['student_no']] = (int) $st['id'];
    }

    $offeringsMap = [];
    foreach (offerings_query('o.term_id = ?', [$term['id']]) as $o) {
        $offeringsMap[strtoupper($o['code']) . '|' . import_norm_program_key($o['section'])] = (int) $o['id'];
    }

    // Group offerings by student_no
    $grouped = [];
    foreach ($extracted['rows'] as $item) {
        $rowNum = $item['row_num'];
        $d = $item['data'];
        $studentNo = $d['student_no'];
        $subCode = strtoupper($d['subject_code']);
        $section = trim($d['section']);

        if (!isset($studentsMap[$studentNo])) {
            $res['errors'][] = "صف {$rowNum}: رقم الطالب «{$studentNo}» غير موجود.";
            continue;
        }
        $key = $subCode . '|' . import_norm_program_key($section);
        if (!isset($offeringsMap[$key])) {
            $res['errors'][] = "صف {$rowNum}: الفصل «{$subCode} - {$section}» غير مطروح في الفصل الدراسي الحالي.";
            continue;
        }

        $grouped[$studentNo][] = ['row_num' => $rowNum, 'offering_id' => $offeringsMap[$key]];
    }

    $enCheck = $pdo->prepare("SELECT id FROM enrollments WHERE student_id = ? AND term_id = ? AND status = 'enrolled'");

    foreach ($grouped as $studentNo => $items) {
        $studentId = $studentsMap[$studentNo];
        $offeringIds = array_values(array_unique(array_column($items, 'offering_id')));

        $enCheck->execute([$studentId, $term['id']]);
        $existingEnId = $enCheck->fetchColumn();

        if ($existingEnId) {
            if ($mode === 'skip') {
                $res['skipped']++;
                continue;
            }
            $currentIds = array_column(enrollment_offerings((int) $existingEnId), 'id');
            $toAdd = array_values(array_diff($offeringIds, $currentIds));
            if (!$toAdd) {
                $res['skipped']++;
                continue;
            }
            try {
                save_load($studentId, $toAdd, (int) $existingEnId);
                $res['updated']++;
            } catch (RuntimeException $e) {
                $res['errors'][] = "الطالب {$studentNo}: " . $e->getMessage();
            }
        } else {
            try {
                save_load($studentId, $offeringIds);
                $res['inserted']++;
            } catch (RuntimeException $e) {
                $res['errors'][] = "الطالب {$studentNo}: " . $e->getMessage();
            }
        }
    }

    return $res;
}
