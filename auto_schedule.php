<?php
/**
 * Feature 2: Auto-schedule Generator for First-Year Students
 * Generates a conflict-free schedule automatically.
 * Student can preview before confirming enrollment.
 */
require 'config.php';
require_login();
$term = current_term();
$student = find_student((int) ($_GET['student_id'] ?? 0));
if (!$student) {
    http_response_code(404);
    exit('الطالب غير موجود.');
}

// Verify student is not already enrolled this term
$s = db()->prepare("SELECT id FROM enrollments WHERE student_id = ? AND term_id = ? AND status = 'enrolled'");
$s->execute([$student['id'], $term['id']]);
if ($existing = $s->fetchColumn()) {
    flash('هذا الطالب مسجّل مسبقاً في هذا الفصل.', 'warning');
    redirect('enrollment.php?id=' . $existing);
}

$errors = [];
$schedule = null;
$confirmed = false;

// Generate or confirm
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'generate';

    if ($action === 'confirm') {
        // Confirm and save the generated schedule
        $offeringIds = array_map('intval', $_POST['offering_ids'] ?? []);
        if (empty($offeringIds)) {
            $errors[] = 'لا توجد مقررات لحفظها.';
        } else {
            try {
                $enrollmentId = save_load($student['id'], $offeringIds);
                flash('تم حفظ التسجيل التلقائي بنجاح! يمكنك الآن طباعة شهادة التسجيل.');
                redirect('enrollment.php?id=' . $enrollmentId);
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
    }
}

// Always generate a preview schedule
$schedule = generate_auto_schedule($student['id'], $term['id']);

page_header('التسجيل التلقائي');
?>
<h1>📅 التسجيل التلقائي لطلاب السنة الأولى</h1>

<div class="panel profile">
    <dl>
        <dt>الطالب</dt><dd><b><?= e(full_name($student)) ?></b> (<?= e($student['student_no']) ?>)</dd>
        <dt>البرنامج / المستوى</dt><dd><?= e($student['program_code']) ?> - <?= (int) $student['year_level'] ?> &middot; <?= e($student['program_name']) ?></dd>
        <dt>الفصل الدراسي</dt><dd><?= e(term_label($term)) ?></dd>
    </dl>
</div>

<?php if ($errors): ?>
    <div class="alert error"><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<?php if ($schedule === null): ?>
    <!-- No valid schedule found -->
    <div class="alert warning">
        <strong>⚠ لا يمكن إنشاء جدول خالٍ من التعارضات.</strong><br>
        الأسباب المحتملة:<br>
        • جميع الشُعب المتاحة بها تعارض في الأوقات.<br>
        • بعض الشُعب مكتملة (لا توجد مقاعد متاحة).<br>
        • لم يتم استيفاء المتطلبات السابقة لبعض المقررات.<br><br>
        يمكنك <a href="enroll.php?student_id=<?= $student['id'] ?>"><b>التسجيل يدوياً</b></a> واختيار المقررات المتاحة.
    </div>
<?php else: ?>
    <!-- Preview the generated schedule -->
    <?php
    $a = assessment($schedule, $term);
    ?>
    <div class="alert success">
        <strong>✓ تم إنشاء جدول خالٍ من التعارضات!</strong>
        راجع الجدول أدناه ثم اضغط «تأكيد التسجيل» لحفظه.
    </div>

    <div class="grid-load">
        <div>
            <h2>المقررات المقترحة</h2>
            <table>
                <tr>
                    <th>الرمز</th><th>الوصف</th><th class="num">عدد الساعات</th>
                    <th>الشعبة</th><th>الجدول</th><th>القاعة</th>
                    <th>استاذ المقرر</th><th class="num">المقاعد</th>
                </tr>
                <?php foreach ($schedule as $o): ?>
                    <tr>
                        <td><b><?= e($o['code']) ?></b></td>
                        <td><?= e($o['title']) ?></td>
                        <td class="num"><?= $o['units'] ?><?= $o['lab_units'] ? ' <small class="muted">(عملي)</small>' : '' ?></td>
                        <td><?= e($o['section']) ?></td>
                        <td><?= e(fmt_sched($o)) ?></td>
                        <td><?= e($o['room']) ?></td>
                        <td><?= e(instructor_label($o['instructor'])) ?></td>
                        <td class="num"><?= $o['enrolled'] ?>/<?= $o['capacity'] ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="total">
                    <td colspan="2">إجمالي عدد الساعات</td>
                    <td class="num"><?= $a['units'] ?></td>
                    <td colspan="5"></td>
                </tr>
            </table>

            <!-- Confirmation form -->
            <form method="post" class="auto-schedule-actions">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="confirm">
                <?php foreach ($schedule as $o): ?>
                    <input type="hidden" name="offering_ids[]" value="<?= $o['id'] ?>">
                <?php endforeach; ?>
                <button class="btn success" onclick="return confirm('هل تريد تأكيد هذا الجدول وحفظ التسجيل؟')">✓ تأكيد التسجيل</button>
                <a class="btn" href="auto_schedule.php?student_id=<?= $student['id'] ?>">🔄 إعادة التوليد</a>
                <a class="btn" href="enroll.php?student_id=<?= $student['id'] ?>">التسجيل يدوياً</a>
            </form>
        </div>

        <div class="panel">
            <h2>تقدير الرسوم</h2>
            <table class="fee">
                <tr><td>الرسوم الدراسية (<?= $a['units'] ?> وحدات × <?= money($term['tuition_per_unit']) ?>)</td><td class="num"><?= money($a['tuition']) ?></td></tr>
                <tr><td>رسوم المعمل (<?= $a['labs'] ?> × <?= money($term['lab_fee']) ?>)</td><td class="num"><?= money($a['lab']) ?></td></tr>
                <tr><td>الرسوم المتنوعة</td><td class="num"><?= money($a['misc']) ?></td></tr>
                <tr class="total"><td>إجمالي التقدير</td><td class="num"><?= money($a['total']) ?></td></tr>
            </table>

            <h2>ملخص الجدول الأسبوعي</h2>
            <div class="week-summary">
                <?php
                $dayOrder = [
                    'الاحد' => 'الأحد',
                    'الاثنين' => 'الإثنين',
                    'الثلاثاء' => 'الثلاثاء',
                    'الاربعاء' => 'الأربعاء',
                    'الخميس' => 'الخميس',
                    'الجمعة' => 'الجمعة',
                    'السبت' => 'السبت',
                ];
                $byDay = [];
                foreach ($schedule as $o) {
                    $days = parse_days($o['days']);
                    if ($days) {
                        foreach ($days as $d) {
                            $byDay[$d][] = $o;
                        }
                    }
                }
                foreach ($dayOrder as $code => $label):
                    if (!isset($byDay[$code])) continue;
                    // Sort by time_start
                    usort($byDay[$code], fn($a, $b) => strcmp($a['time_start'], $b['time_start']));
                ?>
                    <div class="day-block">
                        <strong><?= $label ?></strong>
                        <?php foreach ($byDay[$code] as $o): ?>
                            <div class="day-class"><?= e($o['code']) ?> <span class="muted"><?= fmt_time($o['time_start']) ?> - <?= fmt_time($o['time_end']) ?></span></div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<a class="btn" href="students.php">← رجوع لقائمة الطلاب</a>
<?php page_footer();
