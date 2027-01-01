<?php
require 'config.php';
require_login();
$id = (int) ($_GET['id'] ?? 0);
$student = $id ? find_student($id) : null;
if ($id && !$student) {
    http_response_code(404);
    exit('الطالب غير موجود.');
}
$fields = ['last_name', 'first_name', 'middle_name', 'gender', 'birthdate', 'program_id', 'year_level', 'email', 'contact_no', 'address'];
$data = $student ?? array_fill_keys($fields, '');
$data['year_level'] = $data['year_level'] ?: 1;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($fields as $f) {
        $data[$f] = trim($_POST[$f] ?? '');
    }
    if ($data['last_name'] === '' || $data['first_name'] === '') $errors[] = 'الاسم الأول واسم العائلة مطلوبان.';
    if (mb_strlen($data['last_name']) > 60 || mb_strlen($data['first_name']) > 60 || mb_strlen($data['middle_name']) > 60) $errors[] = 'يجب ألا يتجاوز الاسم 60 حرفاً.';
    if (!in_array($data['gender'], ['Male', 'Female'], true)) $errors[] = 'اختر الجنس.';
    if (!valid_date($data['birthdate'])) {
        $errors[] = 'أدخل تاريخ ميلاد صحيح.';
    } elseif (age_on($data['birthdate']) < 15 || age_on($data['birthdate']) > 80) {
        $errors[] = 'تاريخ الميلاد غير منطقي: يجب أن يكون عمر الطالب بين 15 و80 سنة.';
    }
    if (!in_array((int) $data['program_id'], array_map('intval', array_column(programs(), 'id')), true)) $errors[] = 'اختر البرنامج.';
    if (!in_array((int) $data['year_level'], [1, 2, 3, 4], true)) $errors[] = 'يجب أن يكون المستوى من 1 إلى 4.';
    if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'أدخل بريداً إلكترونياً صحيحاً.';
    if ($data['contact_no'] !== '' && !preg_match('/^(09|\+639)\d{9}$/', $data['contact_no'])) $errors[] = 'رقم التواصل يجب أن يكون مثل 09171234567 أو +639171234567.';

    if (!$errors) {
        $values = [$data['last_name'], $data['first_name'], $data['middle_name'], $data['gender'], $data['birthdate'],
                   (int) $data['program_id'], (int) $data['year_level'], $data['email'], $data['contact_no'], $data['address']];
        if ($student) {
            db()->prepare('UPDATE students SET last_name=?, first_name=?, middle_name=?, gender=?, birthdate=?, program_id=?, year_level=?, email=?, contact_no=?, address=? WHERE id=?')
                ->execute([...$values, $id]);
            flash('تم تحديث بيانات الطالب.');
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO students (student_no, last_name, first_name, middle_name, gender, birthdate, program_id, year_level, email, contact_no, address)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute(['TMP-' . bin2hex(random_bytes(6)), ...$values]);
            $id = (int) $pdo->lastInsertId();
            $year = substr(current_term()['school_year'], 0, 4);
            $pdo->prepare('UPDATE students SET student_no = ? WHERE id = ?')->execute([sprintf('%s-%05d', $year, $id), $id]);
            $pdo->commit();
            flash('تمت إضافة الطالب برقم ' . sprintf('%s-%05d', $year, $id) . '.');
        }
        redirect('students.php?q=' . urlencode($data['last_name']));
    }
}
page_header($student ? 'تعديل طالب' : 'إضافة طالب');
?>
<h1><?= $student ? 'تعديل الطالب: ' . e($student['student_no']) : 'إضافة طالب' ?></h1>
<?php if ($errors): ?><div class="alert error"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
<form method="post" class="panel form">
    <?= csrf_field() ?>
    <div class="row">
        <label>اسم العائلة <input type="text" name="last_name" value="<?= e($data['last_name']) ?>" required maxlength="60"></label>
        <label>الاسم الأول <input type="text" name="first_name" value="<?= e($data['first_name']) ?>" required maxlength="60"></label>
        <label>الاسم الأوسط <input type="text" name="middle_name" value="<?= e($data['middle_name']) ?>" maxlength="60"></label>
    </div>
    <div class="row">
        <label>الجنس <select name="gender"><option value="">--</option>
            <?php foreach (['Male' => 'ذكر', 'Female' => 'أنثى'] as $val => $label): ?><option value="<?= e($val) ?>"<?= $data['gender'] === $val ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label>تاريخ الميلاد <input type="date" name="birthdate" value="<?= e($data['birthdate']) ?>" required></label>
        <label>البرنامج <select name="program_id"><option value="">--</option>
            <?php foreach (programs() as $p): ?><option value="<?= $p['id'] ?>"<?= (int) $data['program_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['code'] . ' - ' . $p['name']) ?></option><?php endforeach; ?></select></label>
        <label>المستوى الدراسي <select name="year_level"><?php for ($y = 1; $y <= 4; $y++): ?><option<?= (int) $data['year_level'] === $y ? ' selected' : '' ?>><?= $y ?></option><?php endfor; ?></select></label>
    </div>
    <div class="row">
        <label>البريد الإلكتروني <input type="email" name="email" value="<?= e($data['email']) ?>"></label>
        <label>رقم التواصل <input type="text" name="contact_no" value="<?= e($data['contact_no']) ?>" placeholder="09171234567"></label>
    </div>
    <label>العنوان <input type="text" name="address" value="<?= e($data['address']) ?>" maxlength="255"></label>
    <button class="btn primary">حفظ الطالب</button> <a class="btn" href="students.php">إلغاء</a>
</form>
<?php page_footer();
