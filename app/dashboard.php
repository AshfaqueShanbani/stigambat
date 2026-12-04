<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('dashboard.view');
maybe_run_reminders();
$st = [
 'students' => (int)qv("SELECT COUNT(*) FROM students WHERE status='active'"),
 'today'    => (float)qv("SELECT COALESCE(SUM(amount),0) FROM payments WHERE voided=0 AND paid_on=CURDATE()"),
 'month'    => (float)qv("SELECT COALESCE(SUM(amount),0) FROM payments WHERE voided=0 AND DATE_FORMAT(paid_on,'%Y-%m')=DATE_FORMAT(CURDATE(),'%Y-%m')"),
 'pending'  => (float)qv("SELECT COALESCE(SUM(amount-paid),0) FROM fee_installments WHERE status<>'paid'"),
 'overdue'  => (float)qv("SELECT COALESCE(SUM(amount-paid),0) FROM fee_installments WHERE status<>'paid' AND due_date<CURDATE()"),
 'apps'     => (int)qv("SELECT COUNT(*) FROM applications WHERE status='new'"),
];
$mon = qa("SELECT DATE_FORMAT(paid_on,'%b %Y') m, SUM(amount) t FROM payments WHERE voided=0 AND paid_on>=DATE_SUB(DATE_FORMAT(CURDATE(),'%Y-%m-01'), INTERVAL 5 MONTH) GROUP BY DATE_FORMAT(paid_on,'%Y-%m') ORDER BY MIN(paid_on)");
$recent = qa("SELECT p.id,p.receipt_no,p.amount,p.paid_on,s.name,s.student_no FROM payments p JOIN students s ON s.id=p.student_id WHERE p.voided=0 ORDER BY p.id DESC LIMIT 7");
$dues = qa("SELECT i.label,i.due_date,i.amount-i.paid due,s.id sid,s.name,s.student_no FROM fee_installments i JOIN students s ON s.id=i.student_id WHERE i.status<>'paid' AND s.status='active' AND i.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY) ORDER BY i.due_date LIMIT 8");
$exOn = can('expenses.manage') && exp_ready();
if ($exOn) {
    $ex_today = (float)qv("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE spent_on=CURDATE()");
    $ex_month = (float)qv("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE DATE_FORMAT(spent_on,'%Y-%m')=DATE_FORMAT(CURDATE(),'%Y-%m')");
    $ex_recent = qa("SELECT * FROM expenses ORDER BY spent_on DESC, id DESC LIMIT 6");
}
page_start('Dashboard');
if (S('admissions_open', '1') !== '1' && can('settings.manage', 'courses.manage')) echo "<div class='alert alert-warning'><i class='bi bi-exclamation-triangle'></i> <b>Website admissions are OFF</b> — no course shows the Apply button. <a href='courses.php'>Turn on</a></div>";
if (!S('logo') && can('settings.manage')) echo "<div class='alert alert-info'><i class='bi bi-image'></i> No logo uploaded yet — it is needed for the website, receipts and ID cards. <a href='settings.php'>Upload logo in Settings</a></div>";
$cards = [['Active students', $st['students'], 'bi-people-fill', 'bg-n'], ['Collected today', cur() . ' ' . money($st['today']), 'bi-cash-coin', 'bg-g'], ['Collected this month', cur() . ' ' . money($st['month']), 'bi-calendar-check', 'bg-t'],
          ['Total pending', cur() . ' ' . money($st['pending']), 'bi-hourglass-split', 'bg-o'], ['Overdue', cur() . ' ' . money($st['overdue']), 'bi-exclamation-triangle-fill', 'bg-r'], ['New applications', $st['apps'], 'bi-inbox-fill', 'bg-n']];
?><div class="row g-3 mb-3"><?php foreach ($cards as [$l, $v, $ic, $bg]): ?><div class="col-6 col-lg-4 col-xl-2"><div class="stat"><div class="ic <?= $bg ?>"><i class="bi <?= $ic ?>"></i></div><div><div class="v"><?= e($v) ?></div><div class="l"><?= e($l) ?></div></div></div></div><?php endforeach; ?></div>
<?php $td = App\Models\Report::dayByInstitute(date('Y-m-d'), date('Y-m-d')); $mo = App\Models\Report::dayByInstitute(date('Y-m-01'), date('Y-m-d')); ?>
<div class="row g-3 mb-3"><?php foreach ([['Today total', $td['total'], 'bi-cash-coin', 'bg-g', $td['n'] . ' receipts'], ['Today admission fee', $td['adm'], 'bi-door-open-fill', 'bg-o', 'this month ' . money($mo['adm'])], ['Today tuition fee', $td['tui'], 'bi-mortarboard-fill', 'bg-t', 'this month ' . money($mo['tui'])]] as [$l, $v, $ic, $bg, $sub]): ?>
<div class="col-12 col-md-4"><a class="stat text-decoration-none text-reset" href="<?= url('app/payments.php?from=' . date('Y-m-d') . '&to=' . date('Y-m-d')) ?>"><div class="ic <?= $bg ?>"><i class="bi <?= $ic ?>"></i></div><div><div class="v"><?= e(cur()) ?> <?= money($v) ?></div><div class="l"><?= e($l) ?> · <?= e($sub) ?></div></div></a></div><?php endforeach; ?></div>
<div class="card mb-3"><div class="card-header d-flex">Institute-wise collection <a class="ms-auto small" href="<?= url('app/reports.php?r=fees') ?>">Full report</a></div><div class="table-responsive"><table class="table mb-0 rpt"><thead><tr><th>Institute</th><th class="text-end">Today admission</th><th class="text-end">Today tuition</th><th class="text-end">Today total</th><th class="text-end">Month admission</th><th class="text-end">Month tuition</th><th class="text-end">Month total</th></tr></thead><tbody>
<?php $names = array_unique(array_merge(array_column($td['inst'], 'name'), array_column($mo['inst'], 'name'))); sort($names); $ti = array_column($td['inst'], null, 'name'); $mi = array_column($mo['inst'], null, 'name');
foreach ($names as $nm): $a = $ti[$nm] ?? ['adm' => 0, 'tui' => 0, 'total' => 0]; $b = $mi[$nm] ?? ['adm' => 0, 'tui' => 0, 'total' => 0]; ?><tr><td data-label="Institute"><b><?= e($nm) ?></b></td><td data-label="Today admission" class="text-end"><?= money($a['adm']) ?></td><td data-label="Today tuition" class="text-end"><?= money($a['tui']) ?></td><td data-label="Today total" class="text-end fw-bold"><?= money($a['total']) ?></td>
<td data-label="Month admission" class="text-end"><?= money($b['adm']) ?></td><td data-label="Month tuition" class="text-end"><?= money($b['tui']) ?></td><td data-label="Month total" class="text-end fw-bold"><?= money($b['total']) ?></td></tr><?php endforeach; if (!$names): ?><tr><td colspan="7" class="text-muted">No payments this month yet.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php if ($exOn): ?><div class="row g-3 mb-3"><?php foreach ([['Expenses today · اڄ جو خرچ', cur() . ' ' . money($ex_today), 'bi-cash-stack', 'bg-o'], ['Expenses this month · هن مهيني جو خرچ', cur() . ' ' . money($ex_month), 'bi-calendar-minus', 'bg-r'],
  ['Collected − expenses (month)', cur() . ' ' . money($st['month'] - $ex_month), 'bi-piggy-bank-fill', $st['month'] - $ex_month >= 0 ? 'bg-g' : 'bg-r']] as [$l, $v, $ic, $bg]): ?><div class="col-12 col-md-4"><div class="stat"><div class="ic <?= $bg ?>"><i class="bi <?= $ic ?>"></i></div><div><div class="v"><?= e($v) ?></div><div class="l"><?= e($l) ?></div></div></div></div><?php endforeach; ?></div><?php endif; ?>
<div class="row g-3">
 <div class="col-lg-7"><div class="card"><div class="card-header">Monthly collection</div><div class="card-body"><canvas id="ch" height="110"></canvas></div></div></div>
 <div class="col-lg-5"><div class="card"><div class="card-header d-flex">Due in next 7 days<?php if (can('fees.pending')): ?><a class="ms-auto small" href="<?= url('app/pending.php') ?>">All pending</a><?php endif; ?></div>
  <div class="list-group list-group-flush"><?php foreach ($dues as $d): ?><a class="list-group-item list-group-item-action d-flex" href="<?= url('app/collect.php?s=' . urlencode($d['student_no'])) ?>"><div><b><?= e($d['name']) ?></b><br><small class="text-muted"><?= e($d['label']) ?> · <?= dfmt($d['due_date']) ?></small></div><b class="ms-auto"><?= money($d['due']) ?></b></a><?php endforeach; if (!$dues) echo "<div class='p-3 text-muted'>Nothing due this week.</div>"; ?></div></div></div>
 <div class="col-12"><div class="card"><div class="card-header">Recent payments</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Receipt</th><th>Student</th><th>Date</th><th class="text-end">Amount</th></tr></thead><tbody>
  <?php foreach ($recent as $r): ?><tr><td><a href="<?= url('app/receipt.php?id=' . $r['id']) ?>"><?= e($r['receipt_no']) ?></a></td><td><?= e($r['name']) ?> <small class="text-muted"><?= e($r['student_no']) ?></small></td><td><?= dfmt($r['paid_on']) ?></td><td class="text-end fw-bold text-success"><?= money($r['amount']) ?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
 <?php if ($exOn): ?><div class="col-12"><div class="card"><div class="card-header d-flex">Recent expenses · تازو خرچ<a class="ms-auto small" href="<?= url('app/expenses.php') ?>">All expenses / Add</a></div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Date</th><th>Details</th><th>Paid by</th><th class="text-end">Amount</th></tr></thead><tbody>
  <?php foreach ($ex_recent as $x): ?><tr><td><?= dfmt($x['spent_on']) ?></td><td><?= e($x['title']) ?><?php if ($x['title_sd']): ?> <span dir="rtl" lang="sd" class="text-muted"><?= e($x['title_sd']) ?></span><?php endif; ?></td><td dir="auto"><?= e($x['paid_by']) ?></td><td class="text-end fw-bold text-danger"><?= money($x['amount']) ?></td></tr><?php endforeach; if (!$ex_recent) echo "<tr><td colspan=4 class='text-muted'>No expenses added yet.</td></tr>"; ?></tbody></table></div></div></div><?php endif; ?>
</div>
<?php page_end("<script>new Chart(document.getElementById('ch'),{type:'bar',data:{labels:" . json_encode(array_column($mon, 'm')) . ",datasets:[{label:'Collected',data:" . json_encode(array_map('floatval', array_column($mon, 't'))) . ",backgroundColor:'#0d7377',borderRadius:6}]},options:{plugins:{legend:{display:false}}}});</script>");