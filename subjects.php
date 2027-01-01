<?php
require 'config.php';
require_login();
$errors = [];
$edit = null;
$semesters = ['1st Semester' => 'الفصل الأول', '2nd Semester' => 'الفصل الثاني', 'Summer' => 'الفصل الصيفي'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $d = [
        'code' => strtoupper(trim($_POST['code'] ?? '')),
        'title' => trim($_POST['title'] ?? ''),
        'lec_units' => (int) ($_POST['lec_units'] ?? 0),
        'lab_units' => (int) ($_POST['lab_units'] ?? 0),
        'program_id' => (int) ($_POST['program_id'] ?? 0) ?: null,
        'year_level' => (int) ($_POST['year_level'] ?? 0),
        'semester' => $_POST['semester'] ?? '',
    ];
    if (!preg_match('/^[A-Z0-9 ]{2,20}$/', $d['code'])) $errors[] = 'رمز المقرر يجب أن يكون من 2 إلى 20 حرفاً أو رقماً أو مسافة (مثال: IT 102).';
    if ($d['title'] === '' || mb_strlen($d['title']) > 150) $errors[] = 'الوصف مطلوب (150 حرفاً كحد أقصى).';
    if ($d['lec_units'] < 0 || $d['lab_units'] < 0 || $d['lec_units'] + $d['lab_units'] < 1 || $d['lec_units'] + $d['lab_units'] > 6) $errors[] = 'إجمالي عدد الساعات يجب أن يكون من 1 إلى 6.';
    if ($d['program_id'] !== null && !in_array($d['program_id'], array_map('intval', array_column(programs(), 'id')), true)) $errors[] = 'برنامج غير معروف.';
    if (!in_array($d['year_level'], [1, 2, 3, 4], true)) $errors[] = 'يجب أن يكون المستوى من 1 إلى 4.';
    if (!in_array($d['semester'], array_keys($semesters), true)) $errors[] = 'اختر الفصل الدراسي.';
    if (!$errors) {
        try {
            if ($id) {
        db()->prepare('UPDATE subjects SET code=?, title=?, lec_units=?, lab_units=?, program_id=?, year_level=?, semester=? WHERE id=?')->execute([...array_values($d), $id]);
        flash('تم تحديث المقرر.');
    } else {
        db()->prepare('INSERT INTO subjects (code, title, lec_units, lab_units, program_id, year_level, semester) VALUES (?,?,?,?,?,?,?)')->execute(array_values($d));
        flash('تمت إضافة المقرر.');
    }
    redirect('subjects.php');
} catch (PDOException $e) {
    if ($e->errorInfo[1] !== 1062) throw $e;
    $errors[] = "رمز المقرر {$d['code']} موجود مسبقاً.";
}
    }
    $edit = $d + ['id' => $id];
} elseif (isset($_GET['edit'])) {
    $s = db()->prepare('SELECT * FROM subjects WHERE id = ?');
    $s->execute([(int) $_GET['edit']]);
    $edit = $s->fetch() ?: null;
}
$edit = $edit ?? ['id' => 0, 'code' => '', 'title' => '', 'lec_units' => 3, 'lab_units' => 0, 'program_id' => null, 'year_level' => 1, 'semester' => '1st Semester'];
$rows = db()->query('SELECT s.*, p.code AS program_code FROM subjects s LEFT JOIN programs p ON p.id = s.program_id ORDER BY s.year_level, s.semester, s.code')->fetchAll();
page_header('المقررات');
?>
<div class="title-row"><h1>المقررات (الخطة الدراسية)</h1><a class="btn" href="import.php">استيراد Excel</a></div>
<?php if ($errors): ?><div class="alert error"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
<form method="post" class="panel form">
    <h2><?= $edit['id'] ? 'تعديل مقرر' : 'إضافة مقرر' ?></h2>
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
    <div class="row">
        <label>الرمز <input type="text" name="code" value="<?= e($edit['code']) ?>" required placeholder="IT 102"></label>
        <label style="flex:3">الوصف <input type="text" name="title" value="<?= e($edit['title']) ?>" required></label>
        <label>عدد الساعاتنظري <input type="number" name="lec_units" value="<?= (int) $edit['lec_units'] ?>" min="0" max="6"></label>
        <label>عدد الساعاتعملي <input type="number" name="lab_units" value="<?= (int) $edit['lab_units'] ?>" min="0" max="6"></label>
    </div>
    <div class="row">
        <label>البرنامج <select name="program_id"><option value="">متطلبات عامة (كل البرامج)</option>
            <?php foreach (programs() as $p): ?><option value="<?= $p['id'] ?>"<?= (int) $edit['program_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['code']) ?></option><?php endforeach; ?></select></label>
        <label>المستوى الدراسي <select name="year_level"><?php for ($y = 1; $y <= 4; $y++): ?><option<?= (int) $edit['year_level'] === $y ? ' selected' : '' ?>><?= $y ?></option><?php endfor; ?></select></label>
        <label>الفصل <select name="semester"><?php foreach ($semesters as $val => $label): ?><option value="<?= e($val) ?>"<?= $edit['semester'] === $val ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    </div>
    <button class="btn primary"><?= $edit['id'] ? 'تحديث المقرر' : 'إضافة المقرر' ?></button>
    <?php if ($edit['id']): ?><a class="btn" href="subjects.php">إلغاء</a><?php endif; ?>
</form>
<table>
    <tr><th>الرمز</th><th>الوصف</th><th class="num">نظري</th><th class="num">عملي</th><th class="num">عدد الساعات</th><th>البرنامج</th><th>المستوى / الفصل</th><th></th></tr>
    <?php foreach ($rows as $r): ?>
        <tr><td><b><?= e($r['code']) ?></b></td><td><?= e($r['title']) ?></td><td class="num"><?= $r['lec_units'] ?></td><td class="num"><?= $r['lab_units'] ?></td>
            <td class="num"><?= $r['lec_units'] + $r['lab_units'] ?></td><td><?= e($r['program_code'] ?? 'عام') ?></td><td><?= (int) $r['year_level'] ?> &middot; <?= e(semester_label($r['semester'])) ?></td>
            <td><a class="btn small" href="?edit=<?= $r['id'] ?>">تعديل</a></td></tr>
    <?php endforeach; ?>
</table>
<?php page_footer();
