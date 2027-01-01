<?php
require 'config.php';
require_login();
$o = offerings_query('o.id = ?', [(int) ($_GET['id'] ?? 0)])[0] ?? null;
if (!$o) {
    http_response_code(404);
    exit('الفصل غير موجود.');
}
$s = db()->prepare("SELECT st.*, p.code AS program_code, e.year_level AS en_year FROM enrollment_subjects es
    JOIN enrollments e ON e.id = es.enrollment_id AND e.status = 'enrolled'
    JOIN students st ON st.id = e.student_id JOIN programs p ON p.id = st.program_id
    WHERE es.offering_id = ? ORDER BY st.last_name, st.first_name");
$s->execute([$o['id']]);
$students = $s->fetchAll();

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="class-list-' . preg_replace('/[^A-Za-z0-9-]/', '', $o['code'] . '-' . $o['section']) . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['م', 'رقم الطالب', 'اسم العائلة', 'الاسم الأول', 'الاسم الأوسط', 'الجنس', 'البرنامج', 'المستوى', 'البريد'], ',', '"', '');
    foreach ($students as $i => $r) {
        fputcsv($out, array_map('csv_safe', [$i + 1, $r['student_no'], $r['last_name'], $r['first_name'], $r['middle_name'], gender_label($r['gender']), $r['program_code'], $r['en_year'], $r['email']]), ',', '"', '');
    }
    exit;
}
page_header('كشف الفصل');
?>
<div class="title-row no-print"><h1>كشف الفصل</h1><div><a class="btn" href="?id=<?= $o['id'] ?>&amp;export=1">تصدير CSV</a> <button class="btn primary" onclick="window.print()">طباعة</button></div></div>
<div class="panel profile">
    <dl>
        <dt>المقرر</dt><dd><b><?= e($o['code']) ?></b> - <?= e($o['title']) ?> (<?= $o['units'] ?> وحدات)</dd>
        <dt>الشعبة / الجدول</dt><dd><?= e($o['section']) ?> &middot; <?= e(fmt_sched($o)) ?> &middot; القاعة <?= e($o['room']) ?></dd>
        <dt>استاذ المقرر</dt><dd><?= e(instructor_label($o['instructor'])) ?></dd>
        <dt>الطلاب</dt><dd><?= count($students) ?> من <?= $o['capacity'] ?></dd>
    </dl>
</div>
<table>
    <tr><th>#</th><th>رقم الطالب</th><th>الاسم</th><th>الجنس</th><th>البرنامج</th><th>البريد</th></tr>
    <?php foreach ($students as $i => $r): ?>
        <tr><td><?= $i + 1 ?></td><td><?= e($r['student_no']) ?></td><td><?= e(full_name($r)) ?></td><td><?= e(gender_label($r['gender'])) ?></td><td><?= e($r['program_code']) ?> - <?= (int) $r['en_year'] ?></td><td><?= e($r['email']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$students): ?><tr><td colspan="6" class="muted">لا يوجد طلاب مسجّلون بعد.</td></tr><?php endif; ?>
</table>
<?php page_footer();
