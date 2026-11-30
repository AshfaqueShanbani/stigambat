<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('fees.pending'); maybe_run_reminders();
// Filters are sent with POST and kept in the session, so nothing shows in the address bar (old ?course=..&q=.. links are cleaned).
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $_GET) redirect('app/pending.php');
$SORTS = ['due' => 'Oldest due first', 'rem' => 'Highest remaining first', 'name' => 'Name A–Z']; $PERIODS = ['active' => 'Current (dues in last 12 months / upcoming)', 'old' => 'Old pending only (all dues older than 12 months)', 'all' => 'All years'];
$PAYS = ['' => 'Any', 'never' => 'Nothing paid yet', 'partial' => 'Part-paid'];
$def = ['f' => 'due', 'gender' => '', 'course' => 0, 'batch' => 0, 'shift' => 0, 'inst' => '', 'year' => 0, 'period' => 'active', 'pay' => '', 'min' => '', 'max' => '', 'from' => '', 'to' => '', 'q' => '', 'sort' => 'due'];
$date = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do') === 'filter') {
    $min = post('min'); $max = post('max');
    $_SESSION['pend_f'] = ['f' => in_array(post('f'), ['due', 'week', 'all'], true) ? post('f') : 'due', 'gender' => isset(App\Core\Filters::GENDERS[post('gender')]) ? post('gender') : '', 'course' => (int)post('course'), 'batch' => (int)post('batch'), 'shift' => (int)post('shift'),
        'inst' => post('inst') === 'main' ? 'main' : (string)((int)post('inst') ?: ''), 'year' => (int)post('year'), 'period' => isset($PERIODS[post('period')]) ? post('period') : 'active',
        'pay' => isset($PAYS[post('pay')]) ? post('pay') : '', 'min' => is_numeric($min) ? (string)max(0, (float)$min) : '', 'max' => is_numeric($max) ? (string)max(0, (float)$max) : '',
        'from' => $date(post('from')), 'to' => $date(post('to')), 'q' => mb_substr(trim(strip_tags(post('q'))), 0, 60), 'sort' => isset($SORTS[post('sort')]) ? post('sort') : 'due'];
    redirect('app/pending.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do') === 'clear') { unset($_SESSION['pend_f']); redirect('app/pending.php'); }
$F = array_merge($def, (array)($_SESSION['pend_f'] ?? []));
$flt = $F['f']; $fCourse = (int)$F['course']; $fBatch = (int)$F['batch']; $fShift = (int)$F['shift']; $fInst = (string)$F['inst']; $fYear = (int)$F['year']; $fPeriod = $F['period']; $fPay = $F['pay'];
$fGender = (string)$F['gender']; $fMin = $F['min']; $fMax = $F['max']; $fFrom = $F['from']; $fTo = $F['to']; $fQ = $F['q']; $fSort = $F['sort'];
$filtered = $F != $def && array_diff_assoc(array_map('strval', $F), array_map('strval', $def));
$w = "s.status='active'"; $wp = [];
if ($fCourse) { $w .= " AND s.course_id=?"; $wp[] = $fCourse; }
if ($fBatch) { $w .= " AND s.batch_id=?"; $wp[] = $fBatch; }
if ($fShift) { $w .= " AND s.shift_id=?"; $wp[] = $fShift; }
if ($fYear) { $w .= " AND YEAR(s.admission_date)=?"; $wp[] = $fYear; }
if ($fGender === 'none') $w .= " AND (s.gender IS NULL OR s.gender='')"; elseif ($fGender !== '') { $w .= " AND s.gender=?"; $wp[] = $fGender; }
if (inst_ready()) { if ($fInst === 'main') $w .= " AND c.institute_id IS NULL"; elseif ((int)$fInst) { $w .= " AND c.institute_id=?"; $wp[] = (int)$fInst; } }
if ($fQ !== '') { $like = '%' . addcslashes($fQ, '%_\\') . '%'; $w .= " AND (s.name LIKE ? OR s.student_no LIKE ? OR s.phone LIKE ? OR s.father_name LIKE ?)"; array_push($wp, $like, $like, $like, $like); }
$having = "remaining>0"; if ($fMin !== '') { $having .= " AND remaining>=?"; $wp[] = (float)$fMin; } if ($fMax !== '') { $having .= " AND remaining<=?"; $wp[] = (float)$fMax; }
$rows = qa(FIN_SQL . " WHERE $w GROUP BY s.id HAVING $having ORDER BY s.name", $wp);
$week = date('Y-m-d', strtotime('+7 days'));
$rows = array_values(array_filter($rows, fn($r) => ($flt === 'all' || ($flt === 'due' && $r['overdue'] > 0) || ($flt === 'week' && $r['next_due'] && $r['next_due'] <= $week))
    && ($fFrom === '' || ($r['next_due'] && $r['next_due'] >= $fFrom)) && ($fTo === '' || ($r['next_due'] && $r['next_due'] <= $fTo))
    && ($fPay === '' || ($fPay === 'never' ? (float)$r['paid'] <= 0 : (float)$r['paid'] > 0))));
// "Old pending" = every unpaid installment of the student is older than 12 months. Hidden by default so last years' dues do not clutter the list.
$lastDue = array_column(qa("SELECT student_id, MAX(due_date) m FROM fee_installments WHERE status<>'paid' GROUP BY student_id"), 'm', 'student_id'); $cut = date('Y-m-d', strtotime('-12 months'));
$isOld = fn($r) => isset($lastDue[$r['id']]) && $lastDue[$r['id']] < $cut;
$nOld = count(array_filter($rows, $isOld));
if ($fPeriod === 'active') $rows = array_values(array_filter($rows, fn($r) => !$isOld($r))); elseif ($fPeriod === 'old') $rows = array_values(array_filter($rows, $isOld));
usort($rows, function ($a, $b) use ($fSort) {
    if ($fSort === 'rem') return (float)$b['remaining'] <=> (float)$a['remaining'];
    if ($fSort === 'name') return strcasecmp($a['name'], $b['name']);
    return (strcmp((string)($a['next_due'] ?: '9999'), (string)($b['next_due'] ?: '9999')) ?: strcasecmp($a['name'], $b['name']));
});
$sumDue = array_sum(array_map(fn($r) => (float)$r['overdue'], $rows)); $sumRem = array_sum(array_map(fn($r) => (float)$r['remaining'], $rows));
// CSV / PDF export of the list shown on screen (POST, CSRF protected)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(post('do'), ['xlsx', 'csv', 'pdf'], true) && can('reports.export')) {
    $exp = post('do'); $heads = ['Student ID', 'Student', 'Father', 'Gender', 'Course', 'Batch', 'Phone', 'Net fee', 'Paid', 'Remaining', 'Overdue', 'Next due']; $out = [];
    foreach ($rows as $x) $out[] = [$x['student_no'], $x['name'], $x['father_name'], $x['gender'], $x['course_name'], $x['batch_name'], $x['phone'], (float)$x['fee'], (float)$x['paid'], (float)$x['remaining'], (float)$x['overdue'], $x['next_due']];
    $tot = ['TOTAL (' . count($out) . ')', '', '', '', '', '', '', array_sum(array_column($out, 7)), array_sum(array_column($out, 8)), array_sum(array_column($out, 9)), array_sum(array_column($out, 10)), ''];
    App\Services\Export::send($exp, 'Pending / outstanding fees', 'pending-' . date('Ymd'), $heads, $out, $tot, 'As on ' . date('d M Y') . ($fGender !== '' ? ' · Gender: ' . App\Core\Filters::GENDERS[$fGender] : ''));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do') === 'sms_all') {
    @set_time_limit(600); $sent = 0; $fail = 0; $skip = 0; $last = ''; $ids = array_map('intval', (array)($_POST['ids'] ?? []));
    foreach ($rows as $r) {
        if ($ids && !in_array((int)$r['id'], $ids, true)) continue;
        if (!intl_phone($r['phone'])) { $skip++; continue; }
        $err = null; if (send_sms($r['phone'], reminder_text($r), $err)) $sent++; else { $fail++; $last = (string)$err; }
        if ($fail >= 3 && !$sent) break;           // gateway not working — stop
        if ($sent + $fail >= 300) break;
    }
    audit('sms_bulk', "$sent sent, $fail failed"); flash($fail ? 'warning' : 'success', "SMS: <b>$sent sent</b>, $fail failed, $skip without valid mobile number." . ($last ? '<br><small>' . e($last) . '</small>' : ''));
    redirect('app/pending.php');
}
$waRows = array_values(array_filter(array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'url' => wa_link($r)], $rows), fn($x) => $x['url']));
$insts = institutes(); $mkOpts = fn($sql) => array_column(qa($sql), 'name', 'id');
$years = array_column(qa("SELECT DISTINCT YEAR(admission_date) y FROM students WHERE admission_date IS NOT NULL ORDER BY y DESC"), 'y', 'y');
page_start('Pending / Remaining Fees'); ?>
<div class="card mb-3"><div class="card-body"><form method="post" class="row g-2 align-items-end"><?= csrf() ?><input type="hidden" name="do" value="filter">
<?php f_select('gender', 'Gender (Male / Female)', App\Core\Filters::GENDERS, $fGender, '', 'col-6 col-md-2', 'All'); f_select('course', 'Course', $mkOpts("SELECT id,name FROM courses ORDER BY name"), $fCourse, '', 'col-6 col-md-3', 'All');
f_select('batch', 'Batch', $mkOpts("SELECT b.id, CONCAT(b.name,' — ',c.name) name FROM batches b JOIN courses c ON c.id=b.course_id ORDER BY b.id DESC"), $fBatch, '', 'col-md-3', 'All');
f_select('shift', 'Shift', $mkOpts("SELECT id,name FROM shifts ORDER BY id"), $fShift, '', 'col-md-2', 'All');
if ($insts) f_select('inst', 'Institute', ['main' => 'Main institute'] + array_column($insts, 'name', 'id'), $fInst, '', 'col-md-2', 'All');
f_select('year', 'Admission year', $years, $fYear, '', 'col-md-2', 'All');
f_select('period', 'Which dues', $PERIODS, $fPeriod, '', 'col-md-4', null);
f_select('pay', 'Payment status', $PAYS, $fPay, '', 'col-md-2', null);
f_input('min', 'Remaining from', $fMin, 'number', 'min="0" step="any"', 'col-md-2'); f_input('max', 'Remaining up to', $fMax, 'number', 'min="0" step="any"', 'col-md-2');
f_input('from', 'Next due from', $fFrom, 'date', '', 'col-md-2'); f_input('to', 'Next due to', $fTo, 'date', '', 'col-md-2');
f_select('sort', 'Sort by', $SORTS, $fSort, '', 'col-md-2', null);
f_input('q', 'Search (name / ID / father / phone)', $fQ, 'text', 'maxlength="60" autocomplete="off"', 'col-md-3'); ?>
<div class="col-auto"><button class="btn btn-navy" name="f" value="<?= e($flt) ?>"><i class="bi bi-funnel"></i> Show</button></div>
<?php if ($filtered): ?><div class="col-auto"><button class="btn btn-light" name="do" value="clear" formnovalidate>Clear</button></div><?php endif; ?>
<?php if (can('reports.export')): ?><div class="col-auto"><button class="btn btn-success" name="do" value="xlsx" title="Download the list shown below as Excel"><i class="bi bi-file-earmark-excel"></i> Excel</button> <button class="btn btn-outline-success" name="do" value="csv"><i class="bi bi-filetype-csv"></i> CSV</button> <button class="btn btn-outline-danger" name="do" value="pdf"><i class="bi bi-file-earmark-pdf"></i> PDF</button></div><?php endif; ?>
<div class="col text-end small text-muted"><?= count($rows) ?> students<br>Due now: <b class="text-danger"><?= money($sumDue) ?></b> · Remaining: <b class="text-dark"><?= money($sumRem) ?></b></div>
<div class="col-12"><div class="btn-group"><?php foreach (['due' => 'Due now / overdue', 'week' => 'Due within 7 days', 'all' => 'All remaining'] as $k => $l): ?><button class="btn btn-<?= $flt === $k ? 'navy' : 'outline-secondary' ?>" name="f" value="<?= $k ?>"><?= $l ?></button><?php endforeach; ?></div>
<?php if ($fPeriod === 'active' && $nOld): ?><span class="ms-2 small text-muted"><i class="bi bi-eye-slash"></i> <?= $nOld ?> old pending students (all dues older than 12 months) are hidden — choose "Old pending only" or "All years" in "Which dues".</span><?php endif; ?></div>
</form></div></div>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
<div class="ms-auto d-flex flex-wrap gap-2"><?php if ($waRows): ?><button class="btn btn-success" id="waNext"><i class="bi bi-whatsapp"></i> WhatsApp all one by one <span class="badge bg-light text-dark" id="waLeft"></span></button><?php endif; ?>
<?php if (S('sms_api_url') && $rows): ?><form method="post" data-confirm="Send automatic SMS reminder to <?= count($rows) ?> students on this list?"><?= csrf() ?><input type="hidden" name="do" value="sms_all"><button class="btn btn-outline-success"><i class="bi bi-send"></i> Auto SMS to all (<?= count($rows) ?>)</button></form>
<?php elseif (can('settings.manage')): ?><a class="btn btn-outline-secondary" href="settings.php#sms" title="Needs an SMS gateway account"><i class="bi bi-gear"></i> Set up auto SMS</a><?php endif; ?></div></div>
<div class="card"><div class="card-body"><?php table_open(['Student', 'Course / Batch', 'Phone', 'Next due', 'Due now', 'Total remaining', 'Remind', '']); foreach ($rows as $r): $wl = wa_link($r); ?>
<tr id="r<?= $r['id'] ?>" class="<?= $r['overdue'] > 0 ? 'table-danger' : '' ?>"><td><a href="student_view.php?id=<?= $r['id'] ?>"><b><?= e($r['name']) ?></b></a><br><small class="text-muted"><?= e($r['student_no']) ?> · s/o <?= e($r['father_name']) ?></small></td><td><?= e($r['course_name']) ?><br><small><?= e($r['batch_name']) ?></small></td><td><?= e($r['phone']) ?></td>
<td data-order="<?= e($r['next_due']) ?>"><?= dfmt($r['next_due']) ?></td><td class="fw-bold text-danger"><?= money($r['overdue']) ?></td><td class="fw-bold"><?= money($r['remaining']) ?></td>
<td class="text-nowrap"><?php if ($wl): ?><a class="btn btn-sm btn-success wa" data-id="<?= $r['id'] ?>" target="_blank" href="<?= e($wl) ?>" title="Send WhatsApp reminder"><i class="bi bi-whatsapp"></i> WhatsApp</a> <a class="btn btn-sm btn-outline-success" href="<?= e(sms_link($r)) ?>" title="SMS (opens on mobile)"><i class="bi bi-chat-dots"></i> SMS</a><span class="sent-mark text-success small ms-1 d-none"><i class="bi bi-check2-all"></i> sent</span><?php else: ?><span class="small text-muted">no mobile no.</span><?php endif; ?></td>
<td><?php if (can('fees.collect')): ?><a class="btn btn-sm btn-teal" href="collect.php?s=<?= urlencode($r['student_no']) ?>">Collect</a><?php endif; ?></td></tr>
<?php endforeach; table_close(); ?>
<div class="small text-muted mt-2"><i class="bi bi-info-circle"></i> WhatsApp opens with the reminder message already written — just press Send. The message can be changed in Settings &gt; SMS / WhatsApp. Rows you already messaged today are marked "sent".</div></div></div>
<?php page_end("<script>(function(){var list=" . json_encode($waRows) . ",key='wa_sent_'+new Date().toISOString().slice(0,10),sent={};try{sent=JSON.parse(localStorage.getItem(key)||'{}')}catch(e){}
function mark(id){sent[id]=1;try{localStorage.setItem(key,JSON.stringify(sent))}catch(e){}var r=document.getElementById('r'+id);if(r){var m=r.querySelector('.sent-mark');if(m)m.classList.remove('d-none')}upd()}
function left(){return list.filter(function(x){return !sent[x.id]})}function upd(){var b=document.getElementById('waLeft');if(b)b.textContent=left().length+' left'}
Object.keys(sent).forEach(function(id){var r=document.getElementById('r'+id);if(r){var m=r.querySelector('.sent-mark');if(m)m.classList.remove('d-none')}});upd();
document.querySelectorAll('a.wa').forEach(function(a){a.addEventListener('click',function(){mark(a.dataset.id)})});
var n=document.getElementById('waNext');if(n)n.addEventListener('click',function(){var x=left()[0];if(!x){alert('All students on this list have been messaged today.');return}window.open(x.url,'_blank');mark(x.id)});})();</script>");