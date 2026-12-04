<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = need('fees.collect');
$backdate = can('reports.view');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sid = (int)post('student_id');
    try {
        $s = q1("SELECT * FROM students WHERE id=? AND status='active'", [$sid]); if (!$s) throw new RuntimeException('Active student not found.');
        $date = $backdate && post('paid_on') ? post('paid_on') : date('Y-m-d');
        $methods = ['Cash', 'Online Transfer', 'Bank Deposit', 'Cheque', 'JazzCash/Easypaisa'];
        $pid = record_payment($sid, (float)post('amount'), $date, in_array(post('method'), $methods) ? post('method') : 'Cash', nul(post('reference')), nul(post('remarks')), (int)$u['id'], post('for'));
        audit('payment', payment_full($pid)['receipt_no'] . ' ' . money((float)post('amount')));
        $m = 'Payment recorded.'; if ($s['email']) $m .= email_receipt($pid) ? ' Receipt emailed to ' . e($s['email']) . '.' : ' <br><small>Receipt email not sent: ' . e($GLOBALS['MAIL_LAST_ERROR'] ?? '') . '</small>';
        flash('success', $m); redirect('app/receipt.php?id=' . $pid . '&copies=1');
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); redirect('app/collect.php?s=' . urlencode($s['student_no'] ?? '')); }
}
$term = trim($_GET['s'] ?? ''); $s = null; $matches = [];
if ($term !== '') {
    $s = q1("SELECT s.*, c.name course_name, b.name batch_name FROM students s JOIN courses c ON c.id=s.course_id LEFT JOIN batches b ON b.id=s.batch_id WHERE s.student_no=? AND s.status='active'", [$term]);
    if (!$s) { $l = '%' . $term . '%'; $matches = qa("SELECT s.id,s.student_no,s.name,s.father_name,s.phone,c.name course_name FROM students s JOIN courses c ON c.id=s.course_id WHERE s.status='active' AND (s.name LIKE ? OR s.phone LIKE ? OR s.father_name LIKE ?) LIMIT 15", [$l, $l, $l]);
        if (count($matches) === 1) redirect('app/collect.php?s=' . urlencode($matches[0]['student_no'])); }
}
$mine = qa("SELECT p.id,p.receipt_no,p.amount,p.paid_on,p.voided,s.name FROM payments p JOIN students s ON s.id=p.student_id WHERE p.collected_by=? ORDER BY p.id DESC LIMIT 8", [(int)$u['id']]);
page_start('Collect Fee'); ?>
<div class="row g-3"><div class="col-lg-8">
<div class="card mb-3"><div class="card-body"><form class="d-flex gap-2"><input name="s" class="form-control form-control-lg" placeholder="Student ID, name, father name or phone" value="<?= e($term) ?>" data-student-search="ajax_students.php" autofocus autocomplete="off"><button class="btn btn-navy btn-lg">Find</button></form></div></div>
<?php if ($matches): ?><div class="card mb-3"><div class="list-group list-group-flush"><?php foreach ($matches as $m): ?><a class="list-group-item list-group-item-action" href="?s=<?= urlencode($m['student_no']) ?>"><b><?= e($m['name']) ?></b> s/o <?= e($m['father_name']) ?> · <?= e($m['student_no']) ?> · <?= e($m['course_name']) ?> · <?= e($m['phone']) ?></a><?php endforeach; ?></div></div>
<?php elseif ($term !== '' && !$s): ?><div class="alert alert-warning">No active student found.</div><?php endif; ?>
<?php if ($s): $f = fin((int)$s['id']); $inst = qa("SELECT * FROM fee_installments WHERE student_id=? AND status<>'paid' ORDER BY due_date, seq", [(int)$s['id']]); $nextDue = $inst ? min((float)$inst[0]['amount'] - (float)$inst[0]['paid'], $f['remaining']) : 0; ?>
<div class="card"><div class="card-header"><b><?= e($s['name']) ?></b> <small class="text-muted">s/o <?= e($s['father_name']) ?> · <?= e($s['student_no']) ?> · <?= e($s['course_name']) ?> <?= e($s['batch_name']) ?></small></div><div class="card-body">
<div class="row g-3 mb-3"><div class="col-md-4"><div class="stat"><div><div class="v <?= $f['remaining'] > 0 ? 'text-danger' : 'text-success' ?>"><?= money($f['remaining']) ?></div><div class="l">Remaining (<?= cur() ?>)</div></div></div></div>
<div class="col-md-4"><div class="stat"><div><div class="v"><?= money($f['overdue']) ?></div><div class="l">Due now / overdue</div></div></div></div><div class="col-md-4"><div class="stat"><div><div class="v fs-5"><?= dfmt($f['next_due']) ?></div><div class="l">Next due date</div></div></div></div></div>
<?php if ($inst): $admLeft = array_sum(array_map(fn($i) => $i['kind'] === 'admission' ? $i['amount'] - $i['paid'] : 0, $inst)); $tuiLeft = $f['remaining'] - $admLeft; ?>
<div class="d-flex flex-wrap gap-2 mb-2"><span class="chip"><i class="bi bi-door-open"></i> Admission fee due: <b><?= money($admLeft) ?></b></span><span class="chip"><i class="bi bi-mortarboard"></i> Tuition fee due: <b><?= money($tuiLeft) ?></b></span></div>
<table class="table table-sm"><thead><tr><th>Installment</th><th>Due</th><th class="text-end">Balance</th></tr></thead><tbody><?php foreach ($inst as $i): ?><tr class="<?= $i['due_date'] < date('Y-m-d') ? 'table-danger' : '' ?>"><td><?= e($i['label']) ?><?= $i['kind'] === 'admission' ? ' <span class="badge bg-warning text-dark">Admission</span>' : ' <span class="badge bg-light text-dark border">Tuition</span>' ?></td><td><?= dfmt($i['due_date']) ?></td><td class="text-end"><?= money($i['amount'] - $i['paid']) ?></td></tr><?php endforeach; ?></tbody></table>
<form method="post" class="row g-3"><?= csrf() ?><input type="hidden" name="student_id" value="<?= $s['id'] ?>">
<?php f_input('amount', 'Amount received (' . cur() . ')', $f['overdue'] > 0 ? min($f['overdue'], $f['remaining']) : $nextDue, 'number', 'step="0.01" min="1" max="' . $f['remaining'] . '" required autofocus', 'col-md-4');
if ($backdate) f_input('paid_on', 'Payment date', date('Y-m-d'), 'date', 'max="' . date('Y-m-d') . '"', 'col-md-4'); else echo "<div class='col-md-4'><label class='form-label'>Date</label><input class='form-control' value='" . date('d M Y') . "' disabled></div>";
f_select('for', 'This payment is for', ['' => 'Auto (admission first, then oldest due)'] + ($admLeft > 0 ? ['admission' => 'Admission fee only (' . money($admLeft) . ')'] : []) + ($tuiLeft > 0 ? ['tuition' => 'Tuition fee only (' . money($tuiLeft) . ')'] : []), '', '', 'col-md-4', null);
f_select('method', 'Method', ['Cash' => 'Cash', 'Online Transfer' => 'Online Transfer', 'Bank Deposit' => 'Bank Deposit', 'Cheque' => 'Cheque', 'JazzCash/Easypaisa' => 'JazzCash/Easypaisa'], 'Cash', '', 'col-md-4', null);
f_input('reference', 'Reference / Txn / Cheque no.', '', 'text', '', 'col-md-6'); f_input('remarks', 'Remarks', '', 'text', '', 'col-md-6'); ?>
<div class="col-12"><button class="btn btn-teal btn-lg">Save & print receipt</button></div></form>
<?php else: ?><div class="alert alert-success mb-0">✅ No balance remaining. Fees fully paid.</div><?php endif; ?></div></div><?php endif; ?></div>
<div class="col-lg-4"><?php $myd = App\Models\Report::dayByInstitute(date('Y-m-d'), date('Y-m-d'), (int)$u['id']); ?><div class="card mb-3"><div class="card-header">My collection today</div><div class="card-body py-2">
<div class="d-flex justify-content-between"><span>Total</span><b><?= e(cur()) ?> <?= money($myd['total']) ?></b></div><div class="d-flex justify-content-between small"><span>Admission fee</span><span><?= money($myd['adm']) ?></span></div><div class="d-flex justify-content-between small"><span>Tuition fee</span><span><?= money($myd['tui']) ?></span></div>
<?php if (count($myd['inst']) > 1) foreach ($myd['inst'] as $x): ?><div class="d-flex justify-content-between small text-muted border-top mt-1 pt-1"><span><?= e($x['name']) ?></span><span><?= money($x['total']) ?></span></div><?php endforeach; ?></div></div>
<div class="card"><div class="card-header">My recent collections</div><div class="list-group list-group-flush"><?php foreach ($mine as $m): ?><a href="receipt.php?id=<?= $m['id'] ?>" class="list-group-item list-group-item-action <?= $m['voided'] ? 'text-decoration-line-through text-muted' : '' ?>"><?= e($m['name']) ?><br><small><?= e($m['receipt_no']) ?> · <?= dfmt($m['paid_on']) ?></small><b class="float-end"><?= money($m['amount']) ?></b></a><?php endforeach; if (!$mine) echo "<div class='p-3 text-muted'>Nothing yet.</div>"; ?></div></div></div></div>
<?php page_end();
