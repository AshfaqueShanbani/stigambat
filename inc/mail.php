<?php
// Email via PHPMailer (SMTP from Settings, or PHP mail() if SMTP host is empty)

function mail_wrap(string $title, string $html): string {
    $n = e(S('site_name', 'Technical College'));
    return "<div style='font-family:Segoe UI,Arial,sans-serif;max-width:600px;margin:auto;border:1px solid #e3e8ee;border-radius:10px;overflow:hidden'>
      <div style='background:#1b3a5c;color:#fff;padding:18px 22px'><div style='font-size:18px;font-weight:600'>$n</div><div style='opacity:.8;font-size:13px'>" . e($title) . "</div></div>
      <div style='padding:22px;color:#2c3e50;font-size:14px;line-height:1.6'>$html</div>
      <div style='background:#f5f7fa;padding:12px 22px;font-size:12px;color:#7f8c8d'>" . e(S('address')) . " &middot; " . e(S('phone')) . " &middot; " . e(S('email')) . "<br>This is an automated message.<br><span style='color:#9aa8b6'>Powered by Techlancepvt.com &middot; info@techlancepvt.com &middot; 03011188861</span></div></div>";
}

$GLOBALS['MAIL_LAST_ERROR'] = '';
function mail_log(string $to, string $subject, string $status, ?string $err = null): void {
    try { ex("INSERT INTO email_log (to_email,subject,status,error) VALUES (?,?,?,?)", [$to, mb_substr($subject, 0, 200), $status, $err !== null ? mb_substr($err, 0, 250) : null]); } catch (Throwable $e) {}
}
/** Turn PHPMailer errors into advice a non-technical person can act on */
function mail_hint(string $err): string {
    $h = strtolower(S('smtp_host'));
    if (!S('smtp_host')) return 'SMTP host is empty, so PHP mail() was used. It does not work on XAMPP/localhost and often not on shared hosting — fill the SMTP settings.';
    if (str_contains($err, 'authenticate')) return str_contains($h, 'gmail') ? 'Gmail rejected the password. Use a Gmail "App Password" (Google Account > Security > 2-Step Verification > App passwords), not your normal Gmail password.' : 'Username or password is wrong. Use the full email address as username.';
    if (str_contains($err, 'connect')) return 'Could not reach the mail server. Check host and port (Gmail: smtp.gmail.com, port 587 + TLS. cPanel: mail.yourdomain.com, port 465 + SSL). Some hosts block outgoing SMTP — then use your cPanel email account. On XAMPP try ticking "Do not verify SSL certificate".';
    if (str_contains($err, 'certificate') || str_contains($err, 'ssl')) return 'SSL certificate problem. Tick "Do not verify SSL certificate" in Settings > Email and try again.';
    if (str_contains($err, 'sender') || str_contains($err, 'from')) return '"From email" must be the same as the SMTP username (or an address of that domain).';
    return '';
}
function send_mail(string $to, string $subject, string $html, array $attach = []): bool {
    $GLOBALS['MAIL_LAST_ERROR'] = '';
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $GLOBALS['MAIL_LAST_ERROR'] = 'Email address is not valid: ' . $to; return false; }
    require_once ROOT . '/vendor/phpmailer/Exception.php'; require_once ROOT . '/vendor/phpmailer/PHPMailer.php'; require_once ROOT . '/vendor/phpmailer/SMTP.php';
    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $m->CharSet = 'UTF-8';
        if (S('smtp_host')) {
            $m->isSMTP(); $m->Host = trim(S('smtp_host')); $port = (int)S('smtp_port', 587); $m->Port = $port;
            $sec = S('smtp_secure', 'tls');
            if ($port === 465) $sec = 'ssl'; elseif ($port === 587 && $sec === 'ssl') $sec = 'tls';     // most common mistake
            $m->SMTPSecure = $sec === 'ssl' ? 'ssl' : ($sec === 'tls' ? 'tls' : ''); $m->SMTPAutoTLS = $sec !== 'none';
            if (S('smtp_user')) { $m->SMTPAuth = true; $m->Username = trim(S('smtp_user')); $pw = (string)S('smtp_pass'); $m->Password = str_contains(strtolower(S('smtp_host')), 'gmail') ? str_replace(' ', '', $pw) : $pw; }
            if (S('smtp_noverify') === '1') $m->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]];
            $m->Timeout = 12;
        } else { $m->isMail(); }
        $from = S('mail_from') ?: (S('smtp_user') ?: (defined('ADMIN_EMAIL') && ADMIN_EMAIL ? ADMIN_EMAIL : 'noreply@' . preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'localhost')));
        if (S('smtp_user') && str_contains(strtolower(S('smtp_host')), 'gmail')) $from = trim(S('smtp_user'));   // Gmail only sends from the login address
        $m->setFrom($from, S('site_name', 'Technical College'));
        if (S('email') && S('email') !== $from) $m->addReplyTo(S('email'));
        $m->addAddress($to); $m->Subject = $subject; $m->isHTML(true); $m->Body = $html; $m->AltBody = trim(strip_tags(str_replace(['<br>', '</p>'], "\n", $html)));
        foreach ($attach as $name => $bin) $m->addStringAttachment($bin, $name);
        $m->send();
        mail_log($to, $subject, 'sent');
        return true;
    } catch (Throwable $e) {
        $err = trim($m->ErrorInfo ?: $e->getMessage());
        $GLOBALS['MAIL_LAST_ERROR'] = $err . (($h = mail_hint($err)) ? ' — ' . $h : '');
        mail_log($to, $subject, 'failed', $err);
        return false;
    }
}

function email_receipt(int $pid): bool {
    $p = payment_full($pid); if (!$p || !$p['student_email']) return false;
    require_once __DIR__ . '/pdf.php';
    $f = fin((int)$p['student_id']); $__b = brand_student((int)$p['student_id']);   // institute name / logo of this student's course
    $body = "<p>Dear <b>" . e($p['student_name']) . "</b>,</p><p>We have received your fee payment. Thank you!</p>
      <table cellpadding='6' style='border-collapse:collapse;font-size:14px'>
      <tr><td>Receipt No</td><td><b>" . e($p['receipt_no']) . "</b></td></tr>
      <tr><td>Amount received</td><td><b>" . e(cur()) . " " . money($p['amount']) . "</b></td></tr>
      <tr><td>Date</td><td>" . dfmt($p['paid_on']) . "</td></tr>
      <tr><td>Remaining balance</td><td>" . e(cur()) . " " . money($f['remaining']) . "</td></tr></table>
      <p>Your receipt is attached as a PDF.</p>";
    $ok = send_mail($p['student_email'], 'Fee receipt ' . $p['receipt_no'], mail_wrap('Fee Receipt', $body), ['Receipt-' . $p['receipt_no'] . '.pdf' => receipt_pdf($pid, 'S', 'a5')]);
    brand_use($__b); return $ok;
}

function email_welcome(array $s, string $username, string $password): bool {
    if (empty($s['email'])) return false;
    $__b = brand_course((int)($s['course_id'] ?? 0));
    $body = "<p>Dear <b>" . e($s['name']) . "</b>,</p><p>Congratulations! Your admission has been confirmed.</p>
      <p>Student ID: <b>" . e($s['student_no']) . "</b><br>Login: <a href='" . e(site_url() . 'login.php') . "'>" . e(site_url() . 'login.php') . "</a><br>
      Username: <b>" . e($username) . "</b><br>Password: <b>" . e($password) . "</b></p>
      <p>Please change your password after your first login. In your portal you can see your fee schedule, receipts, assignments, mock tests and ID card.</p>";
    $ok = send_mail($s['email'], 'Welcome — your admission is confirmed', mail_wrap('Admission Confirmed', $body)); brand_use($__b); return $ok;
}

function site_url(): string {
    if (S('site_url')) return rtrim(S('site_url'), '/') . '/';
    $h = $_SERVER['HTTP_HOST'] ?? 'localhost'; return ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . $h . BASE_URL;
}

/** Send due-date reminders. Safe to run many times a day: every reminder is sent once. */
function run_reminders(int $limit = 80): array {
    $res = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'sms' => 0]; $smsOn = S('sms_auto') === '1' && S('sms_api_url'); $smsFail = 0;
    $mailOn = S('reminders_enabled', '1') === '1';
    if (!$mailOn && !$smsOn) return $res;
    $days = array_filter(array_map('intval', explode(',', S('reminder_days', '3,1,0'))), fn($d) => $d >= 0);
    $jobs = [];
    foreach ($days as $d) {
        $kind = "d$d";
        foreach (qa("SELECT i.*, DATEDIFF(i.due_date, CURDATE()) left_days FROM fee_installments i WHERE i.status<>'paid' AND i.due_date = DATE_ADD(CURDATE(), INTERVAL ? DAY)", [$d]) as $i) $jobs[] = [$i, $kind, false];
    }
    foreach (qa("SELECT i.*, DATEDIFF(CURDATE(), i.due_date) over_days FROM fee_installments i WHERE i.status<>'paid' AND i.due_date < CURDATE() AND DATEDIFF(CURDATE(), i.due_date) <= 60") as $i)
        $jobs[] = [$i, 'o' . intdiv((int)$i['over_days'], 7), true];
    foreach ($jobs as [$i, $kind, $over]) {
        if ($res['sent'] + $res['failed'] >= $limit && (!$smsOn || $res['sms'] >= 200)) break;
        if ($smsOn && $smsFail < 3 && $res['sms'] < 200 && !qv("SELECT 1 FROM reminder_log WHERE installment_id=? AND kind=?", [(int)$i['id'], 's' . $kind])) {
            $st = q1(FIN_SQL . " WHERE s.id=? AND s.status='active' GROUP BY s.id", [(int)$i['student_id']]);
            if ($st && $st['remaining'] > 0 && intl_phone($st['phone'])) { $er = null;
                if (send_sms($st['phone'], reminder_text($st), $er)) { ex("INSERT IGNORE INTO reminder_log (installment_id,kind,sent_at) VALUES (?,?,NOW())", [(int)$i['id'], 's' . $kind]); $res['sms']++; } else $smsFail++; }
        }
        if (!$mailOn || qv("SELECT 1 FROM reminder_log WHERE installment_id=? AND kind=?", [(int)$i['id'], $kind])) continue;
        $s = q1("SELECT s.name, s.email, s.student_no, s.course_id, c.name course FROM students s JOIN courses c ON c.id=s.course_id WHERE s.id=? AND s.status='active'", [(int)$i['student_id']]);
        if (!$s || !$s['email']) { $res['skipped']++; continue; }
        $due = (float)$i['amount'] - (float)$i['paid']; $__b = brand_course((int)$s['course_id']);
        $when = $over ? "was due on <b>" . dfmt($i['due_date']) . "</b> and is now <b>overdue</b>" : (((int)$i['left_days'] === 0) ? "is due <b>today</b>" : "is due on <b>" . dfmt($i['due_date']) . "</b> (in " . (int)$i['left_days'] . " day" . ((int)$i['left_days'] > 1 ? 's' : '') . ")");
        $body = "<p>Dear <b>" . e($s['name']) . "</b> (" . e($s['student_no']) . "),</p><p>This is a reminder that your fee <b>" . e($i['label']) . "</b> for <b>" . e($s['course']) . "</b> $when.</p>
                 <p style='font-size:18px'>Amount payable: <b>" . e(cur()) . " " . money($due) . "</b></p><p>Please pay at the fee counter or contact the office. Ignore this message if you have already paid.</p>";
        $ok = send_mail($s['email'], ($over ? 'Overdue: ' : 'Fee reminder: ') . $i['label'], mail_wrap($over ? 'Fee Overdue' : 'Fee Reminder', $body)); brand_use($__b);
        if ($ok) { ex("INSERT IGNORE INTO reminder_log (installment_id,kind,sent_at) VALUES (?,?,NOW())", [(int)$i['id'], $kind]); $res['sent']++; } else $res['failed']++;
        if ($res['failed'] >= 2 && $res['sent'] === 0) break;   // email settings are broken — stop instead of waiting on every student
    }
    set_setting('reminders_last_run', date('Y-m-d H:i:s'));
    return $res;
}
/** For hosts without cron: runs at most once per day when staff open the dashboard. */
function maybe_run_reminders(): void {
    if (S('auto_reminders', '1') === '1' && substr((string)S('reminders_last_run'), 0, 10) !== date('Y-m-d')) { try { run_reminders(30); } catch (Throwable $e) {} }
}
