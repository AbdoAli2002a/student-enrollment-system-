<?php
require 'config.php';
require_login();
$en = find_enrollment((int) ($_GET['id'] ?? 0));
if (!$en) {
    http_response_code(404);
    exit('سجل التسجيل غير موجود.');
}
$student = find_student($en['student_id']);
$term = db()->query('SELECT * FROM terms WHERE id = ' . (int) $en['term_id'])->fetch();
$isCurrent = (int) $term['is_current'] === 1 && $en['status'] === 'enrolled';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if (!$isCurrent) {
            throw new RuntimeException('يمكن تعديل التسجيل النشط في الفصل الحالي فقط.');
        }
        if ($action === 'add') {
            save_load($student['id'], [(int) ($_POST['offering_id'] ?? 0)], (int) $en['id']);
            flash('تمت إضافة المقرر.');
        } elseif ($action === 'drop') {
            $load = enrollment_offerings($en['id']);
            $drop = (int) ($_POST['offering_id'] ?? 0);
            $remaining = array_filter($load, fn($o) => $o['id'] !== $drop);
            if (count($remaining) === count($load)) {
                throw new RuntimeException('هذا المقرر غير موجود في العبء الدراسي.');
            }
            if (array_sum(array_column($remaining, 'units')) < MIN_UNITS) {
                throw new RuntimeException('لا يمكن الحذف: سيصبح العبء أقل من ' . MIN_UNITS . ' وحدات. ألغِ التسجيل بالكامل بدلاً من ذلك.');
            }
            db()->prepare('DELETE FROM enrollment_subjects WHERE enrollment_id = ? AND offering_id = ?')->execute([$en['id'], $drop]);
            flash('تم حذف المقرر. المقعد أصبح متاحاً لطلاب آخرين.');
        } elseif ($action === 'cancel') {
            db()->prepare("UPDATE enrollments SET status = 'cancelled' WHERE id = ?")->execute([$en['id']]);
            flash('تم إلغاء التسجيل. أُفرجت جميع المقاعد.', 'warning');
        }
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('enrollment.php?id=' . $en['id']);
}

$load = enrollment_offerings($en['id']);
$a = assessment($load, $term);
$available = [];
if ($isCurrent) {
    $ids = array_column($load, 'id');
    $allOfferings = array_filter(offerings_query('o.term_id = ?', [$term['id']]), fn($o) => !in_array($o['id'], $ids, true) && $o['enrolled'] < $o['capacity']);
    // Feature 1: Filter out offerings with unmet prerequisites
    $prereqStatus = check_prerequisites_for_offerings($student['id'], $allOfferings);
    $available = array_filter($allOfferings, fn($o) => empty($prereqStatus[$o['id']]));
}
// Feature 3: Check for recent notification
$lastNotif = null;
try {
    $ns = db()->prepare('SELECT * FROM notification_log WHERE enrollment_id = ? ORDER BY created_at DESC LIMIT 1');
    $ns->execute([$en['id']]);
    $lastNotif = $ns->fetch() ?: null;
} catch (Throwable $e) { /* table may not exist yet */ }
page_header('التسجيل');
?>
<div class="title-row">
    <h1>العبء الدراسي <span class="badge <?= e($en['status']) ?>"><?= e(status_label($en['status'])) ?></span></h1>
    <div><?php if ($en['status'] === 'enrolled'): ?><a class="btn primary" href="cor.php?id=<?= $en['id'] ?>" target="_blank">طباعة شهادة التسجيل</a><?php else: ?>
        <a class="btn success" href="enroll.php?student_id=<?= $student['id'] ?>">إعادة التسجيل</a><?php endif; ?></div>
</div>
<div class="panel profile">
    <dl>
        <dt>الطالب</dt><dd><b><?= e(full_name($student)) ?></b> (<?= e($student['student_no']) ?>)</dd>
        <dt>البرنامج / المستوى</dt><dd><?= e($student['program_code']) ?> - <?= (int) $en['year_level'] ?></dd>
        <dt>الفصل الدراسي</dt><dd><?= e(term_label($term)) ?></dd>
        <dt>تاريخ التسجيل</dt><dd><?= e(fmt_date($en['enrolled_at'], true)) ?></dd>
        <?php if ($lastNotif): ?>
        <dt>حالة الإشعار</dt><dd>
            <?php if ($lastNotif['status'] === 'sent'): ?>
                <span class="badge enrolled">✓ تم الإرسال</span> <small class="muted"><?= $lastNotif['channel'] === 'email' ? '📧' : '📱' ?> <?= e($lastNotif['recipient']) ?></small>
            <?php elseif ($lastNotif['status'] === 'sandbox'): ?>
                <span class="badge term">وضع اختبار</span> <small class="muted"><?= e($lastNotif['recipient']) ?></small>
            <?php else: ?>
                <span class="badge full">فشل الإرسال</span> <small class="muted"><?= e($lastNotif['error_message'] ?? '') ?></small>
            <?php endif; ?>
        </dd>
        <?php endif; ?>
    </dl>
</div>
<div class="grid-load">
    <div>
        <table>
            <tr><th>الرمز</th><th>الوصف</th><th class="num">عدد الساعات</th><th>الشعبة</th><th>الجدول</th><th>القاعة</th><th></th></tr>
            <?php foreach ($load as $o): ?>
                <tr><td><b><?= e($o['code']) ?></b></td><td><?= e($o['title']) ?></td><td class="num"><?= $o['units'] ?></td><td><?= e($o['section']) ?></td>
                    <td><?= e(fmt_sched($o)) ?></td><td><?= e($o['room']) ?></td>
                    <td class="actions"><?php if ($isCurrent): ?><form method="post" onsubmit="return confirm('حذف <?= e($o['code']) ?>؟')"><?= csrf_field() ?>
                        <input type="hidden" name="action" value="drop"><input type="hidden" name="offering_id" value="<?= $o['id'] ?>"><button class="btn small danger">حذف</button></form><?php endif; ?></td></tr>
            <?php endforeach; ?>
            <tr class="total"><td colspan="2">إجمالي عدد الساعات</td><td class="num"><?= $a['units'] ?></td><td colspan="4"></td></tr>
        </table>
        <?php if ($isCurrent): ?>
        <form method="post" class="panel search">
            <?= csrf_field() ?><input type="hidden" name="action" value="add">
            <select name="offering_id" required><option value="">إضافة مقرر...</option>
                <?php foreach ($available as $o): ?><option value="<?= $o['id'] ?>"><?= e($o['code'] . ' ' . $o['section'] . ' - ' . fmt_sched($o) . ' (' . $o['units'] . ' وحدات)') ?></option><?php endforeach; ?>
            </select>
            <button class="btn primary">إضافة مقرر</button>
        </form>
        <?php endif; ?>
    </div>
    <div class="panel">
        <h2>تقدير الرسوم</h2>
        <table class="fee">
            <tr><td>الرسوم الدراسية (<?= $a['units'] ?> عدد الساعات× <?= money($term['tuition_per_unit']) ?>)</td><td class="num"><?= money($a['tuition']) ?></td></tr>
            <tr><td>رسوم المعمل (<?= $a['labs'] ?> × <?= money($term['lab_fee']) ?>)</td><td class="num"><?= money($a['lab']) ?></td></tr>
            <tr><td>الرسوم المتنوعة</td><td class="num"><?= money($a['misc']) ?></td></tr>
            <tr class="total"><td>إجمالي التقدير</td><td class="num"><?= money($a['total']) ?></td></tr>
        </table>
        <?php if ($isCurrent): ?>
        <form method="post" onsubmit="return confirm('إلغاء هذا التسجيل وإفراغ جميع المقاعد؟')"><?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel"><button class="btn danger full">إلغاء التسجيل</button></form>
        <?php endif; ?>
    </div>
</div>
<?php page_footer();
