<?php
// Fee engine: installment plans, payment allocation, tax, voiding

function new_student_no(): string {
    $p = S('student_prefix', 'TC') . date('y');
    $n = (int)qv("SELECT COUNT(*) FROM students WHERE student_no LIKE ?", [$p . '-%']) + 1;
    do { $no = sprintf('%s-%04d', $p, $n++); } while (qv("SELECT 1 FROM students WHERE student_no=?", [$no]));
    return $no;
}
function new_receipt_no(): string {
    $p = 'R' . date('y');
    $n = (int)qv("SELECT COUNT(*) FROM payments WHERE receipt_no LIKE ?", [$p . '-%']) + 1;
    do { $no = sprintf('%s-%05d', $p, $n++); } while (qv("SELECT 1 FROM payments WHERE receipt_no=?", [$no]));
    return $no;
}
/**
 * Admission fee vs tuition fee (v7). Every installment has kind = 'admission' or 'tuition'; courses have a default admission fee.
 * One-time upgrade of old data: for students with 2+ installments, the FIRST installment becomes the admission fee, the rest stay tuition.
 * Students with a single "Full fee" installment stay tuition (change it per student on the student page if needed).
 */
function fee_kind_ready(bool $force = false): bool {
    static $ok = null; if ($ok !== null && !$force) return $ok;
    if (!$force && S('feekind_ready') === '1') return $ok = true;
    try {
        $c = db();
        if (!$c->query("SHOW COLUMNS FROM `" . tbl('fee_installments') . "` LIKE 'kind'")->num_rows) {
            $c->query("ALTER TABLE `" . tbl('fee_installments') . "` ADD COLUMN kind VARCHAR(12) NOT NULL DEFAULT 'tuition', ADD KEY k_kind (kind)");
            $c->query("UPDATE `" . tbl('fee_installments') . "` i JOIN (SELECT student_id, MIN(seq) s FROM `" . tbl('fee_installments') . "` GROUP BY student_id HAVING COUNT(*) >= 2) f
                       ON f.student_id=i.student_id AND i.seq=f.s SET i.kind='admission'");
        }
        if (!$c->query("SHOW COLUMNS FROM `" . tbl('courses') . "` LIKE 'admission_fee'")->num_rows) $c->query("ALTER TABLE `" . tbl('courses') . "` ADD COLUMN admission_fee DECIMAL(12,2) NOT NULL DEFAULT 0");
        set_setting('feekind_ready', '1'); audit('upgrade', 'admission / tuition fee split');
        return $ok = true;
    } catch (Throwable $e) { return $ok = false; }
}
const FEE_KINDS = ['admission' => 'Admission fee', 'tuition' => 'Tuition fee'];

/** SQL: per payment, how much went to admission vs tuition. Join as: LEFT JOIN (PAY_SPLIT_SQL) k ON k.payment_id=p.id  → adm = COALESCE(k.adm,0), tuition = p.amount - adm */
const PAY_SPLIT_SQL = "SELECT pa.payment_id, SUM(IF(fi.kind='admission', pa.amount, 0)) adm FROM payment_allocations pa JOIN fee_installments fi ON fi.id=pa.installment_id GROUP BY pa.payment_id";

function new_app_ref(): string { return 'APP' . date('y') . strtoupper(bin2hex(random_bytes(3))); }

/** Create installment schedule. $admission > 0 → a separate "Admission fee" installment first (due on $firstDue);
 *  the rest (tuition) is split evenly over $n installments; remainder goes to installment 1. */
function build_plan(int $sid, float $net, int $n, string $firstDue, int $dueDay = 0, float $admission = 0): void {
    fee_kind_ready();
    $n = max(1, min(60, $n));
    ex("DELETE FROM fee_installments WHERE student_id=?", [$sid]);
    if ($net <= 0) return;
    $admission = round(min(max(0, $admission), $net), 2); $off = 0;
    if ($admission > 0) { ex("INSERT INTO fee_installments (student_id,seq,label,due_date,amount,kind) VALUES (?,1,'Admission fee',?,?,'admission')", [$sid, (new DateTime($firstDue))->format('Y-m-d'), $admission]); $net = round($net - $admission, 2); $off = 1; }
    if ($net <= 0) return;
    $base = floor($net / $n); $first = $net - $base * ($n - 1);
    for ($i = 0; $i < $n; $i++) {
        $d = new DateTime($firstDue); if ($i) $d->modify("first day of +$i month");
        $day = $dueDay > 0 ? $dueDay : (int)(new DateTime($firstDue))->format('j');
        $d->setDate((int)$d->format('Y'), (int)$d->format('n'), min($day, (int)$d->format('t')));
        if ($i === 0) $d = new DateTime($firstDue);
        ex("INSERT INTO fee_installments (student_id,seq,label,due_date,amount,kind) VALUES (?,?,?,?,?,'tuition')",
           [$sid, $i + 1 + $off, $n === 1 ? ($off ? 'Tuition fee' : 'Full fee') : 'Installment ' . ($i + 1) . '/' . $n, $d->format('Y-m-d'), (float)($i ? $base : $first)]);
    }
}

/** Admin only: rebuild the fee plan of a student who ALREADY paid. Existing (non-voided) payments are kept and re-applied, oldest first, to the new installments. */
function replan_with_payments(int $sid, float $net, int $n, string $firstDue, int $dueDay = 0, float $admission = 0): void {
    $pays = qa("SELECT id, amount FROM payments WHERE student_id=? AND voided=0 ORDER BY paid_on, id", [$sid]);
    $paid = array_sum(array_map(fn($p) => (float)$p['amount'], $pays));
    if ($paid > $net + 0.001) throw new RuntimeException('Net fee (' . money($net) . ') cannot be less than what the student already paid (' . money($paid) . '). Void the extra payment first.');
    $db = db(); $db->begin_transaction();
    try {
        build_plan($sid, $net, $n, $firstDue, $dueDay, $admission);          // deletes old installments (and their allocations) and creates the new ones
        $rows = qa("SELECT id, amount FROM fee_installments WHERE student_id=? ORDER BY due_date, seq", [$sid]); $room = [];
        foreach ($rows as $r) $room[(int)$r['id']] = (float)$r['amount'];
        foreach ($pays as $p) {
            $left = (float)$p['amount'];
            foreach ($room as $iid => $free) {
                if ($left <= 0.0001) break; if ($free <= 0.0001) continue;
                $use = min($left, $free); $room[$iid] -= $use; $left -= $use;
                ex("UPDATE fee_installments SET paid=paid+? WHERE id=?", [$use, $iid]);
                ex("INSERT INTO payment_allocations (payment_id,installment_id,amount) VALUES (?,?,?)", [(int)$p['id'], $iid, $use]);
            }
        }
        foreach (array_keys($room) as $iid) refresh_installment($iid);
        $db->commit();
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}

/** Fee position of a student */
function fin(int $sid): array {
    $r = q1("SELECT COALESCE(SUM(amount),0) fee, COALESCE(SUM(paid),0) paid, COALESCE(SUM(amount-paid),0) remaining,
             COALESCE(SUM(CASE WHEN due_date<=CURDATE() AND status<>'paid' THEN amount-paid END),0) overdue,
             MIN(CASE WHEN status<>'paid' THEN due_date END) next_due,
             COALESCE(SUM(IF(kind='admission',amount,0)),0) adm_fee, COALESCE(SUM(IF(kind='admission',paid,0)),0) adm_paid,
             COALESCE(SUM(IF(kind='admission',0,amount)),0) tui_fee, COALESCE(SUM(IF(kind='admission',0,paid)),0) tui_paid
             FROM fee_installments WHERE student_id=?", [$sid]);
    return array_map(fn($v) => is_numeric($v) ? (float)$v : $v, $r);
}
/** SQL fragment: students with fee figures. Use: qa(FIN_SQL . " WHERE ... GROUP BY s.id") */
const FIN_SQL = "SELECT s.*, c.name course_name, b.name batch_name, sh.name shift_name,
    COALESCE(SUM(i.amount),0) fee, COALESCE(SUM(i.paid),0) paid, COALESCE(SUM(i.amount-i.paid),0) remaining,
    COALESCE(SUM(CASE WHEN i.due_date<=CURDATE() AND i.status<>'paid' THEN i.amount-i.paid END),0) overdue,
    MIN(CASE WHEN i.status<>'paid' THEN i.due_date END) next_due,
    COALESCE(SUM(IF(i.kind='admission',i.amount,0)),0) adm_fee, COALESCE(SUM(IF(i.kind='admission',i.paid,0)),0) adm_paid,
    COALESCE(SUM(IF(i.kind='admission',0,i.amount)),0) tui_fee, COALESCE(SUM(IF(i.kind='admission',0,i.paid)),0) tui_paid
    FROM students s JOIN courses c ON c.id=s.course_id
    LEFT JOIN batches b ON b.id=s.batch_id LEFT JOIN shifts sh ON sh.id=s.shift_id
    LEFT JOIN fee_installments i ON i.student_id=s.id ";

function refresh_installment(int $iid): void {
    ex("UPDATE fee_installments SET status = CASE WHEN paid<=0 THEN 'pending' WHEN paid>=amount THEN 'paid' ELSE 'partial' END WHERE id=?", [$iid]);
}

/** Tax on a received amount per Settings > Tax. Returns [rate, taxAmount] */
function tax_calc(float $amt): array {
    $mode = S('tax_mode', 'none'); $rate = (float)S('tax_rate', 0);
    if ($mode === 'none' || $rate <= 0) return [0.0, 0.0];
    return [$rate, round($mode === 'inclusive' ? $amt - $amt / (1 + $rate / 100) : $amt * $rate / 100, 2)];
}

/** Record a payment, allocate it to the oldest unpaid installments. Returns payment id. */
function record_payment(int $sid, float $amount, string $paidOn, string $method, ?string $ref, ?string $remarks, ?int $by, string $only = ''): int {
    fee_kind_ready();
    $only = isset(FEE_KINDS[$only]) ? $only : '';
    $amount = round($amount, 2);
    if ($amount <= 0) throw new RuntimeException('Amount must be greater than zero.');
    $db = db(); $db->begin_transaction();
    try {
        $rows = qa("SELECT id, amount, paid FROM fee_installments WHERE student_id=? AND status<>'paid'" . ($only ? " AND kind=?" : '') . " ORDER BY " . ($only ? '' : "kind='admission' DESC, ") . "due_date, seq FOR UPDATE", $only ? [$sid, $only] : [$sid]);
        $remaining = array_sum(array_map(fn($r) => $r['amount'] - $r['paid'], $rows));
        if ($amount > $remaining + 0.001) throw new RuntimeException('Amount (' . money($amount) . ') is more than the remaining ' . ($only ? strtolower(FEE_KINDS[$only]) . ' ' : '') . 'balance (' . money($remaining) . ').');
        [$rate, $tax] = tax_calc($amount);
        $pid = 0;
        for ($try = 0; $try < 5 && !$pid; $try++) {
            try { $pid = (int)ex("INSERT INTO payments (receipt_no,student_id,amount,paid_on,method,reference,remarks,tax_rate,tax_amount,collected_by) VALUES (?,?,?,?,?,?,?,?,?,?)",
                [new_receipt_no(), $sid, $amount, $paidOn, $method, $ref, $remarks, $rate, $tax, $by]); }
            catch (mysqli_sql_exception $e) { if ($e->getCode() != 1062) throw $e; }
        }
        $left = $amount;
        foreach ($rows as $r) {
            if ($left <= 0) break;
            $use = min($left, $r['amount'] - $r['paid']);
            ex("UPDATE fee_installments SET paid=paid+? WHERE id=?", [$use, (int)$r['id']]);
            ex("INSERT INTO payment_allocations (payment_id,installment_id,amount) VALUES (?,?,?)", [$pid, (int)$r['id'], $use]);
            refresh_installment((int)$r['id']); $left -= $use;
        }
        $db->commit(); return $pid;
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}

function void_payment(int $pid, string $reason): void {
    $db = db(); $db->begin_transaction();
    try {
        foreach (qa("SELECT installment_id, amount FROM payment_allocations WHERE payment_id=?", [$pid]) as $a) {
            ex("UPDATE fee_installments SET paid=GREATEST(0,paid-?) WHERE id=?", [(float)$a['amount'], (int)$a['installment_id']]);
            refresh_installment((int)$a['installment_id']);
        }
        ex("DELETE FROM payment_allocations WHERE payment_id=?", [$pid]);
        ex("UPDATE payments SET voided=1, void_reason=? WHERE id=?", [$reason, $pid]);
        $db->commit();
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}

function payment_full(int $pid): ?array {
    return q1("SELECT p.*, s.student_no, s.name student_name, s.father_name, s.email student_email, s.phone, c.name course_name, b.name batch_name, u.full_name collector
               FROM payments p JOIN students s ON s.id=p.student_id JOIN courses c ON c.id=s.course_id
               LEFT JOIN batches b ON b.id=s.batch_id LEFT JOIN users u ON u.id=p.collected_by WHERE p.id=?", [$pid]);
}

/** Trainer share of fees: returns [trainer_id => amount] collected in a date range. */
function trainer_earnings(string $from, string $to, ?int $onlyTrainer = null): array {
    $sql = "SELECT t.user_id, u.full_name, t.pay_type, t.pay_value, b.id batch_id, b.name batch_name, bt.subject,
                   COALESCE(bt.share_percent, CASE WHEN t.pay_type='percentage' THEN t.pay_value END) pct,
                   COALESCE((SELECT SUM(p.amount) FROM payments p JOIN students s ON s.id=p.student_id
                             WHERE s.batch_id=b.id AND p.voided=0 AND p.paid_on BETWEEN ? AND ?),0) collected
            FROM batch_trainers bt JOIN trainers t ON t.user_id=bt.trainer_id JOIN users u ON u.id=t.user_id JOIN batches b ON b.id=bt.batch_id"
         . ($onlyTrainer ? " WHERE t.user_id=?" : "") . " ORDER BY u.full_name, b.name";
    $rows = qa($sql, $onlyTrainer ? [$from, $to, $onlyTrainer] : [$from, $to]);
    foreach ($rows as &$r) { $r['share'] = $r['pct'] !== null ? round($r['collected'] * $r['pct'] / 100, 2) : 0.0; }
    return $rows;
}

/** Admit a student: creates student row, login account (optional) and the fee plan. Returns [student_id, username, password|null] */
function admit_student(array $d, array $plan, bool $createUser = true): array {
    $db = db(); $db->begin_transaction();
    try {
        $no = new_student_no();
        $net = max(0, (float)$plan['total_fee'] - (float)$plan['discount']);
        $valid = date('Y-m-d', strtotime($d['admission_date'] . ' +' . (int)round((float)S('id_valid_years', 1) * 12) . ' months'));
        $uid = null; $pw = null;
        if ($createUser) {
            $rid = (int)qv("SELECT id FROM roles WHERE slug='student'"); $pw = substr(bin2hex(random_bytes(5)), 0, 8);
            $uid = (int)ex("INSERT INTO users (username,email,password,full_name,phone,role_id,photo) VALUES (?,?,?,?,?,?,?)", [$no, $d['email'] ?: null, password_hash($pw, PASSWORD_DEFAULT), $d['name'], $d['phone'] ?: null, $rid, $d['photo'] ?? null]);
        }
        $sid = (int)ex("INSERT INTO students (student_no,user_id,application_id,name,father_name,cnic,gender,dob,phone,email,address,photo,course_id,shift_id,batch_id,admission_date,total_fee,discount,net_fee,valid_upto)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [$no, $uid, $d['application_id'] ?? null, $d['name'], $d['father_name'] ?: null, $d['cnic'] ?: null, $d['gender'] ?: null, $d['dob'] ?: null, $d['phone'] ?: null, $d['email'] ?: null, $d['address'] ?: null,
            $d['photo'] ?? null, (int)$d['course_id'], $d['shift_id'] ?: null, $d['batch_id'] ?: null, $d['admission_date'], (float)$plan['total_fee'], (float)$plan['discount'], (float)$net, $valid]);
        build_plan($sid, $net, (int)$plan['installments'], $plan['first_due'], (int)($plan['due_day'] ?? 0), (float)($plan['admission_fee'] ?? 0));
        $db->commit(); return [$sid, $no, $pw];
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}

function can_see_payment(array $p): bool {
    if (can('fees.collect', 'reports.view', 'students.view')) return true;
    $s = my_student(); return $s && (int)$s['id'] === (int)$p['student_id'];
}

// ── Trainer helpers ───────────────────────────────────────────────────────────
function my_batch_ids(): array { $u = me(); return $u ? array_map('intval', array_column(qa("SELECT DISTINCT batch_id FROM batch_trainers WHERE trainer_id=?", [(int)$u['id']]), 'batch_id')) : []; }
function my_batches(): array { $u = me(); inst_ready(); return qa("SELECT b.id,b.name,b.mode,c.name course_name, c.institute_id, bt.subject FROM batch_trainers bt JOIN batches b ON b.id=bt.batch_id JOIN courses c ON c.id=b.course_id WHERE bt.trainer_id=? ORDER BY b.name", [(int)$u['id']]); }
function own_or_admin(int $trainerId): bool { return $trainerId === (int)me()['id'] || is_admin(); }

// ── Admissions ────────────────────────────────────────────────────────────────
function course_admission_open(array $c): bool {
    if (S('admissions_open', '1') !== '1' || $c['status'] !== 'active' || !$c['admission_open']) return false;
    $t = date('Y-m-d'); return (!$c['admission_start'] || $c['admission_start'] <= $t) && (!$c['admission_end'] || $c['admission_end'] >= $t);
}
/** Why a course is not taking admissions (empty string = open) */
function course_closed_reason(array $c): string {
    if (S('admissions_open', '1') !== '1') return 'All admissions are switched off in Settings';
    if ($c['status'] !== 'active') return 'Course is inactive';
    if (!$c['admission_open']) return 'Admission switch is Closed';
    $t = date('Y-m-d');
    if ($c['admission_start'] && $c['admission_start'] > $t) return 'Admission starts ' . dfmt($c['admission_start']);
    if ($c['admission_end'] && $c['admission_end'] < $t) return 'Admission ended ' . dfmt($c['admission_end']);
    return '';
}
/** Save an online application. $in = form fields. Returns reference number or throws RuntimeException. */
function submit_application(array $in, ?string $photo, string $source = 'website'): string {
    $c = q1("SELECT * FROM courses WHERE id=?", [(int)($in['course_id'] ?? 0)]);
    if (!$c || !course_admission_open($c)) throw new RuntimeException('Admission for this course is not open.');
    $name = trim($in['full_name'] ?? ''); $phone = trim($in['phone'] ?? '');
    if ($name === '' || !preg_match('/^[0-9+\-\s]{7,20}$/', $phone)) throw new RuntimeException('Please enter your name and a valid phone number.');
    $email = trim($in['email'] ?? ''); if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Email address is not valid.');
    if ((int)qv("SELECT COUNT(*) FROM applications WHERE ip=? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)", [ip()]) >= 5) throw new RuntimeException('Too many applications from your connection. Please try later.');
    $ref = new_app_ref(); $g = in_array($in['gender'] ?? '', ['Male', 'Female', 'Other']) ? $in['gender'] : null;
    ex("INSERT INTO applications (ref_no,course_id,shift_id,full_name,father_name,cnic,gender,dob,phone,email,address,qualification,photo,message,source,ip) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
       [$ref, (int)$c['id'], (int)($in['shift_id'] ?? 0) ?: null, mb_substr($name, 0, 120), nul(mb_substr($in['father_name'] ?? '', 0, 120)), nul(mb_substr($in['cnic'] ?? '', 0, 20)), $g, nul($in['dob'] ?? ''), $phone, nul($email), nul(mb_substr($in['address'] ?? '', 0, 250)), nul(mb_substr($in['qualification'] ?? '', 0, 120)), $photo, nul(mb_substr($in['message'] ?? '', 0, 1000)), $source, ip()]);
    $__b = brand_course((int)$c['id']);
    if ($email) send_mail($email, 'Application received — ' . $ref, mail_wrap('Application Received', "<p>Dear " . e($name) . ",</p><p>We received your application for <b>" . e($c['name']) . "</b>. Your reference number is <b>$ref</b>. Our office will contact you soon.</p>"));
    if (S('email')) send_mail(S('email'), 'New application: ' . $name, mail_wrap('New Application', "<p><b>" . e($name) . "</b> applied for " . e($c['name']) . ". Phone: " . e($phone) . ". Open the admin panel to review.</p>"));
    brand_use($__b);
    return $ref;
}

// ── Student complaints (only the Administrator role can see them) ──────────────
const COMPLAINT_CATS = ['Fees / Accounts', 'Teacher / Class', 'Facilities (lab, rooms, water, etc.)', 'Staff behaviour', 'ID card / Documents', 'Other'];
function ensure_complaints_table(): void {
    static $done = false; if ($done) return; $done = true;
    ex("CREATE TABLE IF NOT EXISTS complaints (
      id INT AUTO_INCREMENT PRIMARY KEY,
      student_id INT NOT NULL,
      category VARCHAR(60) NOT NULL DEFAULT 'Other',
      subject VARCHAR(150) NOT NULL,
      message TEXT NOT NULL,
      status ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
      admin_reply TEXT NULL,
      replied_by INT NULL,
      replied_at DATETIME NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      KEY k_status (status),
      FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function open_complaints(): int {
    if (!is_admin()) return 0;
    try { return (int)qv("SELECT COUNT(*) FROM complaints WHERE status IN ('open','in_progress')"); } catch (Throwable $e) { return 0; }
}

// ── Student education (optional) ───────────────────────────────────────────────
const EDU_LEVELS = ['matric' => 'Matric / SSC', 'inter' => 'Intermediate / HSSC', 'grad' => 'Graduation (BA / BSc / BS)', 'other' => 'Other / Diploma'];
function ensure_student_columns(): void {
    static $done = false; if ($done) return; $done = true;
    try { if (!db()->query("SHOW COLUMNS FROM `" . tbl('students') . "` LIKE 'education'")->num_rows) db()->query("ALTER TABLE `" . tbl('students') . "` ADD COLUMN education TEXT NULL"); } catch (Throwable $e) {}
}
/** Read education rows from POST (edu[level][field]) — empty rows are dropped */
function edu_from_post(): ?string {
    $out = [];
    foreach (EDU_LEVELS as $k => $l) {
        $r = $_POST['edu'][$k] ?? []; $row = [];
        foreach (['board', 'year', 'roll', 'total', 'obtained', 'grade', 'subject'] as $f) $row[$f] = mb_substr(trim((string)($r[$f] ?? '')), 0, 120);
        if (implode('', $row) !== '') $out[$k] = $row;
    }
    return $out ? json_encode($out, JSON_UNESCAPED_UNICODE) : null;
}
function edu_rows(?string $json): array {
    $d = json_decode((string)$json, true); if (!is_array($d)) return [];
    $o = []; foreach (EDU_LEVELS as $k => $l) if (!empty($d[$k])) { $r = $d[$k] + ['board' => '', 'year' => '', 'roll' => '', 'total' => '', 'obtained' => '', 'grade' => '', 'subject' => ''];
        $t = (float)$r['total']; $ob = (float)$r['obtained']; $r['percent'] = ($t > 0 && $ob > 0) ? round($ob * 100 / $t, 1) : null; $r['level'] = $l; $o[$k] = $r; }
    return $o;
}

// ── WhatsApp / SMS fee reminders ───────────────────────────────────────────────
/** 0300-1234567 -> 923001234567 (Pakistan); returns '' if not a mobile number */
function intl_phone(?string $p): string { return App\Services\WhatsApp::number($p); }
const REMIND_TEMPLATE = "Assalam-o-Alaikum {name},\nThis is a fee reminder from {institute}.\nStudent ID: {student_no}\nCourse: {course}\nPay now ({installment}, due {due_date}): {currency} {due_now}\nTotal pending (all installments): {currency} {remaining}\nPlease pay at the fee counter as soon as possible.\nMeherbani kar ke apni baqi fees jald jama karwa dein.\nContact: {phone}";
function reminder_text(array $s): string {
    $f = isset($s['remaining']) ? $s : array_merge($s, fin((int)$s['id']));
    $bm = brand_course_map((int)($s['course_id'] ?? 0));
    // current installment first: overdue amount if any, otherwise the next unpaid installment (NOT the whole remaining fee)
    $ni = isset($s['id']) ? q1("SELECT label, due_date, amount-paid rem FROM fee_installments WHERE student_id=? AND status<>'paid' ORDER BY due_date, seq LIMIT 1", [(int)$s['id']]) : null;
    $due = (float)($f['overdue'] ?? 0) > 0 ? $f['overdue'] : ($ni ? $ni['rem'] : ($f['remaining'] ?? 0));
    $map = ['{name}' => $s['name'], '{father}' => $s['father_name'] ?? '', '{student_no}' => $s['student_no'], '{course}' => $s['course_name'] ?? '', '{currency}' => cur(),
            '{remaining}' => money($f['remaining'] ?? 0), '{due_now}' => money($due), '{due_date}' => dfmt($ni['due_date'] ?? ($f['next_due'] ?? null)), '{installment}' => $ni['label'] ?? 'installment', '{institute}' => $bm['site_name'] ?? S('site_name'), '{phone}' => $bm['phone'] ?? S('phone')];
    return strtr(S('wa_template', REMIND_TEMPLATE), $map);
}
function wa_link(array $s): string { return intl_phone($s['phone'] ?? '') ? App\Services\WhatsApp::link($s['phone'], reminder_text($s)) : ''; }
function sms_link(array $s): string { $p = intl_phone($s['phone'] ?? ''); return $p ? 'sms:+' . $p . '?body=' . rawurlencode(reminder_text($s)) : ''; }
/** Automatic SMS through an SMS-gateway HTTP API (Settings > SMS). Returns true when the gateway accepted it. */
function send_sms(string $phone, string $msg, ?string &$err = null): bool {
    $tpl = trim((string)S('sms_api_url')); $to = intl_phone($phone);
    if ($tpl === '') { $err = 'SMS gateway not set up (Settings > SMS / WhatsApp).'; return false; }
    if ($to === '') { $err = 'Phone number is not a valid mobile number.'; return false; }
    $url = strtr($tpl, ['{phone}' => rawurlencode($to), '{phone0}' => rawurlencode('0' . substr($to, 2)), '{message}' => rawurlencode($msg)]);
    $post = trim((string)S('sms_api_post'));
    try {
        if (function_exists('curl_init')) {
            $c = curl_init($url); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => true]);
            if ($post !== '') { curl_setopt($c, CURLOPT_POST, true); curl_setopt($c, CURLOPT_POSTFIELDS, strtr($post, ['{phone}' => $to, '{phone0}' => '0' . substr($to, 2), '{message}' => $msg])); }
            $body = (string)curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); $cerr = curl_error($c); curl_close($c);
        } else { $body = (string)@file_get_contents($url); $code = $body !== '' ? 200 : 0; $cerr = 'no response'; }
        $ok = $code >= 200 && $code < 300 && !preg_match('/\b(error|invalid|fail|denied|insufficient)\b/i', $body);
        if (!$ok) $err = 'Gateway: ' . ($code ? "HTTP $code " : '') . mb_substr(trim(strip_tags($body)) ?: $cerr, 0, 160);
        try { ex("INSERT INTO email_log (to_email,subject,status,error) VALUES (?,?,?,?)", ['SMS +' . $to, mb_substr($msg, 0, 200), $ok ? 'sent' : 'failed', $ok ? null : mb_substr((string)$err, 0, 250)]); } catch (Throwable $e) {}
        return $ok;
    } catch (Throwable $e) { $err = $e->getMessage(); return false; }
}
