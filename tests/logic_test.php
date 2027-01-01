<?php
// Unit tests for schedule conflicts, study-load rules and fee assessment.
// Run: php tests/logic_test.php
$_SERVER['SCRIPT_NAME'] = 'logic_test.php';
require __DIR__ . '/../config.php';

$pass = $fail = 0;
function check(string $name, $got, $expect = true): void
{
    global $pass, $fail;
    if ($got === $expect) {
        $pass++;
        echo "PASS $name\n";
    } else {
        $fail++;
        echo "FAIL $name\n  expected: " . var_export($expect, true) . "\n  got:      " . var_export($got, true) . "\n";
    }
}

check('parse_days MWF', parse_days('MWF'), ['M', 'W', 'F']);
check('parse_days TTh', parse_days('TTh'), ['T', 'Th']);
check('parse_days S', parse_days('S'), ['S']);
check('parse_days Th', parse_days('Th'), ['Th']);
check('parse_days rejects Tuesday typo TT', parse_days('TT'), null);
check('parse_days rejects unknown letter', parse_days('MWX'), null);
check('parse_days rejects repeated day', parse_days('MM'), null);
check('parse_days rejects empty', parse_days(''), null);

$mwMorning = ['days' => 'MW', 'time_start' => '08:00:00', 'time_end' => '09:30:00'];
$mwNext    = ['days' => 'MW', 'time_start' => '09:30:00', 'time_end' => '11:00:00'];
$mwOverlap = ['days' => 'MW', 'time_start' => '09:00:00', 'time_end' => '10:00:00'];
$tthSame   = ['days' => 'TTh', 'time_start' => '08:00:00', 'time_end' => '09:30:00'];
$mwf       = ['days' => 'MWF', 'time_start' => '08:00:00', 'time_end' => '09:00:00'];
check('back-to-back MW 8:00-9:30 and 9:30-11:00 do not conflict', schedules_conflict($mwMorning, $mwNext), false);
check('MW 8:00-9:30 overlaps MW 9:00-10:00', schedules_conflict($mwMorning, $mwOverlap), true);
check('same clock time on TTh does not conflict with MW', schedules_conflict($mwMorning, $tthSame), false);
check('MWF shares Monday with MW and conflicts when times overlap', schedules_conflict($mwMorning, $mwf), true);
check('back-to-back 8:00-9:00 and 9:00-10:00 do not conflict',
    schedules_conflict(['days' => 'M', 'time_start' => '08:00:00', 'time_end' => '09:00:00'],
                       ['days' => 'M', 'time_start' => '09:00:00', 'time_end' => '10:00:00']), false);

$it102a = ['id' => 1, 'subject_id' => 8, 'code' => 'IT 102', 'section' => 'BSIT 1-A', 'units' => 3,
           'days' => 'MW', 'time_start' => '08:00:00', 'time_end' => '09:30:00'];
$it102b = ['id' => 8, 'subject_id' => 8, 'code' => 'IT 102', 'section' => 'BSIT 1-B', 'units' => 3,
           'days' => 'MW', 'time_start' => '13:00:00', 'time_end' => '14:30:00'];
$cs102  = ['id' => 13, 'subject_id' => 11, 'code' => 'CS 102', 'section' => 'BSCS 1-A', 'units' => 3,
           'days' => 'MW', 'time_start' => '08:00:00', 'time_end' => '09:30:00'];
$pe102  = ['id' => 6, 'subject_id' => 6, 'code' => 'PE 102', 'section' => 'BSIT 1-A', 'units' => 2,
           'days' => 'S', 'time_start' => '08:00:00', 'time_end' => '10:00:00'];
$ge104  = ['id' => 4, 'subject_id' => 4, 'code' => 'GE 104', 'section' => 'BSIT 1-A', 'units' => 3,
           'days' => 'TTh', 'time_start' => '09:30:00', 'time_end' => '11:00:00'];

check('valid 3-unit + 3-unit load has no errors', check_load([$it102a, $ge104]), []);
$dup = check_load([$it102a, $it102b]);
check('same subject in two sections is rejected', str_contains($dup[0] ?? '', 'IT 102') && str_contains($dup[0] ?? '', 'مرتين'), true);
$conf = check_load([$it102a, $cs102]);
check('schedule conflict is reported', str_contains($conf[0] ?? '', 'تعارض في الجدول'), true);
check('2 units is below the minimum load', check_load([$pe102])[0] ?? '', 'يجب اختيار 3 عدد الساعاتعلى الأقل.');

$heavy = [];
for ($i = 0; $i < 9; $i++) {
    $h = sprintf('%02d', 8 + $i);
    $heavy[] = ['subject_id' => 100 + $i, 'code' => "X$i", 'section' => 'A', 'units' => 3,
                'days' => 'F', 'time_start' => "$h:00:00", 'time_end' => sprintf('%02d:00:00', 9 + $i)];
}
$over = check_load($heavy);
check('27 units is over the maximum load', (bool) array_filter($over, fn($m) => str_contains($m, 'يتجاوز الحد الأقصى')), true);

$term = ['tuition_per_unit' => 520, 'misc_fee' => 3800, 'lab_fee' => 1200];
$load = [
    ['units' => 3, 'lab_units' => 1],
    ['units' => 3, 'lab_units' => 0],
    ['units' => 3, 'lab_units' => 1],
    ['units' => 3, 'lab_units' => 0],
    ['units' => 3, 'lab_units' => 0],
    ['units' => 2, 'lab_units' => 0],
    ['units' => 3, 'lab_units' => 0],
];
$a = assessment($load, $term);
check('assessment units', $a['units'], 20);
check('assessment lab subjects', $a['labs'], 2);
check('assessment tuition 20 x 520', $a['tuition'], 10400.0);
check('assessment lab 2 x 1200', $a['lab'], 2400.0);
check('assessment misc', $a['misc'], 3800.0);
check('assessment total', $a['total'], 16600.0);
check('empty load has zero miscellaneous fee', assessment([], $term)['misc'], 0.0);
check('empty load total is 0', assessment([], $term)['total'], 0.0);

check('csv_safe leaves normal text', csv_safe('Dela Cruz'), 'Dela Cruz');
check('csv_safe prefixes = with a quote', csv_safe('=CMD()'), "'=CMD()");
check('csv_safe prefixes +', csv_safe('+1-555'), "'+1-555");
check('valid_date accepts a real date', valid_date('2007-03-14'), true);
check('valid_date rejects Feb 30', valid_date('2007-02-30'), false);
check('valid_date rejects swapped format', valid_date('14-03-2007'), false);
check('age_on 2007-03-14 as of 2026-11-18 is 19', age_on('2007-03-14', '2026-11-18'), 19);
check('full_name with middle name', full_name(['last_name' => 'Dela Cruz', 'first_name' => 'Juan', 'middle_name' => 'Santos']), 'Juan Santos Dela Cruz');
check('full_name without middle name', full_name(['last_name' => 'Reyes', 'first_name' => 'Angelica', 'middle_name' => '']), 'Angelica Reyes');
check('money formats with two decimals', money(16600), CURRENCY . '16,600.00');
check('term_label', term_label(['semester' => '2nd Semester', 'school_year' => '2026-2027']), 'الفصل الثاني، العام الدراسي 2026-2027');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
