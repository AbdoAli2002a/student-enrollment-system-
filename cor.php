<?php
require 'config.php';
require_login();
$en = find_enrollment((int) ($_GET['id'] ?? 0));
if (!$en || $en['status'] !== 'enrolled') {
    http_response_code(404);
    exit('سجل التسجيل غير موجود أو ملغى.');
}
$student = find_student($en['student_id']);
$term = db()->query('SELECT * FROM terms WHERE id = ' . (int) $en['term_id'])->fetch();
$load = enrollment_offerings($en['id']);
$a = assessment($load, $term);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><title>شهادة التسجيل <?= e($student['student_no']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css"></head>
<body class="receipt-page">
<div class="receipt-tools no-print cor-tools"><a class="btn" href="enrollment.php?id=<?= $en['id'] ?>">رجوع</a><button class="btn primary" onclick="window.print()">طباعة</button></div>
<div class="receipt cor">
    <div class="head">
        <h2><?= e(SITE_NAME) ?></h2>
        <p>مكتب التسجيل</p>
        <h3>شهادة التسجيل</h3>
        <p><?= e(term_label($term)) ?></p>
    </div>
    <table class="info">
        <tr><th>رقم الطالب</th><td><?= e($student['student_no']) ?></td><th>البرنامج</th><td><?= e($student['program_code']) ?></td></tr>
        <tr><th>الاسم</th><td><?= e(full_name($student)) ?></td><th>المستوى الدراسي</th><td><?= (int) $en['year_level'] ?></td></tr>
        <tr><th>الجنس</th><td><?= e(gender_label($student['gender'])) ?></td><th>تاريخ التسجيل</th><td><?= e(fmt_date($en['enrolled_at'])) ?></td></tr>
    </table>
    <table class="subjects">
        <tr><th>الرمز</th><th>الوصف</th><th class="num">نظري</th><th class="num">عملي</th><th class="num">عدد الساعات</th><th>الشعبة</th><th>الجدول</th><th>القاعة</th></tr>
        <?php foreach ($load as $o): ?>
            <tr><td><?= e($o['code']) ?></td><td><?= e($o['title']) ?></td><td class="num"><?= $o['lec_units'] ?></td><td class="num"><?= $o['lab_units'] ?></td>
                <td class="num"><?= $o['units'] ?></td><td><?= e($o['section']) ?></td><td><?= e(fmt_sched($o)) ?></td><td><?= e($o['room']) ?></td></tr>
        <?php endforeach; ?>
        <tr class="total"><td colspan="4">إجمالي عدد الساعات</td><td class="num"><?= $a['units'] ?></td><td colspan="3"></td></tr>
    </table>
    <table class="fee">
        <tr><td>الرسوم الدراسية (<?= $a['units'] ?> وحدات)</td><td class="num"><?= money($a['tuition']) ?></td></tr>
        <tr><td>رسوم المعمل (<?= $a['labs'] ?> مقرر<?= $a['labs'] == 1 ? '' : 'ات' ?>)</td><td class="num"><?= money($a['lab']) ?></td></tr>
        <tr><td>الرسوم المتنوعة</td><td class="num"><?= money($a['misc']) ?></td></tr>
    </table>
    <div class="amount">إجمالي التقدير: <?= money($a['total']) ?></div>
    <div class="signs"><div>توقيع الطالب</div><div><?= e($_SESSION['full_name']) ?><br><small>مسجل الكلية</small></div></div>
</div>
</body>
</html>
