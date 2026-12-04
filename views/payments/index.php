<?php /** All Receipts. Vars: $f, $rows, $sum, $state, $by, $collectors, $opts */
$sel = function (string $n, string $l, array $o, $v, string $blank = 'All') {
    echo "<div class='col-6 col-md-3 col-xl-2'><label class='form-label small mb-1'>" . e($l) . "</label><select name='" . e($n) . "' class='form-select form-select-sm'><option value=''>" . e($blank) . "</option>";
    foreach ($o as $k => $t) echo "<option value='" . e($k) . "'" . ((string)$k === (string)$v ? ' selected' : '') . '>' . e($t) . '</option>';
    echo '</select></div>';
};
$qs = $f->query(['state' => $state ?: null, 'by' => $by ?: null, 'status' => null]);
?>
<div class="row g-2 mb-3">
<?php foreach ([['Total collected', cur() . ' ' . money($sum['total']), 'bi-cash-coin', 'bg-g'], ['Admission fee', cur() . ' ' . money($sum['adm']), 'bi-door-open-fill', 'bg-o'],
               ['Tuition fee', cur() . ' ' . money($sum['tui']), 'bi-mortarboard-fill', 'bg-t'], ['Receipts', $sum['n'] . ($sum['void'] ? ' · ' . $sum['void'] . ' void' : ''), 'bi-receipt', 'bg-n']] as [$l, $v, $ic, $bg]): ?>
<div class="col-6 col-lg-3"><div class="stat"><div class="ic <?= $bg ?>"><i class="bi <?= $ic ?>"></i></div><div><div class="v fs-5"><?= e($v) ?></div><div class="l"><?= e($l) ?></div></div></div></div><?php endforeach; ?>
</div>
<?php if (count($sum['byInst']) > 1 || $sum['male'] || $sum['female']): ?><div class="card mb-3"><div class="card-body py-2 small d-flex flex-wrap gap-3 align-items-center">
<?php foreach ($sum['byInst'] as $in => $b): ?><span><b><?= e($in) ?>:</b> <?= e(cur()) ?> <?= money($b['adm'] + $b['tui']) ?> <span class="text-muted">(admission <?= money($b['adm']) ?> · tuition <?= money($b['tui']) ?> · <?= (int)$b['n'] ?> receipts)</span></span><?php endforeach; ?>
<span class="ms-md-auto text-muted"><i class="bi bi-gender-male"></i> <?= money($sum['male']) ?> · <i class="bi bi-gender-female"></i> <?= money($sum['female']) ?></span></div></div><?php endif; ?>
<div class="card mb-3 filter-card"><div class="card-body py-2">
<button class="btn btn-sm btn-outline-secondary w-100 d-md-none mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#pbar"><i class="bi bi-funnel"></i> Filters</button>
<form class="collapse d-md-block" id="pbar"><div class="row g-2 align-items-end">
 <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-1">From</label><input type="date" name="from" value="<?= e($f->from) ?>" class="form-control form-control-sm"></div>
 <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-1">To</label><input type="date" name="to" value="<?= e($f->to) ?>" class="form-control form-control-sm"></div>
 <?php $quick = ['Today' => [date('Y-m-d'), date('Y-m-d')], 'Yesterday' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))], 'This week' => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d')],
   'This month' => [date('Y-m-01'), date('Y-m-d')], 'Last month' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))], 'This year' => [date('Y-01-01'), date('Y-m-d')]]; ?>
 <div class="col-12 order-last d-flex flex-wrap gap-1 quick-dates"><span class="small text-muted me-1 align-self-center">Quick:</span><?php foreach ($quick as $ql => [$qf, $qt]): ?><a class="btn btn-xs <?= $f->from === $qf && $f->to === $qt ? 'btn-navy' : 'btn-light border' ?>" href="?<?= e($f->query(['from' => $qf, 'to' => $qt, 'state' => $state ?: null, 'by' => $by ?: null, 'status' => null])) ?>"><?= e($ql) ?></a><?php endforeach; ?></div>
 <?php $sel('gender', 'Gender (Male / Female)', App\Core\Filters::GENDERS, $f->gender); $sel('course', 'Course', $opts['course'], $f->course); $sel('batch', 'Batch', $opts['batch'], $f->batch);
 $sel('method', 'Method', array_combine(App\Core\Filters::METHODS, App\Core\Filters::METHODS), $f->method); if ($opts['inst']) $sel('inst', 'Institute', $opts['inst'], $f->inst); $sel('by', 'Collected by', $collectors, $by); $sel('state', 'Receipt status', ['ok' => 'OK only', 'void' => 'Void only'], $state, 'OK + Void'); ?>
 <div class="col-12 col-md-3 col-xl-2"><label class="form-label small mb-1">Search</label><input name="q" value="<?= e($f->q) ?>" class="form-control form-control-sm" placeholder="Name / ID / phone"></div>
 <div class="col-12 col-md-auto d-flex gap-2"><button class="btn btn-sm btn-navy flex-fill"><i class="bi bi-funnel"></i> Show</button><a class="btn btn-sm btn-light flex-fill" href="payments.php">Clear</a></div>
 <?php if (can('reports.export')): ?><div class="col-12 col-md-auto ms-md-auto d-flex gap-2"><a class="btn btn-sm btn-success flex-fill" href="?<?= e($qs) ?>&export=xlsx"><i class="bi bi-file-earmark-excel"></i> Excel</a>
 <a class="btn btn-sm btn-outline-success flex-fill" href="?<?= e($qs) ?>&export=csv"><i class="bi bi-filetype-csv"></i> CSV</a><a class="btn btn-sm btn-outline-danger flex-fill" href="?<?= e($qs) ?>&export=pdf"><i class="bi bi-file-earmark-pdf"></i> PDF</a></div><?php endif; ?>
</div></form></div></div>
<div class="card"><div class="card-body p-0 p-md-3"><div class="table-responsive"><table class="table table-hover align-middle dt mb-0 rpt"><thead><tr><th>Receipt</th><th>Date</th><th>Student</th><th>Gender</th><th>Course</th><th class="text-end">Admission</th><th class="text-end">Tuition</th><th class="text-end">Total</th><th>Method</th><th>Collected by</th><th>Status</th><th data-orderable="false"></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr class="<?= $r['voided'] ? 'row-void' : '' ?>">
<td data-label="Receipt" class="fw-semibold"><?= e($r['receipt_no']) ?></td><td data-label="Date" data-order="<?= e($r['paid_on']) ?>"><?= dfmt($r['paid_on']) ?></td>
<td data-label="Student"><?= e($r['name']) ?><br><small class="text-muted"><?= e($r['student_no']) ?></small></td><td data-label="Gender"><?= $r['gender'] === 'Male' ? '<span class="g-pill g-m">Male</span>' : ($r['gender'] === 'Female' ? '<span class="g-pill g-f">Female</span>' : '<span class="g-pill">—</span>') ?></td>
<td data-label="Course"><?= e($r['course']) ?><br><small class="text-muted"><?= e($r['inst']) ?></small></td><td data-label="Admission" class="text-end"><?= $r['adm'] ? money($r['adm']) : '—' ?></td><td data-label="Tuition" class="text-end"><?= $r['tui'] ? money($r['tui']) : '—' ?></td><td data-label="Total" class="text-end fw-bold <?= $r['voided'] ? 'text-decoration-line-through text-muted' : '' ?>"><?= money($r['amount']) ?></td><td data-label="Method"><?= e($r['method']) ?></td><td data-label="Collected by"><?= e($r['collector']) ?></td>
<td data-label="Status"><?= $r['voided'] ? '<span class="badge bg-danger">VOID</span>' : '<span class="badge bg-success">OK</span>' ?></td><td><a class="btn btn-sm btn-outline-primary" href="receipt.php?id=<?= (int)$r['id'] ?>">Open</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php if (!$rows): ?><div class="p-4 text-center text-muted">No receipts for these filters.</div><?php endif; ?></div></div>
