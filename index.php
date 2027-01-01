<?php
require 'config.php';
require_login();
$term = current_term();
$pdo = db();

$students = $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$s = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE term_id = ? AND status = 'enrolled'");
$s->execute([$term['id']]);
$enrolled = $s->fetchColumn();
$s = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE term_id = ? AND status = 'enrolled' AND DATE(enrolled_at) = CURDATE()");
$s->execute([$term['id']]);
$today = $s->fetchColumn();
$offerings = offerings_query('o.term_id = ?', [$term['id']]);
$seats = array_sum(array_column($offerings, 'capacity'));
$taken = array_sum(array_column($offerings, 'enrolled'));

$s = $pdo->prepare("SELECT p.code, e.year_level, COUNT(*) AS total FROM enrollments e
    JOIN students st ON st.id = e.student_id JOIN programs p ON p.id = st.program_id
    WHERE e.term_id = ? AND e.status = 'enrolled' GROUP BY p.code, e.year_level ORDER BY p.code, e.year_level");
$s->execute([$term['id']]);
$byProgram = $s->fetchAll();
$max = max([1, ...array_column($byProgram, 'total')]);

$almostFull = array_filter($offerings, fn($o) => $o['enrolled'] >= 0.8 * $o['capacity']);
usort($almostFull, fn($a, $b) => $b['enrolled'] / $b['capacity'] <=> $a['enrolled'] / $a['capacity']);

$s = $pdo->prepare("SELECT e.id, e.enrolled_at, st.*, p.code AS program_code FROM enrollments e
    JOIN students st ON st.id = e.student_id JOIN programs p ON p.id = st.program_id
    WHERE e.term_id = ? AND e.status = 'enrolled' ORDER BY e.enrolled_at DESC, e.id DESC LIMIT 6");
$s->execute([$term['id']]);
$recent = $s->fetchAll();

page_header('لوحة التحكم');
?>
<div class="title-row"><h1>لوحة التحكم</h1><span class="badge term"><?= e(term_label($term)) ?></span></div>
<div class="cards">
    <div class="card"><span>إجمالي الطلاب</span><strong><?= $students ?></strong></div>
    <div class="card green"><span>المسجّلون هذا الفصل</span><strong><?= $enrolled ?></strong></div>
    <div class="card blue"><span>المسجّلون اليوم</span><strong><?= $today ?></strong></div>
    <div class="card yellow"><span>الفصول المطروحة</span><strong><?= count($offerings) ?></strong></div>
    <div class="card red"><span>المقاعد المشغولة</span><strong><?= $taken ?> / <?= $seats ?></strong></div>
</div>
<div class="grid2">
    <div class="panel">
        <h2>الطلاب المسجّلون حسب البرنامج والمستوى</h2>
        <?php if (!$byProgram): ?><p class="muted">لا يوجد طلاب مسجّلون بعد.</p><?php endif; ?>
        <?php foreach ($byProgram as $r): ?>
            <div class="occ"><div class="occ-label"><b><?= e($r['code']) ?> <?= (int) $r['year_level'] ?></b><span><?= $r['total'] ?> طالب</span></div>
            <div class="bar"><div style="width: <?= round($r['total'] / $max * 100) ?>%"></div></div></div>
        <?php endforeach; ?>
    </div>
    <div class="panel">
        <h2>فصول شبه مكتملة (80٪ فأكثر)</h2>
        <table>
            <tr><th>المقرر</th><th>الشعبة</th><th>الجدول</th><th class="num">المقاعد</th></tr>
            <?php foreach (array_slice($almostFull, 0, 8) as $o): ?>
                <tr><td><?= e($o['code']) ?></td><td><?= e($o['section']) ?></td><td><?= e(fmt_sched($o)) ?></td>
                    <td class="num"><span class="badge <?= $o['enrolled'] >= $o['capacity'] ? 'full' : 'busy' ?>"><?= $o['enrolled'] ?>/<?= $o['capacity'] ?></span></td></tr>
            <?php endforeach; ?>
            <?php if (!$almostFull): ?><tr><td colspan="4" class="muted">جميع الفصول ما زال فيها مقاعد كافية.</td></tr><?php endif; ?>
        </table>
    </div>
</div>
<div class="panel">
    <div class="title-row"><h2>آخر عمليات التسجيل</h2><a class="btn small primary" href="students.php">تسجيل طالب</a></div>
    <table>
        <tr><th>رقم الطالب</th><th>الاسم</th><th>البرنامج</th><th>التاريخ</th><th></th></tr>
        <?php foreach ($recent as $r): ?>
            <tr><td><?= e($r['student_no']) ?></td><td><?= e(full_name($r)) ?></td><td><?= e($r['program_code']) ?> <?= (int) $r['year_level'] ?></td>
                <td><?= e(fmt_date($r['enrolled_at'], true)) ?></td><td><a href="enrollment.php?id=<?= $r['id'] ?>">عرض</a></td></tr>
        <?php endforeach; ?>
    </table>
</div>
<?php page_footer();
