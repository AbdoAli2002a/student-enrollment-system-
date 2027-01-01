<?php
require 'config.php';
require_admin();
$errors = [];
$semesters = ['1st Semester' => 'الفصل الأول', '2nd Semester' => 'الفصل الثاني', 'Summer' => 'الفصل الصيفي'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'current') {
        $id = (int) ($_POST['term_id'] ?? 0);
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->exec('UPDATE terms SET is_current = 0');
        $s = $pdo->prepare('UPDATE terms SET is_current = 1 WHERE id = ?');
        $s->execute([$id]);
        if ($s->rowCount() === 1) {
            $pdo->commit();
            flash('تم تغيير الفصل الحالي.');
        } else {
            $pdo->rollBack();
            flash('الفصل الدراسي غير موجود.', 'error');
        }
        redirect('settings.php');
    }
    if ($action === 'fees' || $action === 'add') {
        $vals = [];
        foreach (['tuition_per_unit', 'misc_fee', 'lab_fee'] as $f) {
            $v = $_POST[$f] ?? '';
            if (!is_numeric($v) || $v < 0 || $v > 100000) $errors[] = 'يجب أن تكون الرسوم أرقاماً من 0 إلى 100,000.';
            $vals[] = round((float) $v, 2);
        }
        $errors = array_unique($errors);
        if ($action === 'add') {
            $sy = trim($_POST['school_year'] ?? '');
            $sem = $_POST['semester'] ?? '';
            if (!preg_match('/^(\d{4})-(\d{4})$/', $sy, $m) || (int) $m[2] !== (int) $m[1] + 1) $errors[] = 'العام الدراسي يجب أن يكون مثل 2027-2028.';
            if (!in_array($sem, array_keys($semesters), true)) $errors[] = 'اختر الفصل الدراسي.';
            if (!$errors) {
                try {
                    db()->prepare('INSERT INTO terms (school_year, semester, tuition_per_unit, misc_fee, lab_fee) VALUES (?,?,?,?,?)')->execute([$sy, $sem, ...$vals]);
                    flash('تمت إضافة ' . semester_label($sem) . '، العام الدراسي ' . $sy . '.');
                    redirect('settings.php');
                } catch (PDOException $e) {
                    if ($e->errorInfo[1] !== 1062) throw $e;
                    $errors[] = 'هذا الفصل الدراسي موجود مسبقاً.';
                }
            }
        } elseif (!$errors) {
            db()->prepare('UPDATE terms SET tuition_per_unit = ?, misc_fee = ?, lab_fee = ? WHERE id = ?')->execute([...$vals, (int) ($_POST['term_id'] ?? 0)]);
            flash('تم تحديث الرسوم.');
            redirect('settings.php');
        }
    }
}
$terms = db()->query('SELECT * FROM terms ORDER BY school_year DESC, semester DESC')->fetchAll();
page_header('الإعدادات');
?>
<h1>الإعدادات: الفصول والرسوم</h1>
<?php if ($errors): ?><div class="alert error"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
<table>
    <tr><th>الفصل الدراسي</th><th class="num">الرسوم / الوحدة</th><th class="num">رسوم متنوعة</th><th class="num">رسوم المعمل / مقرر</th><th></th></tr>
    <?php foreach ($terms as $t): ?>
        <tr><td><?= e(term_label($t)) ?> <?= $t['is_current'] ? '<span class="badge enrolled">الحالي</span>' : '' ?></td>
            <td colspan="3"><form method="post" class="inline-fees"><?= csrf_field() ?><input type="hidden" name="action" value="fees"><input type="hidden" name="term_id" value="<?= $t['id'] ?>">
                <input type="number" step="0.01" name="tuition_per_unit" value="<?= e($t['tuition_per_unit']) ?>">
                <input type="number" step="0.01" name="misc_fee" value="<?= e($t['misc_fee']) ?>">
                <input type="number" step="0.01" name="lab_fee" value="<?= e($t['lab_fee']) ?>"> <button class="btn small">حفظ الرسوم</button></form></td>
            <td><?php if (!$t['is_current']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="current"><input type="hidden" name="term_id" value="<?= $t['id'] ?>"><button class="btn small primary">جعله الحالي</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
</table>
<form method="post" class="panel form">
    <h2>إضافة فصل دراسي</h2><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="row">
        <label>العام الدراسي <input type="text" name="school_year" placeholder="2027-2028" required></label>
        <label>الفصل <select name="semester"><?php foreach ($semesters as $val => $label): ?><option value="<?= e($val) ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label>الرسوم / الوحدة <input type="number" step="0.01" name="tuition_per_unit" value="520"></label>
        <label>رسوم متنوعة <input type="number" step="0.01" name="misc_fee" value="3800"></label>
        <label>رسوم المعمل <input type="number" step="0.01" name="lab_fee" value="1200"></label>
    </div>
    <button class="btn primary">إضافة الفصل</button>
</form>
<?php page_footer();
