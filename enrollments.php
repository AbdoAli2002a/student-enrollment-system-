<?php
require 'config.php';
require_login();
$term = current_term();
$q = trim($_GET['q'] ?? '');
$program = (int) ($_GET['program'] ?? 0);
$year = (int) ($_GET['year'] ?? 0);
$status = in_array($_GET['status'] ?? '', ['enrolled', 'cancelled'], true) ? $_GET['status'] : 'enrolled';

$where = ['e.term_id = ?', 'e.status = ?'];
$params = [$term['id'], $status];
if ($q !== '') {
    $where[] = '(st.student_no LIKE ? OR st.last_name LIKE ? OR st.first_name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if ($program) { $where[] = 'st.program_id = ?'; $params[] = $program; }
if ($year) { $where[] = 'e.year_level = ?'; $params[] = $year; }

$s = db()->prepare('SELECT e.*, st.student_no, st.last_name, st.first_name, st.middle_name, p.code AS program_code,
        (SELECT COALESCE(SUM(sub.lec_units + sub.lab_units), 0) FROM enrollment_subjects es JOIN offerings o ON o.id = es.offering_id
          JOIN subjects sub ON sub.id = o.subject_id WHERE es.enrollment_id = e.id) AS units,
        (SELECT COUNT(*) FROM enrollment_subjects es WHERE es.enrollment_id = e.id) AS subjects
    FROM enrollments e JOIN students st ON st.id = e.student_id JOIN programs p ON p.id = st.program_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY st.last_name, st.first_name');
$s->execute($params);
$rows = $s->fetchAll();

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="enrollments-' . $term['school_year'] . '-' . str_replace(' ', '-', strtolower($term['semester'])) . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['رقم الطالب', 'اسم العائلة', 'الاسم الأول', 'الاسم الأوسط', 'البرنامج', 'المستوى', 'المقررات', 'عدد الساعات', 'الحالة', 'تاريخ التسجيل'], ',', '"', '');
    foreach ($rows as $r) {
        fputcsv($out, array_map('csv_safe', [$r['student_no'], $r['last_name'], $r['first_name'], $r['middle_name'], $r['program_code'],
            $r['year_level'], $r['subjects'], $r['units'], status_label($r['status']), $r['enrolled_at']]), ',', '"', '');
    }
    exit;
}
page_header('التسجيلات');
?>
<div class="title-row"><h1>التسجيلات &middot; <?= e(term_label($term)) ?></h1>
    <div><a class="btn" href="import.php">استيراد Excel</a> <a class="btn" href="?<?= e(http_build_query(array_merge($_GET, ['export' => 1]))) ?>">تصدير CSV</a></div></div>
<form class="search" method="get">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="بحث برقم الطالب أو الاسم">
    <select name="program"><option value="0">كل البرامج</option>
        <?php foreach (programs() as $p): ?><option value="<?= $p['id'] ?>"<?= $program === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['code']) ?></option><?php endforeach; ?></select>
    <select name="year"><option value="0">كل المستويات</option><?php for ($y = 1; $y <= 4; $y++): ?><option value="<?= $y ?>"<?= $year === $y ? ' selected' : '' ?>>المستوى <?= $y ?></option><?php endfor; ?></select>
    <select name="status"><option value="enrolled">مسجّل</option><option value="cancelled"<?= $status === 'cancelled' ? ' selected' : '' ?>>ملغى</option></select>
    <button class="btn">تصفية</button>
</form>
<table>
    <tr><th>رقم الطالب</th><th>الاسم</th><th>البرنامج</th><th class="num">المقررات</th><th class="num">عدد الساعات</th><th>التاريخ</th><th></th></tr>
    <?php foreach ($rows as $r): ?>
        <tr><td><?= e($r['student_no']) ?></td><td><?= e(full_name($r)) ?></td><td><?= e($r['program_code']) ?> - <?= (int) $r['year_level'] ?></td>
            <td class="num"><?= $r['subjects'] ?></td><td class="num"><?= $r['units'] ?></td><td><?= e(fmt_date($r['enrolled_at'])) ?></td>
            <td class="actions"><a class="btn small" href="enrollment.php?id=<?= $r['id'] ?>">عرض</a>
            <?php if ($r['status'] === 'enrolled'): ?><a class="btn small" href="cor.php?id=<?= $r['id'] ?>" target="_blank">شهادة</a><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted">لا توجد تسجيلات.</td></tr><?php endif; ?>
</table>
<p class="muted"><?= count($rows) ?> سجل، إجمالي عدد الساعات <?= array_sum(array_column($rows, 'units')) ?></p>
<?php page_footer();
