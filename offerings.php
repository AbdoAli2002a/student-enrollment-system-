<?php
require 'config.php';
require_login();
$term = current_term();
$edit = null;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'delete') {
        $o = offerings_query('o.id = ?', [$id])[0] ?? null;
        $used = db()->prepare('SELECT COUNT(*) FROM enrollment_subjects WHERE offering_id = ?');
        $used->execute([$id]);
        if (!$o) {
            flash('الفصل غير موجود.', 'error');
        } elseif ($used->fetchColumn() > 0) {
            flash("لا يمكن حذف {$o['code']} {$o['section']}: يوجد طلاب مسجّلون (أو كانوا مسجّلين) فيه. غيّر السعة بدلاً من ذلك.", 'error');
        } else {
            db()->prepare('DELETE FROM offerings WHERE id = ?')->execute([$id]);
            flash("تم حذف الفصل {$o['code']} {$o['section']}.");
        }
        redirect('offerings.php');
    }
    $rawDays = $_POST['days'] ?? [];
    $daysInput = is_array($rawDays) ? implode('، ', $rawDays) : trim((string) $rawDays);
    $parsedDays = parse_days($daysInput);

    $d = [
        'subject_id' => (int) ($_POST['subject_id'] ?? 0),
        'section' => trim($_POST['section'] ?? ''),
        'days' => $parsedDays ? format_days($parsedDays) : $daysInput,
        'time_start' => $_POST['time_start'] ?? '',
        'time_end' => $_POST['time_end'] ?? '',
        'room' => trim($_POST['room'] ?? ''),
        'instructor' => trim($_POST['instructor'] ?? '') ?: 'TBA',
        'capacity' => (int) ($_POST['capacity'] ?? 0),
    ];
    $sub = db()->prepare('SELECT id FROM subjects WHERE id = ?');
    $sub->execute([$d['subject_id']]);
    if (!$sub->fetch()) $errors[] = 'اختر مقرراً.';
    if ($d['section'] === '' || mb_strlen($d['section']) > 60) $errors[] = 'اختر الشعبة.';
    if ($parsedDays === null) $errors[] = 'اختر يوماً واحداً على الأقل من: ' . implode('، ', week_days()) . '.';
    if (!preg_match('/^\d{2}:\d{2}$/', $d['time_start']) || !preg_match('/^\d{2}:\d{2}$/', $d['time_end']) || $d['time_start'] >= $d['time_end']) $errors[] = 'يجب أن يكون وقت النهاية بعد وقت البداية.';
    $d['time_start'] .= ':00';
    $d['time_end'] .= ':00';
    if ($d['room'] === '') $errors[] = 'القاعة مطلوبة.';
    if ($d['capacity'] < 1 || $d['capacity'] > 200) $errors[] = 'السعة يجب أن تكون من 1 إلى 200.';
    if ($id) {
        $cur = offerings_query('o.id = ?', [$id])[0] ?? null;
        if ($cur && $d['capacity'] < $cur['enrolled']) $errors[] = "لا يمكن أن تكون السعة أقل من عدد الطلاب المسجّلين حالياً ({$cur['enrolled']}).";
    }
    if (!$errors) {
        foreach (offerings_query('o.term_id = ? AND o.room = ? AND o.id <> ?', [$term['id'], $d['room'], $id]) as $other) {
            if (schedules_conflict($d, $other)) {
                $errors[] = "القاعة {$d['room']} مستخدمة من {$other['code']} {$other['section']} (" . fmt_sched($other) . ').';
            }
        }
    }
    if (!$errors) {
        try {
            if ($id) {
                db()->prepare('UPDATE offerings SET subject_id=?, section=?, days=?, time_start=?, time_end=?, room=?, instructor=?, capacity=? WHERE id=? AND term_id=?')
                    ->execute([...array_values($d), $id, $term['id']]);
                flash('تم تحديث الفصل.');
            } else {
                db()->prepare('INSERT INTO offerings (subject_id, section, days, time_start, time_end, room, instructor, capacity, term_id) VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute([...array_values($d), $term['id']]);
                flash('تمت إضافة الفصل إلى الجدول.');
            }
            redirect('offerings.php');
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            $errors[] = 'هذا المقرر لديه شعبة بهذا الاسم في هذا الفصل الدراسي.';
        }
    }
    $edit = $d + ['id' => $id];
} elseif (isset($_GET['edit'])) {
    $edit = offerings_query('o.id = ? AND o.term_id = ?', [(int) $_GET['edit'], $term['id']])[0] ?? null;
}
$edit = $edit ?? ['id' => 0, 'subject_id' => 0, 'section' => '', 'days' => '', 'time_start' => '', 'time_end' => '', 'room' => '', 'instructor' => '', 'capacity' => 40];
$subjects = db()->query('SELECT * FROM subjects ORDER BY code')->fetchAll();
$q = trim($_GET['q'] ?? '');
$list = offerings_query('o.term_id = ?' . ($q !== '' ? ' AND (sub.code LIKE ? OR sub.title LIKE ? OR o.section LIKE ? OR o.room LIKE ?)' : ''),
    $q !== '' ? [$term['id'], "%$q%", "%$q%", "%$q%", "%$q%"] : [$term['id']]);

page_header('جدول الفصول');
?>
<div class="title-row"><h1>جدول الفصول &middot; <?= e(term_label($term)) ?></h1><a class="btn" href="import.php">استيراد Excel</a></div>
<?php if ($errors): ?><div class="alert error"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
<?php
$sectionChoices = available_sections();
if ($edit['section'] !== '' && !in_array($edit['section'], $sectionChoices, true)) {
    $sectionChoices[] = $edit['section'];
}
$selectedDays = parse_days($edit['days']) ?? [];
?>
<form method="post" class="panel form">
    <h2><?= $edit['id'] ? 'تعديل فصل' : 'إضافة فصل' ?></h2>
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
    <div class="row">
        <label>المقرر <select name="subject_id" required><option value="">--</option>
            <?php foreach ($subjects as $s): ?><option value="<?= $s['id'] ?>"<?= (int) $edit['subject_id'] === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['code'] . ' - ' . $s['title']) ?></option><?php endforeach; ?></select></label>
        <label>الشعبة <select name="section" required><option value="">-- اختر الشعبة --</option>
            <?php foreach ($sectionChoices as $sec): ?><option value="<?= e($sec) ?>"<?= $edit['section'] === $sec ? ' selected' : '' ?>><?= e($sec) ?></option><?php endforeach; ?></select></label>
        <div class="days-field">
            <span class="field-title">الأيام</span>
            <details class="days-dropdown" id="days-dropdown">
                <summary class="days-trigger">
                    <span class="days-text<?= $selectedDays ? '' : ' placeholder' ?>" id="days-summary"><?= $selectedDays ? e(format_days($selectedDays)) : '-- اختر الأيام --' ?></span>
                    <span class="days-caret">&#9662;</span>
                </summary>
                <div class="days-menu">
                    <?php foreach (week_days() as $day): ?>
                        <label class="day-option"><input type="checkbox" name="days[]" value="<?= e($day) ?>"<?= in_array($day, $selectedDays, true) ? ' checked' : '' ?>> <?= e($day) ?></label>
                    <?php endforeach; ?>
                </div>
            </details>
        </div>
    </div>
    <div class="row">
        <label>البداية <input type="time" name="time_start" value="<?= e(substr($edit['time_start'], 0, 5)) ?>" required></label>
        <label>النهاية <input type="time" name="time_end" value="<?= e(substr($edit['time_end'], 0, 5)) ?>" required></label>
        <label>القاعة <input type="text" name="room" value="<?= e($edit['room']) ?>" required></label>
        <label>استاذ المقرر <input type="text" name="instructor" value="<?= e($edit['instructor'] === 'TBA' ? '' : $edit['instructor']) ?>"></label>
        <label>السعة <input type="number" name="capacity" value="<?= (int) $edit['capacity'] ?>" min="1" max="200"></label>
    </div>
    <button class="btn primary"><?= $edit['id'] ? 'تحديث الفصل' : 'إضافة الفصل' ?></button>
    <?php if ($edit['id']): ?><a class="btn" href="offerings.php">إلغاء</a><?php endif; ?>
</form>
<form class="search" method="get"><input type="text" name="q" value="<?= e($q) ?>" placeholder="بحث بالرمز أو العنوان أو الشعبة أو القاعة"><button class="btn">بحث</button></form>
<table>
    <tr><th>الرمز</th><th>الوصف</th><th class="num">عدد الساعات</th><th>الشعبة</th><th>الجدول</th><th>القاعة</th><th>استاذ المقرر</th><th>المسجّلون</th><th></th></tr>
    <?php foreach ($list as $o): $pct = $o['capacity'] ? $o['enrolled'] / $o['capacity'] : 0; ?>
        <tr><td><b><?= e($o['code']) ?></b></td><td><?= e($o['title']) ?></td><td class="num"><?= $o['units'] ?></td><td><?= e($o['section']) ?></td>
            <td><?= e(fmt_sched($o)) ?></td><td><?= e($o['room']) ?></td><td><?= e(instructor_label($o['instructor'])) ?></td>
            <td style="min-width:110px"><small><?= $o['enrolled'] ?>/<?= $o['capacity'] ?></small><div class="bar"><div class="<?= $pct >= 1 ? 'full' : ($pct >= .8 ? 'busy' : '') ?>" style="width: <?= min(100, round($pct * 100)) ?>%"></div></div></td>
            <td class="actions"><a class="btn small" href="class_list.php?id=<?= $o['id'] ?>">كشف الفصل</a> <a class="btn small" href="?edit=<?= $o['id'] ?>">تعديل</a>
                <form method="post" onsubmit="return confirm('حذف هذا الفصل؟')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $o['id'] ?>"><button class="btn small danger">حذف</button></form></td></tr>
    <?php endforeach; ?>
</table>
<script>
(function () {
    var dd = document.getElementById('days-dropdown');
    var summary = document.getElementById('days-summary');
    if (!dd || !summary) return;
    function updateDaysText() {
        var checked = Array.from(dd.querySelectorAll('input[type="checkbox"]:checked')).map(function (cb) { return cb.value; });
        if (checked.length) {
            summary.textContent = checked.join('، ');
            summary.classList.remove('placeholder');
        } else {
            summary.textContent = '-- اختر الأيام --';
            summary.classList.add('placeholder');
        }
    }
    dd.addEventListener('change', updateDaysText);
    document.addEventListener('click', function (e) {
        if (dd.open && !dd.contains(e.target)) dd.open = false;
    });
})();
</script>
<?php page_footer();
