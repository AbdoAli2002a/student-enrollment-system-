<?php
/**
 * Feature 3: Notification Settings & Log
 * Admin page to configure email/SMS notification providers.
 */
require 'config.php';
require_admin();
$errors = [];
$success = false;

$ns = get_notification_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'save') {
        // Validate and save settings
        $data = [
            'notification_enabled' => isset($_POST['notification_enabled']) ? '1' : '0',
            'notification_channel' => in_array($_POST['notification_channel'] ?? '', ['email', 'sms', 'both'], true)
                ? $_POST['notification_channel'] : 'email',
            'smtp_host'       => trim($_POST['smtp_host'] ?? ''),
            'smtp_port'       => (int) ($_POST['smtp_port'] ?? 587),
            'smtp_user'       => trim($_POST['smtp_user'] ?? ''),
            'smtp_pass'       => $_POST['smtp_pass'] ?? '',
            'smtp_from_email' => trim($_POST['smtp_from_email'] ?? ''),
            'smtp_from_name'  => trim($_POST['smtp_from_name'] ?? ''),
            'smtp_encryption' => in_array($_POST['smtp_encryption'] ?? '', ['tls', 'ssl', 'none'], true)
                ? $_POST['smtp_encryption'] : 'tls',
            'sms_provider'      => 'twilio',
            'sms_account_sid'   => trim($_POST['sms_account_sid'] ?? ''),
            'sms_auth_token'    => trim($_POST['sms_auth_token'] ?? ''),
            'sms_from_number'   => trim($_POST['sms_from_number'] ?? ''),
            'sandbox_mode'      => isset($_POST['sandbox_mode']) ? '1' : '0',
        ];

        // Validate email format
        if ($data['smtp_from_email'] !== '' && !filter_var($data['smtp_from_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'عنوان البريد الإلكتروني للمُرسل غير صالح.';
        }
        if ($data['smtp_port'] < 1 || $data['smtp_port'] > 65535) {
            $errors[] = 'رقم المنفذ يجب أن يكون بين 1 و 65535.';
        }

        if (!$errors) {
            save_notification_settings($data);
            $ns = $data;
            flash('تم حفظ إعدادات الإشعارات.');
            redirect('notification_settings.php');
        }
    }

    if ($action === 'test') {
        // Send a test notification
        $testEmail = trim($_POST['test_email'] ?? '');
        if ($testEmail === '' || !filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'أدخل عنوان بريد إلكتروني صالح للاختبار.';
        } else {
            $isSandbox = !empty($ns['sandbox_mode']) && $ns['sandbox_mode'] === '1';
            $body = "هذه رسالة اختبار من نظام الإشعارات.\n\n";
            $body .= "الوقت: " . date('Y-m-d H:i:s') . "\n";
            $body .= "الوضع: " . ($isSandbox ? 'وضع الاختبار (Sandbox)' : 'وضع الإنتاج') . "\n\n";
            $body .= e(SITE_NAME);

            send_email_notification(
                0, 0, $testEmail,
                'اختبار إشعارات نظام التسجيل',
                $body, $ns, $isSandbox
            );

            if ($isSandbox) {
                flash('تم تسجيل الرسالة في وضع الاختبار (لم تُرسل فعلياً). راجع سجل الإشعارات أدناه.', 'warning');
            } else {
                flash('تم إرسال رسالة الاختبار. تحقق من صندوق الوارد.');
            }
            redirect('notification_settings.php');
        }
    }

    if ($action === 'clear_log') {
        db()->exec('DELETE FROM notification_log');
        flash('تم مسح سجل الإشعارات.');
        redirect('notification_settings.php');
    }
}

// Get recent notification log
$log = db()->query('SELECT nl.*, st.student_no, st.first_name, st.last_name
    FROM notification_log nl
    LEFT JOIN students st ON st.id = nl.student_id
    ORDER BY nl.created_at DESC LIMIT 20')->fetchAll();

page_header('إعدادات الإشعارات');
?>
<h1>إعدادات الإشعارات</h1>
<?php if ($errors): ?><div class="alert error"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>

<div class="grid2">
    <div>
        <form method="post" class="panel form">
            <h2>الإعدادات العامة</h2>
            <?= csrf_field() ?><input type="hidden" name="action" value="save">

            <label class="check">
                <input type="checkbox" name="notification_enabled" value="1"<?= ($ns['notification_enabled'] ?? '0') === '1' ? ' checked' : '' ?>>
                تفعيل الإشعارات
            </label>
            <label class="check">
                <input type="checkbox" name="sandbox_mode" value="1"<?= ($ns['sandbox_mode'] ?? '1') === '1' ? ' checked' : '' ?>>
                وضع الاختبار (Sandbox) — تسجيل بدون إرسال فعلي
            </label>
            <label>قناة الإشعار
                <select name="notification_channel">
                    <option value="email"<?= ($ns['notification_channel'] ?? '') === 'email' ? ' selected' : '' ?>>البريد الإلكتروني فقط</option>
                    <option value="sms"<?= ($ns['notification_channel'] ?? '') === 'sms' ? ' selected' : '' ?>>الرسائل النصية فقط</option>
                    <option value="both"<?= ($ns['notification_channel'] ?? '') === 'both' ? ' selected' : '' ?>>كلاهما</option>
                </select>
            </label>

            <h2>إعدادات البريد الإلكتروني (SMTP)</h2>
            <div class="row">
                <label>خادم SMTP <input type="text" name="smtp_host" value="<?= e($ns['smtp_host'] ?? '') ?>" placeholder="smtp.gmail.com"></label>
                <label>المنفذ <input type="number" name="smtp_port" value="<?= (int) ($ns['smtp_port'] ?? 587) ?>" min="1" max="65535"></label>
                <label>التشفير
                    <select name="smtp_encryption">
                        <option value="tls"<?= ($ns['smtp_encryption'] ?? '') === 'tls' ? ' selected' : '' ?>>TLS</option>
                        <option value="ssl"<?= ($ns['smtp_encryption'] ?? '') === 'ssl' ? ' selected' : '' ?>>SSL</option>
                        <option value="none"<?= ($ns['smtp_encryption'] ?? '') === 'none' ? ' selected' : '' ?>>بدون</option>
                    </select>
                </label>
            </div>
            <div class="row">
                <label>اسم المستخدم <input type="text" name="smtp_user" value="<?= e($ns['smtp_user'] ?? '') ?>" placeholder="user@example.com"></label>
                <label>كلمة المرور <input type="password" name="smtp_pass" value="<?= e($ns['smtp_pass'] ?? '') ?>"></label>
            </div>
            <div class="row">
                <label>البريد المُرسل <input type="email" name="smtp_from_email" value="<?= e($ns['smtp_from_email'] ?? '') ?>" placeholder="noreply@university.edu"></label>
                <label>اسم المُرسل <input type="text" name="smtp_from_name" value="<?= e($ns['smtp_from_name'] ?? '') ?>" placeholder="نظام التسجيل"></label>
            </div>

            <h2>إعدادات الرسائل النصية (Twilio)</h2>
            <div class="row">
                <label>Account SID <input type="text" name="sms_account_sid" value="<?= e($ns['sms_account_sid'] ?? '') ?>" placeholder="ACxxxxxxxxxxxxxxx"></label>
                <label>Auth Token <input type="password" name="sms_auth_token" value="<?= e($ns['sms_auth_token'] ?? '') ?>"></label>
            </div>
            <label>رقم المُرسل <input type="text" name="sms_from_number" value="<?= e($ns['sms_from_number'] ?? '') ?>" placeholder="+1234567890"></label>

            <button class="btn primary">حفظ الإعدادات</button>
        </form>

        <!-- Test notification -->
        <form method="post" class="panel form">
            <h2>إرسال رسالة اختبار</h2>
            <?= csrf_field() ?><input type="hidden" name="action" value="test">
            <div class="row">
                <label>البريد الإلكتروني <input type="email" name="test_email" placeholder="test@example.com" required></label>
                <label>&nbsp;<button class="btn primary">إرسال اختبار</button></label>
            </div>
        </form>
    </div>

    <div class="panel">
        <div class="title-row">
            <h2>سجل الإشعارات (آخر 20)</h2>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear_log">
                <button class="btn small danger" onclick="return confirm('مسح كل السجلات؟')">مسح السجل</button>
            </form>
        </div>
        <?php if ($log): ?>
        <table>
            <tr><th>الوقت</th><th>القناة</th><th>المستلم</th><th>الحالة</th><th>الطالب</th></tr>
            <?php foreach ($log as $l): ?>
                <tr>
                    <td><small><?= e(fmt_date($l['created_at'], true)) ?></small></td>
                    <td><?= $l['channel'] === 'email' ? '📧' : '📱' ?> <?= e($l['channel']) ?></td>
                    <td><small><?= e($l['recipient']) ?></small></td>
                    <td>
                        <?php if ($l['status'] === 'sent'): ?>
                            <span class="badge enrolled">تم الإرسال</span>
                        <?php elseif ($l['status'] === 'sandbox'): ?>
                            <span class="badge term">اختبار</span>
                        <?php else: ?>
                            <span class="badge full" title="<?= e($l['error_message'] ?? '') ?>">فشل</span>
                        <?php endif; ?>
                    </td>
                    <td><?= $l['student_no'] ? e($l['student_no'] . ' - ' . $l['first_name']) : '—' ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
            <p class="muted">لا توجد سجلات بعد.</p>
        <?php endif; ?>
    </div>
</div>
<?php page_footer();
