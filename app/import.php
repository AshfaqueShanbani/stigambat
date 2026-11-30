<?php
// Import existing students from Excel (.xlsx) or CSV. Step 1 upload -> Step 2 preview/check -> Step 3 import.
require_once __DIR__ . '/../inc/bootstrap.php';
need('students.manage'); @set_time_limit(600); @ini_set('memory_limit', '512M');

const IMP_COLS = [   // field => [label, accepted header names]
  'student_no'     => ['Student ID / Roll No (optional — kept if given)', ['student_no', 'student id', 'studentid', 'roll no', 'roll_no', 'rollno', 'reg no', 'registration no', 'id no', 'admission no']],
  'name'           => ['Name *', ['name', 'student name', 'student_name', 'full name', 'full_name']],
  'father_name'    => ["Father's name", ['father_name', 'father name', "father's name", 'fathers name', 'f/name', 'f name', 'guardian', 'father']],
  'cnic'           => ['CNIC / B-Form', ['cnic', 'b-form', 'bform', 'cnic/b-form', 'cnic no', 'nic']],
  'gender'         => ['Gender (Male/Female)', ['gender', 'sex']],
  'dob'            => ['Date of birth', ['dob', 'date of birth', 'birth date', 'd.o.b']],
  'phone'          => ['Phone', ['phone', 'mobile', 'contact', 'contact no', 'phone no', 'mobile no', 'cell', 'whatsapp']],
  'email'          => ['Email', ['email', 'e-mail', 'email address']],
  'address'        => ['Address', ['address', 'home address']],
  'course'         => ['Course *', ['course', 'course name', 'course_name', 'program', 'programme', 'class']],
  'shift'          => ['Shift', ['shift', 'timing', 'session']],
  'batch'          => ['Batch', ['batch', 'batch name', 'section', 'group']],
  'admission_date' => ['Admission date', ['admission_date', 'admission date', 'date of admission', 'admission', 'date', 'joining date']],
  'total_fee'      => ['Total fee', ['total_fee', 'total fee', 'fee', 'course fee', 'fees', 'total fees']],
  'discount'       => ['Discount', ['discount', 'concession', 'scholarship']],
  'installments'   => ['Installments', ['installments', 'no of installments', 'installment', 'inst']],
  'first_due'      => ['First due date', ['first_due', 'first due', 'first due date', 'due date']],
  'paid'           => ['Already paid amount', ['paid', 'paid amount', 'fee paid', 'amount paid', 'received', 'paid fee', 'deposit']],
  'paid_on'        => ['Paid on (date)', ['paid_on', 'paid on', 'payment date', 'paid date']],
  'status'         => ['Status (active/completed/dropped)', ['status']],
];
const IMP_DATES = ['dob', 'admission_date', 'first_due', 'paid_on'];

function imp_norm(string $h): string { return trim(preg_replace('/\s+/', ' ', strtolower(str_replace(['_', '.', ':'], [' ', '', ''], trim($h, " \t\n\r\0\x0B\xEF\xBB\xBF\"'"))))); }
function imp_date($v): ?string {
    $v = trim((string)$v); if ($v === '' || $v === '-') return null;
    if (is_numeric($v) && (float)$v > 10000 && (float)$v < 80000) return gmdate('Y-m-d', (int)round(((float)$v - 25569) * 86400));  // Excel serial
    $v = str_replace(['.', '\\'], '/', $v);
    foreach (['Y-m-d', 'Y/m/d', 'd/m/Y', 'd-m-Y', 'd/m/y', 'd-m-y', 'd M Y', 'd-M-Y', 'd-M-y', 'd F Y', 'M d, Y', 'F d, Y', 'Y-m-d H:i:s', 'd/m/Y H:i'] as $f) {
        $d = DateTime::createFromFormat('!' . $f, $v); if ($d && $d->format('Y') > 1940 && $d->format('Y') < 2100) { $e = DateTime::getLastErrors(); if (!$e || (!$e['warning_count'] && !$e['error_count'])) return $d->format('Y-m-d'); }
    }
    $t = strtotime($v); return $t ? date('Y-m-d', $t) : 'BAD';
}
/** Find a course by name, by short code in brackets "(DIT)", or ignoring dots/spaces ("D.I.T" = "DIT") */
function imp_course_key(string $n): string { return preg_replace('/[^a-z0-9]/', '', mb_strtolower($n)); }
function imp_course_find(string $name): ?array {
    static $idx = null;
    if ($idx === null) { $idx = [];
        foreach (qa("SELECT id,name,total_fee,installments FROM courses ORDER BY status='active' DESC, id") as $c) {
            $idx[imp_course_key($c['name'])] ??= $c;
            if (preg_match('/\(([^)]+)\)\s*$/', $c['name'], $m)) $idx[imp_course_key($m[1])] ??= $c;
        } }
    $k = imp_course_key($name); return $k === '' ? null : ($idx[$k] ?? null);
}
function imp_person_key($name, $father, $phone, $adm): string {
    $ph = preg_replace('/\D/', '', (string)$phone); $ph = ltrim($ph, '0');
    return imp_course_key((string)$name) . '|' . imp_course_key((string)$father) . '|' . ($ph !== '' ? $ph : (string)$adm);
}
function imp_num($v): float { return (float)preg_replace('/[^0-9.\-]/', '', (string)$v); }

/** Read .xlsx (first sheet) or .csv into an array of rows */
function imp_read(string $file, string $name): array {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($ext === 'xls') throw new RuntimeException('Old .xls format is not supported. In Excel use File > Save As > "Excel Workbook (.xlsx)" or "CSV", then upload again.');
    if ($ext === 'xlsx') {
        if (!class_exists('ZipArchive')) throw new RuntimeException('Server has no ZIP support for .xlsx. Save the sheet as CSV and upload that.');
        $z = new ZipArchive(); if ($z->open($file) !== true) throw new RuntimeException('Could not open the Excel file.');
        $ss = [];
        if (($x = $z->getFromName('xl/sharedStrings.xml')) !== false) {
            $sx = simplexml_load_string($x); foreach ($sx->si as $si) { $t = ''; if (isset($si->t)) $t = (string)$si->t; else foreach ($si->r as $r) $t .= (string)$r->t; $ss[] = $t; }
        }
        $sheet = 'xl/worksheets/sheet1.xml';
        if (($wb = $z->getFromName('xl/workbook.xml')) && ($rels = $z->getFromName('xl/_rels/workbook.xml.rels'))) {
            $w = simplexml_load_string($wb); $first = $w->sheets->sheet[0] ?? null;
            if ($first) { $rid = (string)$first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                foreach (simplexml_load_string($rels)->Relationship as $r) if ((string)$r['Id'] === $rid) { $t = ltrim((string)$r['Target'], '/'); $sheet = str_starts_with($t, 'xl/') ? $t : 'xl/' . $t; } }
        }
        $x = $z->getFromName($sheet); $z->close(); if ($x === false) throw new RuntimeException('Could not read the first sheet of the Excel file.');
        $sx = simplexml_load_string($x); $rows = [];
        foreach ($sx->sheetData->row as $row) {
            $r = [];
            foreach ($row->c as $c) {
                $ref = preg_replace('/\d+/', '', (string)$c['r']); $col = 0; foreach (str_split($ref) as $ch) $col = $col * 26 + (ord($ch) - 64); $col--;
                $t = (string)$c['t']; $v = isset($c->v) ? (string)$c->v : '';
                if ($t === 's') $v = $ss[(int)$v] ?? ''; elseif ($t === 'inlineStr') $v = (string)($c->is->t ?? ''); elseif ($t === 'b') $v = $v ? 'TRUE' : 'FALSE';
                if ($col >= 0) $r[$col] = $v;
            }
            if ($r) { $max = max(array_keys($r)); $full = []; for ($i = 0; $i <= $max; $i++) $full[] = $r[$i] ?? ''; $rows[] = $full; } else $rows[] = [];
        }
        return $rows;
    }
    $raw = file_get_contents($file); if ($raw === false || $raw === '') throw new RuntimeException('File is empty.');
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    $first = strtok($raw, "\n"); $del = ','; $best = 0; foreach ([',', ';', "\t", '|'] as $d) { $n = substr_count($first, $d); if ($n > $best) { $best = $n; $del = $d; } }
    $h = fopen('php://memory', 'r+'); fwrite($h, $raw); rewind($h); $rows = [];
    while (($r = fgetcsv($h, 0, $del, '"', '')) !== false) $rows[] = $r; fclose($h);
    return $rows;
}

/** Map header row -> fields, then turn rows into clean records with errors/warnings */
function imp_parse(array $rows): array {
    $hi = null; foreach (array_slice($rows, 0, 10, true) as $i => $r) { $joined = imp_norm(implode(' ', $r)); if (str_contains($joined, 'name') && str_contains($joined, 'course')) { $hi = $i; break; } }
    if ($hi === null) throw new RuntimeException('Header row not found. The first row must have column names — at least "Name" and "Course". Download the template to see the format.');
    $map = [];
    foreach ($rows[$hi] as $ci => $h) { $n = imp_norm((string)$h); if ($n === '') continue;
        foreach (IMP_COLS as $f => [, $aliases]) if (!isset($map[$f]) && in_array($n, array_map('imp_norm', $aliases), true)) { $map[$f] = $ci; break; } }
    if (!isset($map['name']) || !isset($map['course'])) throw new RuntimeException('Columns "Name" and "Course" are required.');
    $existingPeople = []; foreach (qa("SELECT name,father_name,phone,admission_date FROM students") as $x) $existingPeople[imp_person_key($x['name'], $x['father_name'], $x['phone'], $x['admission_date'])] = 1;
    $existingNos = array_flip(array_map('mb_strtolower', array_column(qa("SELECT student_no FROM students"), 'student_no')));
    $existingCnic = array_flip(array_filter(array_column(qa("SELECT cnic FROM students WHERE cnic IS NOT NULL AND cnic<>''"), 'cnic')));
    $seenNo = []; $out = [];
    foreach (array_slice($rows, $hi + 1, null, true) as $ri => $r) {
        $d = []; foreach ($map as $f => $ci) $d[$f] = trim((string)($r[$ci] ?? ''));
        if (implode('', $d) === '') continue;
        $err = []; $warn = [];
        if (($d['name'] ?? '') === '') $err[] = 'Name missing';
        if (($d['course'] ?? '') === '') $err[] = 'Course missing';
        $c = imp_course_find($d['course'] ?? ''); if ($c) $d['course'] = $c['name']; $d['_new_course'] = !$c && ($d['course'] ?? '') !== '';
        foreach (IMP_DATES as $f) if (isset($d[$f])) { $v = imp_date($d[$f]); if ($v === 'BAD') { $err[] = "Bad date in " . IMP_COLS[$f][0] . " ($d[$f])"; $v = null; } $d[$f] = $v; }
        $d['admission_date'] = $d['admission_date'] ?? null ?: date('Y-m-d');
        $d['total_fee'] = ($d['total_fee'] ?? '') !== '' ? imp_num($d['total_fee']) : (float)($c['total_fee'] ?? 0);
        $d['discount'] = imp_num($d['discount'] ?? 0); $d['paid'] = imp_num($d['paid'] ?? 0);
        $d['installments'] = max(1, min(60, (int)(($d['installments'] ?? '') !== '' ? imp_num($d['installments']) : ($c['installments'] ?? 1))));
        $net = max(0, $d['total_fee'] - $d['discount']);
        if ($d['paid'] > $net + 0.001) { $warn[] = 'Paid (' . money($d['paid']) . ') is more than net fee — capped to ' . money($net); $d['paid'] = $net; }
        $g = strtolower(substr($d['gender'] ?? '', 0, 1)); $d['gender'] = $g === 'm' ? 'Male' : ($g === 'f' ? 'Female' : (($d['gender'] ?? '') !== '' ? 'Other' : ''));
        $st = strtolower($d['status'] ?? ''); $d['status'] = in_array($st, ['active', 'inactive', 'completed', 'dropped'], true) ? $st : ($st === 'left' ? 'dropped' : 'active');
        if (($d['email'] ?? '') !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) { $warn[] = 'Email not valid — skipped'; $d['email'] = ''; }
        if (($d['phone'] ?? '') !== '' && preg_match('/^3\d{9}$/', $d['phone'])) $d['phone'] = '0' . $d['phone'];   // Excel removes the leading 0
        $no = $d['student_no'] ?? '';
        if ($no !== '') { $k = mb_strtolower($no); if (isset($existingNos[$k])) $err[] = "Student ID $no already exists in the system"; elseif (isset($seenNo[$k])) $err[] = "Student ID $no is repeated in the file"; $seenNo[$k] = 1; }
        if (($d['name'] ?? '') !== '' && isset($existingPeople[imp_person_key($d['name'], $d['father_name'] ?? '', $d['phone'] ?? '', $d['admission_date'])])) $err[] = 'Already in the system (same name, father and phone) — skipped so it is not added twice';
        if (($d['cnic'] ?? '') !== '' && isset($existingCnic[$d['cnic']])) $warn[] = 'A student with this CNIC already exists (check for duplicate)';
        if ($d['_new_course']) $warn[] = 'New course "' . $d['course'] . '" will be created';
        if (!$d['total_fee']) $warn[] = 'Fee is 0';
        $d['_row'] = $ri + 1; $d['_err'] = $err; $d['_warn'] = $warn; $out[] = $d;
    }
    return ['map' => $map, 'rows' => $out];
}

function imp_lookup(string $table, string $name, array $extra = []): int {
    $name = trim($name); if ($name === '') return 0;
    static $cache = []; $key = $table . '|' . mb_strtolower($name) . '|' . implode(',', $extra);
    if (isset($cache[$key])) return $cache[$key];
    if ($table === 'shifts') { $id = (int)qv("SELECT id FROM shifts WHERE name=?", [$name]) ?: (int)ex("INSERT INTO shifts (name) VALUES (?)", [mb_substr($name, 0, 60)]); }
    elseif ($table === 'batches') { $id = (int)qv("SELECT id FROM batches WHERE name=? AND course_id=?", [$name, $extra[0]]) ?: (int)qv("SELECT id FROM batches WHERE name=?", [$name]) ?: (int)ex("INSERT INTO batches (course_id,shift_id,name,status) VALUES (?,?,?,'running')", [$extra[0], $extra[1] ?: null, mb_substr($name, 0, 100)]); }
    else { $id = (int)(imp_course_find($name)['id'] ?? 0) ?: (int)qv("SELECT id FROM courses WHERE name=?", [$name]) ?: (int)ex("INSERT INTO courses (name,total_fee,installments,status,admission_open) VALUES (?,?,?,'active',1)", [mb_substr($name, 0, 150), (float)($extra[0] ?? 0), (int)($extra[1] ?? 1)]); }
    return $cache[$key] = $id;
}

// ── Template download ─────────────────────────────────────────────────────────
if (($_GET['do'] ?? '') === 'template') {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="students-import-template.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Student ID', 'Name', 'Father Name', 'CNIC', 'Gender', 'DOB', 'Phone', 'Email', 'Address', 'Course', 'Shift', 'Batch', 'Admission Date', 'Total Fee', 'Discount', 'Installments', 'First Due', 'Paid', 'Paid On', 'Status']);
    $c = q1("SELECT name,total_fee,installments FROM courses WHERE status='active' ORDER BY id LIMIT 1") ?: ['name' => 'Diploma in Information Technology (DIT)', 'total_fee' => 36000, 'installments' => 6];
    fputcsv($o, ['', 'Ali Raza', 'Muhammad Raza', '35202-1234567-1', 'Male', '15/03/2005', '03001234567', 'ali@example.com', 'Lahore', $c['name'], 'Morning', 'Batch 2026-A', '01/09/2026', $c['total_fee'], '2000', $c['installments'], '01/09/2026', '12000', '01/09/2026', 'active']);
    fputcsv($o, ['OLD-0102', 'Ayesha Khan', 'Imran Khan', '', 'Female', '', '03111234567', '', 'Karachi', $c['name'], 'Evening', '', '10/08/2026', $c['total_fee'], '0', '1', '', $c['total_fee'], '', 'active']);
    fclose($o); exit;
}
if (($_GET['do'] ?? '') === 'logins' && !empty($_SESSION['imp_logins'])) {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="imported-student-logins.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Student ID', 'Name', 'Course', 'Username', 'Password', 'Phone']);
    foreach ($_SESSION['imp_logins'] as $r) fputcsv($o, $r); fclose($o); exit;
}

$step = 'upload'; $data = null; $result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (post('do') === 'check') {
            $f = $_FILES['file'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException(upload_err('file') ?: 'Choose the Excel (.xlsx) or CSV file.');
            if (!in_array(strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)), ['csv', 'xlsx', 'xls', 'txt'], true)) throw new RuntimeException('Upload an Excel .xlsx or .csv file.');
            $data = imp_parse(imp_read($f['tmp_name'], $f['name']));
            if (!$data['rows']) throw new RuntimeException('No student rows found under the header row.');
            if (count($data['rows']) > 3000) throw new RuntimeException('Maximum 3000 students per file. Split the file and import in parts.');
            $data['opts'] = ['login' => !empty($_POST['create_login']), 'courses' => !empty($_POST['create_courses']), 'file' => $f['name']];
            $_SESSION['imp'] = $data; $step = 'preview';
        } elseif (post('do') === 'import' && !empty($_SESSION['imp'])) {
            $data = $_SESSION['imp']; $o = $data['opts']; $ok = 0; $skipped = []; $logins = []; $paidTotal = 0;
            foreach ($data['rows'] as $d) {
                if ($d['_err']) { $skipped[] = "Row {$d['_row']}: " . implode('; ', $d['_err']); continue; }
                if ($d['_new_course'] && !$o['courses']) { $skipped[] = "Row {$d['_row']}: course \"{$d['course']}\" not found"; continue; }
                try {
                    $cid = imp_lookup('courses', $d['course'], [$d['total_fee'], $d['installments']]);
                    $shid = imp_lookup('shifts', $d['shift'] ?? ''); $bid = imp_lookup('batches', $d['batch'] ?? '', [$cid, $shid]);
                    $rec = ['name' => mb_substr($d['name'], 0, 120), 'father_name' => mb_substr($d['father_name'] ?? '', 0, 120), 'cnic' => mb_substr($d['cnic'] ?? '', 0, 20), 'gender' => $d['gender'], 'dob' => $d['dob'] ?? '',
                            'phone' => mb_substr($d['phone'] ?? '', 0, 30), 'email' => $d['email'] ?? '', 'address' => mb_substr($d['address'] ?? '', 0, 250), 'photo' => null,
                            'course_id' => $cid, 'shift_id' => $shid, 'batch_id' => $bid, 'admission_date' => $d['admission_date']];
                    $plan = ['total_fee' => $d['total_fee'], 'discount' => $d['discount'], 'installments' => $d['installments'], 'first_due' => $d['first_due'] ?? null ?: $d['admission_date']];
                    [$sid, $no, $pw] = admit_student($rec, $plan, $o['login']);
                    if (($d['student_no'] ?? '') !== '') {
                        $old = mb_substr($d['student_no'], 0, 30); ex("UPDATE students SET student_no=? WHERE id=?", [$old, $sid]);
                        if ($pw) { $uid = (int)qv("SELECT user_id FROM students WHERE id=?", [$sid]); if (!qv("SELECT 1 FROM users WHERE username=? AND id<>?", [$old, $uid])) ex("UPDATE users SET username=? WHERE id=?", [$old, $uid]); else $old = $no; }
                        $no = $d['student_no'] !== '' ? mb_substr($d['student_no'], 0, 30) : $no;
                    }
                    if ($d['status'] !== 'active') { ex("UPDATE students SET status=? WHERE id=?", [$d['status'], $sid]); if ($pw && in_array($d['status'], ['inactive', 'dropped'])) ex("UPDATE users u JOIN students s ON s.user_id=u.id SET u.status='disabled' WHERE s.id=?", [$sid]); }
                    if ($d['paid'] > 0) { record_payment($sid, $d['paid'], $d['paid_on'] ?? null ?: $d['admission_date'], 'Cash', null, 'Opening balance (imported)', (int)me()['id']); $paidTotal += $d['paid']; }
                    if ($pw) $logins[] = [$no, $d['name'], $d['course'], (string)qv("SELECT u.username FROM users u JOIN students s ON s.user_id=u.id WHERE s.id=?", [$sid]), $pw, $d['phone'] ?? ''];
                    $ok++;
                } catch (Throwable $e) { $skipped[] = "Row {$d['_row']}: " . $e->getMessage(); }
            }
            unset($_SESSION['imp']); $_SESSION['imp_logins'] = $logins;
            audit('students_import', "$ok imported from " . ($o['file'] ?? 'file') . ', ' . count($skipped) . ' skipped');
            $result = compact('ok', 'skipped', 'logins', 'paidTotal'); $step = 'done';
        } elseif (post('do') === 'cancel') { unset($_SESSION['imp']); redirect('app/import.php'); }
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
}
page_start('Import Students');
if ($step === 'upload'): ?>
<div class="row g-3"><div class="col-lg-7"><div class="card"><div class="card-header"><i class="bi bi-1-circle"></i> Upload your student list</div><div class="card-body">
<form method="post" enctype="multipart/form-data" class="row g-3"><?= csrf() ?><input type="hidden" name="do" value="check">
<div class="col-12"><label class="form-label">Excel (.xlsx) or CSV file</label><input type="file" name="file" class="form-control" accept=".xlsx,.csv,.txt" required></div>
<?php f_check('create_courses', 'Create courses / batches / shifts that are not in the system yet', true, 'col-12'); f_check('create_login', 'Create student portal logins (username + password list can be downloaded after import)', true, 'col-12'); ?>
<div class="col-12"><button class="btn btn-navy"><i class="bi bi-search"></i> Check file (nothing is saved yet)</button></div></form></div></div></div>
<div class="col-lg-5"><div class="card"><div class="card-header">How it works</div><div class="card-body small">
<ol class="ps-3"><li>Download the <a href="?do=template"><b>template (CSV)</b></a> — opens in Excel. Or use your own sheet: the <b>first row must be column names</b>.</li>
<li>Required columns: <b>Name</b> and <b>Course</b>. Everything else is optional.</li>
<li><b>Paid</b> = fee the student already paid before this system. It is saved as an "Opening balance" receipt, so the remaining fee is correct.</li>
<li>If <b>Student ID</b> is filled, the old roll number is kept; if empty, a new ID is made (<?= e(S('student_prefix', 'TC')) ?><?= date('y') ?>-0001).</li>
<li>Dates can be <code>25/08/2026</code>, <code>2026-08-25</code> or <code>25-Aug-2026</code>.</li>
<li>You will see a preview with any problems before anything is saved.</li></ol>
<div class="mb-1"><b>Columns understood:</b></div><div class="d-flex flex-wrap gap-1"><?php foreach (IMP_COLS as [$l]) echo "<span class='badge bg-light text-dark border'>" . e($l) . "</span>"; ?></div>
<div class="mt-2 text-muted">Tip: keep phone numbers as text in Excel so the leading 0 stays (we also fix 3001234567 → 03001234567).</div></div></div></div></div>
<?php elseif ($step === 'preview'):
$rows = $data['rows']; $bad = count(array_filter($rows, fn($r) => $r['_err'])); $newC = array_unique(array_map(fn($r) => $r['course'], array_filter($rows, fn($r) => $r['_new_course'])));
$skipNew = !$data['opts']['courses'] ? count(array_filter($rows, fn($r) => $r['_new_course'] && !$r['_err'])) : 0; $good = count($rows) - $bad - $skipNew; ?>
<div class="row g-3 mb-3"><div class="col-md-3"><div class="stat"><div class="ic bg-n"><i class="bi bi-file-earmark-spreadsheet"></i></div><div><div class="v"><?= count($rows) ?></div><div class="l">Rows in file</div></div></div></div>
<div class="col-md-3"><div class="stat"><div class="ic bg-g"><i class="bi bi-check2-circle"></i></div><div><div class="v"><?= $good ?></div><div class="l">Ready to import</div></div></div></div>
<div class="col-md-3"><div class="stat"><div class="ic bg-r"><i class="bi bi-x-circle"></i></div><div><div class="v"><?= $bad + $skipNew ?></div><div class="l">Will be skipped</div></div></div></div>
<div class="col-md-3"><div class="stat"><div class="ic bg-o"><i class="bi bi-cash"></i></div><div><div class="v"><?= money(array_sum(array_map(fn($r) => $r['_err'] ? 0 : $r['paid'], $rows))) ?></div><div class="l">Opening paid (<?= e(cur()) ?>)</div></div></div></div></div>
<?php if ($newC): ?><div class="alert alert-<?= $data['opts']['courses'] ? 'info' : 'warning' ?>"><b>Courses not in the system:</b> <?= e(implode(', ', $newC)) ?>. <?= $data['opts']['courses'] ? 'They will be created.' : 'These rows will be skipped. Go back and tick "Create courses", or add the courses first.' ?></div><?php endif; ?>
<div class="small text-muted mb-2">Matched columns: <?php foreach ($data['map'] as $f => $ci) echo "<span class='badge bg-light text-dark border me-1'>" . e(IMP_COLS[$f][0]) . "</span>"; ?></div>
<div class="card mb-3"><div class="card-body"><?php table_open(['Row', 'Check', 'Student ID', 'Name / Father', 'Course / Batch', 'Admission', 'Fee', 'Disc.', 'Inst.', 'Paid', 'Phone'], 'dt'); foreach ($rows as $r): ?>
<tr class="<?= $r['_err'] ? 'table-danger' : ($r['_warn'] ? 'table-warning' : '') ?>"><td><?= $r['_row'] ?></td><td class="small"><?= $r['_err'] ? '<b>✗ ' . e(implode('; ', $r['_err'])) . '</b>' : '✓' ?><?= $r['_warn'] ? '<br>' . e(implode('; ', $r['_warn'])) : '' ?></td>
<td><?= e(($r['student_no'] ?? '') ?: 'auto') ?></td><td><b><?= e($r['name']) ?></b><br><small><?= e($r['father_name'] ?? '') ?></small></td><td><?= e($r['course']) ?><br><small><?= e(trim(($r['batch'] ?? '') . ' ' . ($r['shift'] ?? ''))) ?></small></td>
<td><?= dfmt($r['admission_date']) ?></td><td><?= money($r['total_fee']) ?></td><td><?= money($r['discount']) ?></td><td><?= $r['installments'] ?></td><td><?= money($r['paid']) ?></td><td><?= e($r['phone'] ?? '') ?></td></tr><?php endforeach; table_close(); ?></div></div>
<div class="d-flex gap-2"><form method="post" data-confirm="Import <?= $good ?> students now?"><?= csrf() ?><input type="hidden" name="do" value="import"><button class="btn btn-navy btn-lg" <?= $good ? '' : 'disabled' ?>><i class="bi bi-cloud-upload"></i> Import <?= $good ?> students</button></form>
<form method="post"><?= csrf() ?><input type="hidden" name="do" value="cancel"><button class="btn btn-light btn-lg">Cancel / choose another file</button></form></div>
<?php else: ?>
<div class="alert alert-success fs-5"><i class="bi bi-check-circle-fill"></i> <b><?= $result['ok'] ?></b> students imported<?= $result['paidTotal'] ? ' · opening payments ' . e(cur()) . ' ' . money($result['paidTotal']) : '' ?>.</div>
<?php if ($result['logins']): ?><div class="alert alert-info"><b><?= count($result['logins']) ?> portal logins created.</b> Passwords are shown only now — <a class="btn btn-sm btn-navy ms-2" href="?do=logins"><i class="bi bi-download"></i> Download logins (CSV)</a></div><?php endif; ?>
<?php if ($result['skipped']): ?><div class="card mb-3"><div class="card-header text-danger"><?= count($result['skipped']) ?> rows skipped</div><div class="card-body small"><?php foreach ($result['skipped'] as $s) echo e($s) . '<br>'; ?></div></div><?php endif; ?>
<a class="btn btn-navy" href="students.php">Open Students</a> <a class="btn btn-light" href="import.php">Import another file</a>
<?php endif;
page_end();
