<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('settings.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    try {
        if ($do === 'test') {
            $ok = send_mail(post('to'), 'Test email', mail_wrap('Test', '<p>Email settings are working ✅</p>'));
            flash($ok ? 'success' : 'danger', $ok ? 'Test email sent to ' . e(post('to')) . '. Check the inbox (and Spam folder).' : '<b>Test email failed.</b><br>' . e($GLOBALS['MAIL_LAST_ERROR'] ?? 'Unknown error'));
        } elseif ($do === 'testsms') {
            $err = null; $ok = send_sms(post('to'), 'Test SMS from ' . S('site_name') . '. SMS gateway is working.', $err);
            flash($ok ? 'success' : 'danger', $ok ? 'Test SMS sent to ' . e(post('to')) : '<b>SMS failed.</b> ' . e($err));
        } elseif ($do === 'regen') { set_setting('api_key', bin2hex(random_bytes(16))); flash('success', 'New API key generated.');
        } elseif ($do === 'runrem') { $r = run_reminders(200); flash('success', "Reminders run: {$r['sent']} emails sent, {$r['failed']} failed, {$r['skipped']} skipped (no email)" . (S('sms_auto') === '1' ? ", {$r['sms']} SMS sent." : '.'));
        } else {
            $text = ['site_name', 'site_short', 'tagline', 'phone', 'email', 'address', 'site_url', 'whatsapp', 'about', 'receipt_footer', 'currency', 'student_prefix', 'doc_ext', 'reminder_days', 'tax_mode', 'tax_name', 'ntn',
                     'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'mail_from', 'sms_api_url', 'sms_api_post'];
            $num = ['max_image_mb', 'max_doc_mb', 'tax_rate', 'id_valid_years'];
            $chk = ['reminders_enabled', 'auto_reminders', 'id_need_payment', 'admissions_open', 'smtp_noverify', 'sms_auto', 'student_full_edit'];
            foreach (['site_url'] as $k) if (post($k) !== '' && !preg_match('#^https?://[^\s"<>]+$#i', post($k))) throw new RuntimeException('Link is not valid: ' . $k);
            foreach ($text as $k) set_setting($k, $k === 'history' ? mb_substr(str_replace("\r\n", "\n", (string)($_POST['history'] ?? '')), 0, 8000) : mb_substr(post($k), 0, 2000));
            $tpl = str_replace("\r\n", "\n", trim((string)($_POST['wa_template'] ?? ''))); set_setting('wa_template', $tpl === '' || $tpl === REMIND_TEMPLATE ? '' : $tpl);
            foreach ($num as $k) set_setting($k, (string)max(0, (float)post($k)));
            foreach ($chk as $k) set_setting($k, !empty($_POST[$k]) ? '1' : '0');
            if (post('smtp_pass') !== '') set_setting('smtp_pass', $_POST['smtp_pass']);
            foreach (['logo' => ['logo', 500, true], 'favicon' => ['logo', 128, true], 'hero' => ['site', 1600, false]] as $k => [$sub, $w, $png]) {
                if ($f = save_image($k, $sub, $w, $png)) { delete_upload(S($k)); set_setting($k, $f); }
            }
            audit('settings_save'); flash('success', 'Settings saved.');
        }
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
    redirect('app/settings.php');
}
page_start('Settings');
echo "<div class='alert alert-light border d-flex align-items-center gap-2'><i class='bi bi-building fs-4'></i><div>The name, logo, address and phone below are for your <b>main institute</b>. Have a second name (e.g. Medical / Nursing wing) with its own logo? Add it in <a href='institutes.php'><b>Institutes</b></a> and pick it inside each course.</div></div>";
$cronUrl = site_url() . 'cron/reminders.php?key=' . S('cron_key');
?>
<form method="post" enctype="multipart/form-data"><?= csrf() ?>
<div class="card mb-3"><div class="card-header">Institute & website</div><div class="card-body"><div class="row g-3">
<?php f_input('site_name', 'Institute name', S('site_name'), 'text', 'required'); f_input('site_short', 'Short name (sidebar)', S('site_short')); f_input('tagline', 'Tagline', S('tagline'), 'text', '', 'col-12');
f_input('phone', 'Phone', S('phone')); f_input('email', 'Official email', S('email'), 'email'); f_input('whatsapp', 'WhatsApp number', S('whatsapp')); f_input('site_url', 'Website URL (for emails)', S('site_url'), 'url', 'placeholder="https://yourcollege.edu.pk/"');
f_input('address', 'Address', S('address'), 'text', '', 'col-12'); f_area('about', 'About the college (shown on website)', S('about'), 3);
echo "<div class='col-md-4'><label class='form-label'>Logo (PNG/JPG)</label>" . (S('logo') ? "<div class='mb-1'><img src='" . e(img(S('logo'))) . "' style='max-height:50px'></div>" : '') . "<input type='file' name='logo' class='form-control' accept='image/*'></div>";
echo "<div class='col-md-4'><label class='form-label'>Favicon</label><input type='file' name='favicon' class='form-control' accept='image/*'></div>";
echo "<div class='col-md-4'><label class='form-label'>Website banner image</label><input type='file' name='hero' class='form-control' accept='image/*'></div>";
f_check('admissions_open', 'Admissions open (master switch for website Apply buttons)', S('admissions_open', '1') === '1', 'col-12'); ?></div></div></div>

<div class="alert alert-info d-flex align-items-center gap-2" id="seo"><i class="bi bi-graph-up-arrow fs-4"></i><div><b>Google / SEO, Facebook links, history and website pages</b> are now in <a href="seo.php"><b>Website → SEO &amp; Pages</b></a>.</div></div>
<div class="card mb-3"><div class="card-header">Fees, receipts & ID card</div><div class="card-body"><div class="row g-3">
<?php f_input('currency', 'Currency', S('currency', 'PKR'), 'text', '', 'col-md-3'); f_input('student_prefix', 'Student ID prefix', S('student_prefix', 'TC'), 'text', '', 'col-md-3'); f_input('id_valid_years', 'ID card valid (years)', S('id_valid_years', 1), 'number', 'step="0.5" min="0.5"', 'col-md-3');
f_check('id_need_payment', 'ID card only after first fee payment', S('id_need_payment', '1') === '1', 'col-md-3'); f_input('receipt_footer', 'Receipt footer text', S('receipt_footer'), 'text', '', 'col-12'); ?></div></div></div>

<div class="card mb-3" id="student-profile"><div class="card-header"><i class="bi bi-person-gear"></i> Student portal — profile editing</div><div class="card-body"><div class="row g-3">
<?php f_check('student_full_edit', 'Students can edit their FULL profile (name, father name, CNIC, date of birth, gender, address, education)', S('student_full_edit', '0') === '1', 'col-12'); ?>
<div class="col-12 small text-muted"><b>Off:</b> students can change only email, phone, photo and password. <b>On:</b> they can also correct their personal details.
Fees, course, batch, shift, admission date, status and student ID can <b>never</b> be changed by students. Every change is saved in Logs (who changed what).</div></div></div></div>
<div class="card mb-3"><div class="card-header">Upload limits (assignments, photos, gallery)</div><div class="card-body"><div class="row g-3">
<?php f_input('max_image_mb', 'Max image size (MB, min 15 — photos are auto-shrunk)', S('max_image_mb', 15), 'number', 'step="1" min="15"', 'col-md-3'); f_input('max_doc_mb', 'Max document size (MB)', S('max_doc_mb', 5), 'number', 'step="0.5" min="0.1"', 'col-md-3'); f_input('doc_ext', 'Allowed document types', S('doc_ext'), 'text', '', 'col-md-6'); ?>
<div class="col-12 small text-muted">Server limit right now: upload_max_filesize = <b><?= e(ini_get('upload_max_filesize')) ?></b>, post_max_size = <b><?= e(ini_get('post_max_size')) ?></b>. Photos are compressed in the browser before upload (usually under 500 KB) and resized again on the server, so big mobile photos work even with a 2M server limit. Documents still need the server limit to be big enough (raise it in php.ini / cPanel "MultiPHP INI Editor").</div></div></div></div>

<div class="card mb-3"><div class="card-header">Reminders</div><div class="card-body"><div class="row g-3">
<?php f_check('reminders_enabled', 'Send fee reminder emails', S('reminders_enabled', '1') === '1', 'col-md-4'); f_input('reminder_days', 'Days before due date (comma separated)', S('reminder_days', '3,1,0'), 'text', '', 'col-md-4'); f_check('auto_reminders', 'Auto-run once a day when staff open dashboard (if no cron)', S('auto_reminders', '1') === '1', 'col-md-4'); ?>
<div class="col-12 small text-muted">Overdue installments get a weekly reminder automatically. Last run: <b><?= e(S('reminders_last_run', 'never')) ?></b>.<br>Best practice — add a daily cron job in cPanel: <code>curl -s "<?= e($cronUrl) ?>" >/dev/null</code></div></div></div></div>

<div class="card mb-3"><div class="card-header">Tax (FBR)</div><div class="card-body"><div class="row g-3">
<?php f_select('tax_mode', 'Tax mode', ['none' => 'No tax', 'income' => 'Liability = rate % of fees collected (not added to student bill)', 'inclusive' => 'Fee already includes tax (extract tax from each payment)'], S('tax_mode', 'none'), '', 'col-md-6', null);
f_input('tax_rate', 'Rate %', S('tax_rate', 0), 'number', 'step="0.01" min="0" max="100"', 'col-md-2'); f_input('tax_name', 'Tax name', S('tax_name', 'Income Tax (FBR)'), 'text', '', 'col-md-4'); f_input('ntn', 'Institute NTN / STRN', S('ntn'), 'text', '', 'col-md-4'); ?>
<div class="col-12 small text-muted">Rates and applicability depend on your legal status (AOP/company/trust), province and current Finance Act. Confirm the correct rate with your tax consultant before relying on these figures.</div></div></div></div>

<div class="card mb-3"><div class="card-header">Email (SMTP)</div><div class="card-body"><div class="row g-3">
<?php f_input('smtp_host', 'SMTP host', S('smtp_host'), 'text', 'placeholder="mail.yourdomain.com or smtp.gmail.com"', 'col-md-4'); f_input('smtp_port', 'Port', S('smtp_port', 587), 'number', '', 'col-md-2');
f_select('smtp_secure', 'Encryption', ['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', 'none' => 'None'], S('smtp_secure', 'tls'), '', 'col-md-3', null); f_input('mail_from', 'From email', S('mail_from'), 'email', '', 'col-md-3');
f_input('smtp_user', 'SMTP username', S('smtp_user'), 'text', 'autocomplete="off"', 'col-md-6'); f_input('smtp_pass', 'SMTP password' . (S('smtp_pass') ? ' (saved — leave blank to keep)' : ''), '', 'password', 'autocomplete="new-password"', 'col-md-6'); ?>
<?php f_check('smtp_noverify', 'Do not verify SSL certificate (tick only if you get a certificate / connect error, e.g. on XAMPP)', S('smtp_noverify') === '1', 'col-12'); ?>
<div class="col-12 small"><div class="alert alert-light border mb-0"><b>Which settings to use?</b><br>
<b>Gmail:</b> host <code>smtp.gmail.com</code>, port <code>587</code>, TLS, username = full Gmail address, password = <b>App Password</b> (Google Account &gt; Security &gt; 2-Step Verification &gt; App passwords — 16 letters). Normal Gmail password will NOT work.<br>
<b>cPanel email:</b> create an email account in cPanel (e.g. info@yourdomain.com), host <code>mail.yourdomain.com</code>, port <code>465</code>, SSL, username = that email, its password.<br>
<b>XAMPP (local computer):</b> leaving host empty does not work — use Gmail settings above.</div></div></div></div></div>
<div class="card mb-3" id="sms"><div class="card-header"><i class="bi bi-whatsapp"></i> SMS / WhatsApp fee reminders</div><div class="card-body"><div class="row g-3">
<div class="col-lg-6"><label class="form-label">Reminder message (WhatsApp &amp; SMS)</label><textarea name="wa_template" rows="9" class="form-control" style="font-size:13px"><?= e(S('wa_template', REMIND_TEMPLATE)) ?></textarea>
<div class="form-text">Words in { } are filled in automatically: {name} {father} {student_no} {course} {installment} {due_now} {remaining} {due_date} {currency} {institute} {phone}. Empty the box and save to get the default message back.</div></div>
<div class="col-lg-6 small"><div class="alert alert-light border"><b>WhatsApp button</b> (free, works now): in <a href="pending.php">Pending / Remaining</a> and on every student page there is a green WhatsApp button. It opens WhatsApp (web or phone) with this message already typed — you only press Send.<br><br>
<b>Automatic SMS</b> (no clicking) needs an account with an SMS company (bulk / branded SMS provider). They give you an "HTTP API" link. Paste it below and put <code>{phone}</code> where the number goes and <code>{message}</code> where the text goes. Example:<br><code>https://sms-provider.pk/api/send?user=ABC&amp;pass=XYZ&amp;to={phone}&amp;text={message}</code><br>
<code>{phone}</code> = 923001234567, <code>{phone0}</code> = 03001234567.</div></div>
<?php f_input('sms_api_url', 'SMS gateway API link (optional)', S('sms_api_url'), 'text', 'placeholder="https://.../send?to={phone}&message={message}&key=..."', 'col-md-8'); f_input('sms_api_post', 'POST body (only if your provider needs POST)', S('sms_api_post'), 'text', 'placeholder="leave empty for GET"', 'col-md-4');
f_check('sms_auto', 'Send automatic SMS reminders on due dates (same days as email reminders)', S('sms_auto') === '1', 'col-12'); ?></div></div></div>
<button class="btn btn-navy btn-lg mb-4">Save all settings</button></form>

<?php
$logoOk = null; if (S('logo')) { $lf = ROOT . '/uploads/' . S('logo'); $logoOk = is_file($lf); if ($logoOk) { try { require_once ROOT . '/inc/pdf.php'; $tp = new TPDF(); $tp->AddPage(); $logoOk = pdf_img_box($tp, S('logo'), 0, 0, 20, 20); } catch (Throwable $e) { $logoOk = false; } } }
$checks = [['GD image library (photos, logo)', extension_loaded('gd'), 'Enable "extension=gd" in php.ini (XAMPP: C:\\xampp\\php\\php.ini) and restart Apache.'],
           ['ZIP (Excel .xlsx import)', class_exists('ZipArchive'), 'Enable "extension=zip" in php.ini, or import CSV files instead.'],
           ['OpenSSL (secure email)', extension_loaded('openssl'), 'Enable "extension=openssl" in php.ini — needed for Gmail / SSL email.'],
           ['Logo uploaded', (bool)S('logo'), 'Upload your logo above (Institute & website > Logo) and press Save. It appears on website, receipts and ID cards.'],
           ['Logo works in PDF (receipt / ID card)', $logoOk === true, $logoOk === null ? 'Upload a logo first.' : 'Logo file is missing or unreadable — upload it again (PNG or JPG).'],
           ['Email (SMTP) configured', (bool)S('smtp_host'), 'Fill the Email (SMTP) section above, save, then send a test email.'],
           ['Upload limit', true, 'upload_max_filesize = ' . ini_get('upload_max_filesize') . ', post_max_size = ' . ini_get('post_max_size') . ' (photos are compressed automatically)']]; ?>
<div class="card mb-3"><div class="card-header"><i class="bi bi-clipboard-check"></i> System check</div><div class="card-body p-0"><table class="table mb-0 small"><?php foreach ($checks as [$l, $ok, $fix]): ?><tr><td style="width:36px" class="text-center"><?= $ok ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-x-circle-fill text-danger"></i>' ?></td><td><b><?= e($l) ?></b><?= $ok && $l !== 'Upload limit' ? '' : '<br><span class="text-muted">' . e($fix) . '</span>' ?></td></tr><?php endforeach; ?></table></div></div>
<div class="row g-3"><div class="col-md-4"><div class="card"><div class="card-header">Send test email</div><div class="card-body"><form method="post" class="d-flex gap-2"><?= csrf() ?><input type="hidden" name="do" value="test"><input type="email" name="to" class="form-control" required placeholder="you@example.com" value="<?= e(me()['email']) ?>"><button class="btn btn-teal">Send</button></form></div></div></div>
<?php if (S('sms_api_url')): ?><div class="col-md-4"><div class="card"><div class="card-header">Send test SMS</div><div class="card-body"><form method="post" class="d-flex gap-2"><?= csrf() ?><input type="hidden" name="do" value="testsms"><input name="to" class="form-control" required placeholder="03xxxxxxxxx"><button class="btn btn-teal">Send</button></form></div></div></div><?php endif; ?>
<div class="col-md-4"><div class="card"><div class="card-header">Run reminders now</div><div class="card-body"><form method="post"><?= csrf() ?><input type="hidden" name="do" value="runrem"><button class="btn btn-outline-primary">Send due reminders</button></form></div></div></div>
<div class="col-md-4"><div class="card"><div class="card-header">Website API key</div><div class="card-body small">Use this if you have a separate website that posts applications to <code><?= e(site_url()) ?>api/apply.php</code>.<br><code><?= e(S('api_key')) ?></code>
<form method="post" class="mt-2" data-confirm="Old key will stop working. Continue?"><?= csrf() ?><input type="hidden" name="do" value="regen"><button class="btn btn-sm btn-outline-danger">Regenerate</button></form></div></div></div></div>
<?php page_end();
