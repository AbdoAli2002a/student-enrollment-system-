<?php
require 'config.php';
require_login();
$term = current_term();
$q = trim($_GET['q'] ?? '');
$program = (int) ($_GET['program'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $st = find_student($id);
    if (!$st) {
        flash('الطالب غير موجود.', 'error');
    } else {
        $pdo = db();
        $active = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND status = 'enrolled'");
        $active->execute([$id]);
        if ((int) $active->fetchColumn() > 0) {
            flash('لا يمكن حذف الطالب ' . full_name($st) . " ({$st['student_no']}): لديه تسجيل نشط حالياً. ألغِ التسجيل أولاً.", 'error');
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM enrollments WHERE student_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM students WHERE id = ?')->execute([$id]);
                $pdo->commit();
                flash('تم حذف الطالب ' . full_name($st) . " ({$st['student_no']}).");
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                flash('تعذر حذف الطالب لوجود سجلات مرتبطة به.', 'error');
            }
        }
    }
    $back = array_filter(['q' => $q, 'program' => $program ?: null]);
    redirect('students.php' . ($back ? '?' . http_build_query($back) : ''));
}

$where = ['1'];
$params = [$term['id']];
if ($q !== '') {
    $where[] = '(s.student_no LIKE ? OR s.last_name LIKE ? OR s.first_name LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($program) {
    $where[] = 's.program_id = ?';
    $params[] = $program;
}
$s = db()->prepare('SELECT s.*, p.code AS program_code, e.id AS enrollment_id, e.status AS enrollment_status
    FROM students s JOIN programs p ON p.id = s.program_id
    LEFT JOIN enrollments e ON e.student_id = s.id AND e.term_id = ?
    WHERE ' . implode(' AND ', $where) . ' ORDER BY s.last_name, s.first_name');
$s->execute($params);
$rows = $s->fetchAll();

page_header('الطلاب');
?>
<div class="title-row"><h1>الطلاب</h1><div><a class="btn" href="import.php">استيراد Excel</a> <a class="btn primary" href="student_form.php">+ إضافة طالب</a></div></div>
<form class="search" method="get">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="بحث برقم الطالب أو الاسم">
    <select name="program"><option value="0">كل البرامج</option>
        <?php foreach (programs() as $p): ?><option value="<?= $p['id'] ?>"<?= $program === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['code']) ?></option><?php endforeach; ?>
    </select>
    <button class="btn">بحث</button>
</form>
<table>
    <tr><th>رقم الطالب</th><th>الاسم</th><th>البرنامج / المستوى</th><th>التواصل</th><th><?= e(term_label($term)) ?></th><th></th></tr>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= e($r['student_no']) ?></td>
            <td><?= e(full_name($r)) ?></td>
            <td><?= e($r['program_code']) ?> - <?= (int) $r['year_level'] ?></td>
            <td><?= e($r['contact_no']) ?><br><small class="muted"><?= e($r['email']) ?></small></td>
            <td><?= $r['enrollment_status'] === 'enrolled' ? '<span class="badge enrolled">مسجّل</span>' : '<span class="badge inactive">غير مسجّل</span>' ?></td>
            <td class="actions">
                <a class="btn small" href="student_form.php?id=<?= $r['id'] ?>">تعديل</a>
                <?php if ($r['enrollment_status'] === 'enrolled'): ?>
                    <a class="btn small" href="enrollment.php?id=<?= $r['enrollment_id'] ?>">عرض العبء</a>
                    <a class="btn small" href="cor.php?id=<?= $r['enrollment_id'] ?>" target="_blank">شهادة</a>
                <?php else: ?>
                    <a class="btn small success" href="enroll.php?student_id=<?= $r['id'] ?>">تسجيل</a>
                <?php endif; ?>
                <form method="post" onsubmit="return confirm(<?= e(json_encode('هل تريد حذف الطالب ' . full_name($r) . ' (' . $r['student_no'] . ')؟', JSON_UNESCAPED_UNICODE)) ?>)">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
                    <button class="btn small danger">حذف</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">لا يوجد طلاب.</td></tr><?php endif; ?>
</table>
<p class="muted"><?= count($rows) ?> طالب</p>
<?php page_footer();
