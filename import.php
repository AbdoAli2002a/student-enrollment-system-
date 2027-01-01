<?php
require 'config.php';
require_login();
require __DIR__ . '/includes/importer.php';

if (isset($_GET['download'])) {
    $which = $_GET['download'];
    if ($which === 'template') {
        xlsx_download('enrollment-import-template.xlsx', build_excel_workbook(false));
    } elseif ($which === 'export') {
        xlsx_download('enrollment-data-' . date('Y-m-d') . '.xlsx', build_excel_workbook(true));
    }
}

$term = current_term();
$schema = import_schema();
$errors = [];
$report = null;
$selectedScope = $_POST['scope'] ?? 'auto';
$selectedMode = ($_POST['mode'] ?? 'update') === 'skip' ? 'skip' : 'update';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $file = $_FILES['excel_file'] ?? null;

    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'يرجى اختيار ملف إكسيل (.xlsx) أولاً.';
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'حدث خطأ أثناء رفع الملف (رمز الخطأ: ' . (int) $file['error'] . ').';
    } elseif ($file['size'] > 10 * 1024 * 1024) {
        $errors[] = 'حجم الملف يتجاوز الحد المسموح (10 ميجابايت).';
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            $errors[] = 'صيغة الملف غير مدعومة. يرجى رفع ملف إكسيل بصيغة (.xlsx) فقط.';
        } else {
            try {
                if (!isset($schema[$selectedScope])) {
                    $selectedScope = 'auto';
                }
                $report = import_excel_file($file['tmp_name'], $selectedScope, $selectedMode);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
    }
}

$allPrograms = programs();
page_header('استيراد وتصدير Excel');
?>
<div class="title-row">
    <h1>استيراد وتصدير البيانات عبر Excel</h1>
    <span class="badge term"><?= e(term_label($term)) ?></span>
</div>

<?php if ($errors): ?>
    <div class="alert error"><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<?php if ($report): ?>
    <?php $t = $report['totals']; ?>
    <div class="alert <?= $t['errors'] > 0 && ($t['inserted'] + $t['updated']) === 0 ? 'error' : ($t['errors'] > 0 ? 'warning' : 'success') ?>">
        <strong>اكتملت معالجة ملف الإكسيل:</strong>
        تمت إضافة <b><?= $t['inserted'] ?></b> سجل، وتحديث <b><?= $t['updated'] ?></b>، وتخطي <b><?= $t['skipped'] ?></b><?= $t['errors'] ? '، مع وجود <b>' . $t['errors'] . '</b> ملاحظة/خطأ.' : '.' ?>
    </div>

    <div class="cards cards-4">
        <div class="card green"><span>تمت إضافته</span><strong><?= $t['inserted'] ?></strong></div>
        <div class="card blue"><span>تم تحديثه</span><strong><?= $t['updated'] ?></strong></div>
        <div class="card yellow"><span>تم تخطيه</span><strong><?= $t['skipped'] ?></strong></div>
        <div class="card red"><span>أخطاء / مرفوض</span><strong><?= $t['errors'] ?></strong></div>
    </div>

    <div class="panel">
        <h2>تفاصيل النتائج حسب الورقة</h2>
        <table>
            <tr><th>القسم</th><th>اسم الورقة</th><th class="num">إضافة</th><th class="num">تحديث</th><th class="num">تخطي</th><th class="num">أخطاء</th></tr>
            <?php foreach ($report['results'] as $r): ?>
                <tr>
                    <td><b><?= e($r['label']) ?></b></td>
                    <td><?= e($r['sheet']) ?></td>
                    <td class="num"><span class="badge enrolled"><?= $r['inserted'] ?></span></td>
                    <td class="num"><span class="badge term"><?= $r['updated'] ?></span></td>
                    <td class="num"><?= $r['skipped'] ?></td>
                    <td class="num"><?= count($r['errors']) ? '<span class="badge full">' . count($r['errors']) . '</span>' : '0' ?></td>
                </tr>
            <?php endforeach; ?>
        </table>

        <?php
        $allRowErrors = [];
        foreach ($report['results'] as $r) {
            foreach ($r['errors'] as $err) {
                $allRowErrors[] = '[' . $r['label'] . '] ' . $err;
            }
        }
        ?>
        <?php if ($allRowErrors): ?>
            <h2 style="margin-top:14px; color:#991b1b;">تفاصيل الصفوف التي لم تُحفظ</h2>
            <ul class="import-errors">
                <?php foreach ($allRowErrors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="grid2">
    <div class="panel">
        <h2>1. تحميل ملف الإكسيل (القالب)</h2>
        <p class="muted">
            يحتوي ملف الإكسيل على أوراق عمل منظمة لكل أجزاء الموقع:
            <b>البرامج</b>، <b>المقررات</b>، <b>الطلاب</b>، <b>جدول_الفصول</b>، و<b>التسجيلات</b>، بالإضافة إلى ورقة <b>التعليمات</b>.
        </p>
        <div class="import-actions">
            <a class="btn primary" href="import.php?download=template">&#11015; تحميل قالب الإكسيل الفارغ (.xlsx)</a>
            <a class="btn" href="import.php?download=export">&#128229; تصدير البيانات الحالية إلى Excel (.xlsx)</a>
        </div>
        <div class="import-steps">
            <div><b>الخطوة 1:</b> نزّل قالب الإكسيل الفارغ (أو صدّر البيانات الحالية للتعديل عليها).</div>
            <div><b>الخطوة 2:</b> افتح الملف في Excel أو Google Sheets وأضف بياناتك في الأوراق التي تحتاجها.</div>
            <div><b>الخطوة 3:</b> احفظ الملف بصيغة <code>.xlsx</code> وارفعه من النموذج المقابل ليتم تخزين البيانات تلقائياً.</div>
        </div>
    </div>

    <form method="post" enctype="multipart/form-data" class="panel form">
        <h2>2. رفع ملف الإكسيل وتخزين البيانات</h2>
        <?= csrf_field() ?>
        <label>اختر ملف الإكسيل (.xlsx)
            <input type="file" name="excel_file" accept=".xlsx" required>
        </label>
        <div class="row">
            <label>نطاق الاستيراد
                <select name="scope">
                    <option value="auto"<?= $selectedScope === 'auto' ? ' selected' : '' ?>>تلقائي (جميع الأوراق بالترتيب)</option>
                    <?php foreach ($schema as $key => $meta): ?>
                        <option value="<?= e($key) ?>"<?= $selectedScope === $key ? ' selected' : '' ?>><?= e($meta['label']) ?> فقط</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>عند وجود سجل مكرر
                <select name="mode">
                    <option value="update"<?= $selectedMode === 'update' ? ' selected' : '' ?>>تحديث الموجود وإضافة الجديد</option>
                    <option value="skip"<?= $selectedMode === 'skip' ? ' selected' : '' ?>>تخطي الموجود (إضافة الجديد فقط)</option>
                </select>
            </label>
        </div>
        <button class="btn success">&#11014; رفع الملف وحفظ البيانات في قاعدة البيانات</button>
    </form>
</div>

<div class="panel">
    <h2>مرجع سريع لأعمدة أوراق الإكسيل</h2>
    <table>
        <tr><th>اسم الورقة</th><th>القسم في الموقع</th><th>الأعمدة المطلوبة والاختيارية (* تعني مطلوب)</th></tr>
        <?php foreach ($schema as $meta): ?>
            <tr>
                <td><code><?= e($meta['sheet']) ?></code></td>
                <td><b><?= e($meta['label']) ?></b></td>
                <td><?= e(implode(' | ', array_column($meta['columns'], 'label'))) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
    <?php if ($allPrograms): ?>
        <p class="muted" style="margin-bottom:8px;">
            <b>رموز البرامج المسجلة حالياً:</b>
            <?php foreach ($allPrograms as $i => $p): ?>
                <?= $i > 0 ? ' &middot; ' : '' ?><code><?= e($p['code']) ?></code> (<?= e($p['name']) ?>)
            <?php endforeach; ?>
        </p>
    <?php endif; ?>
    <p class="muted" style="margin-bottom:8px;">
        <b>الشُعب المعتمدة:</b> <?= e(implode(' · ', available_sections())) ?>
    </p>
    <p class="muted" style="margin-bottom:0;">
        <b>الأيام المعتمدة:</b> <?= e(implode(' · ', week_days())) ?>
    </p>
</div>

<?php page_footer();
