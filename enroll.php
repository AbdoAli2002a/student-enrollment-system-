<?php
require 'config.php';
require_login();
$term = current_term();
$student = find_student((int) ($_GET['student_id'] ?? 0));
if (!$student) {
    http_response_code(404);
    exit('الطالب غير موجود.');
}
$s = db()->prepare("SELECT id FROM enrollments WHERE student_id = ? AND term_id = ? AND status = 'enrolled'");
$s->execute([$student['id'], $term['id']]);
if ($existing = $s->fetchColumn()) {
    flash('هذا الطالب مسجّل مسبقاً في هذا الفصل. يمكنك إضافة أو حذف المقررات من هنا.', 'warning');
    redirect('enrollment.php?id=' . $existing);
}

$showAll = !empty($_GET['all']);
$selected = array_map('intval', $_POST['offering'] ?? []);
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $id = save_load($student['id'], $selected);
        flash('تم حفظ التسجيل. يمكنك الآن طباعة شهادة التسجيل.');
        redirect('enrollment.php?id=' . $id);
    } catch (RuntimeException $e) {
        $errors[] = $e->getMessage();
    }
}

$where = 'o.term_id = ?';
$params = [$term['id']];
if (!$showAll) {
    $where .= ' AND (sub.program_id = ? OR sub.program_id IS NULL) AND sub.year_level = ?';
    array_push($params, $student['program_id'], $student['year_level']);
}
$offerings = offerings_query($where, $params);

// Feature 1: Check prerequisites for all offerings
$prereqStatus = check_prerequisites_for_offerings($student['id'], $offerings);

page_header('تسجيل طالب');
?>
<h1>تسجيل طالب</h1>
<div class="panel profile">
    <dl>
        <dt>الطالب</dt><dd><b><?= e(full_name($student)) ?></b> (<?= e($student['student_no']) ?>)</dd>
        <dt>البرنامج / المستوى</dt><dd><?= e($student['program_code']) ?> - <?= (int) $student['year_level'] ?> &middot; <?= e($student['program_name']) ?></dd>
        <dt>الفصل الدراسي</dt><dd><?= e(term_label($term)) ?></dd>
        <dt>العبء المسموح</dt><dd>من <?= MIN_UNITS ?> إلى <?= MAX_UNITS ?> وحدات، دون تعارض في الجدول</dd>
    </dl>
</div>
<?php if ($errors): ?><div class="alert error"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
<form method="post" class="panel" id="enroll-form">
    <?= csrf_field() ?>
    <div class="title-row">
        <h2>اختر المقررات (<?= $showAll ? 'كل الفصول المطروحة' : 'المقترحة لـ ' . e($student['program_code'] . ' ' . $student['year_level']) ?>)</h2>
        <div>
            <?php if ((int)$student['year_level'] === 1): ?>
                <a class="btn small success" href="auto_schedule.php?student_id=<?= $student['id'] ?>">📅 تسجيل تلقائي</a>
            <?php endif; ?>
            <a class="btn small" href="enroll.php?student_id=<?= $student['id'] ?><?= $showAll ? '' : '&amp;all=1' ?>"><?= $showAll ? 'عرض المقترحة فقط' : 'عرض كل الفصول' ?></a>
        </div>
    </div>
    <table>
        <tr><th></th><th>الرمز</th><th>الوصف</th><th class="num">عدد الساعات</th><th>الشعبة</th><th>الجدول</th><th>القاعة</th><th class="num">المقاعد</th><th>المتطلبات</th></tr>
        <?php foreach ($offerings as $o):
            $full = $o['enrolled'] >= $o['capacity'];
            $unmet = $prereqStatus[$o['id']] ?? [];
            $blocked = !empty($unmet);
            $isDisabled = $full || $blocked;
        ?>
            <tr class="<?= $isDisabled ? 'disabled' : '' ?>">
                <td><input type="checkbox" name="offering[]" value="<?= $o['id'] ?>"<?= in_array($o['id'], $selected, true) ? ' checked' : '' ?><?= $isDisabled ? ' disabled' : '' ?>></td>
                <td><b><?= e($o['code']) ?></b></td><td><?= e($o['title']) ?></td>
                <td class="num"><?= $o['units'] ?><?= $o['lab_units'] ? ' <small class="muted">(عملي)</small>' : '' ?></td>
                <td><?= e($o['section']) ?></td><td><?= e(fmt_sched($o)) ?></td><td><?= e($o['room']) ?></td>
                <td class="num"><?= $full ? '<span class="badge full">مكتمل</span>' : $o['enrolled'] . '/' . $o['capacity'] ?></td>
                <td><?php if ($blocked): ?>
                    <span class="badge prereq-blocked" title="<?= e(implode('، ', array_map(fn($r) => $r['code'], $unmet))) ?>">
                        🔒 يتطلب: <?= e(implode('، ', array_map(fn($r) => $r['code'], $unmet))) ?>
                    </span>
                <?php elseif (get_prerequisites((int)$o['subject_id'])): ?>
                    <span class="badge prereq-met">✓ مستوفى</span>
                <?php else: ?>
                    <span class="muted">—</span>
                <?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$offerings): ?><tr><td colspan="9" class="muted">لا توجد فصول. جرّب «عرض كل الفصول».</td></tr><?php endif; ?>
    </table>
    <button class="btn success">حفظ التسجيل</button> <a class="btn" href="students.php">إلغاء</a>
</form>
<?php page_footer();
