<?php /** All Receipts. Vars: $f, $rows, $sum, $state, $by, $collectors, $opts */
$sel = function (string $n, string $l, array $o, $v, string $blank = 'All') {
    echo "<div class='col-6 col-md-3 col-xl-2'><label class='form-label small mb-1'>" . e($l) . "</label><select name='" . e($n) . "' class='form-select form-select-sm'><option value=''>" . e($blank) . "</option>";
    foreach ($o as $k => $t) echo "<option value='" . e($k) . "'" . ((string)$k === (string)$v ? ' selected' : '') . '>' . e($t) . '</option>';
    echo '</select></div>';
};
$qs = $f->query(['state' => $state ?: null, 'by' => $by ?: null, 'status' => null]);
?>
<div class="row g-2 mb-3">
<?php foreach ([['Collected', cur() . ' ' . money($sum['total']), 'bi-cash-coin', 'bg-g'], ['Receipts', $sum['n'] . ($sum['void'] ? ' · ' . $sum['void'] . ' void' : ''), 'bi-receipt', 'bg-n'],
               ['From male students', cur() . ' ' . money($sum['male']), 'bi-gender-male', 'bg-t'], ['From female students', cur() . ' ' . money($sum['female']), 'bi-gender-female', 'bg-f']] as [$l, $v, $ic, $bg]): ?>
<div class="col-6 col-lg-3"><div class="stat"><div class="ic <?= $bg ?>"><i class="bi <?= $ic ?>"></i></div><div><div class="v fs-5"><?= e($v) ?></div><div class="l"><?= e($l) ?></div></div></div></div><?php endforeach; ?>
</div>
<div class="card mb-3 filter-card"><div class="card-body py-2">
<button class="btn btn-sm btn-outline-secondary w-100 d-md-none mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#pbar"><i class="bi bi-funnel"></i> Filters</button>
<form class="collapse d-md-block" id="pbar"><div class="row g-2 align-items-end">
 <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-1">From</label><input type="date" name="from" value="<?= e($f->from) ?>" class="form-control form-control-sm"></div>
 <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-1">To</label><input type="date" name="to" value="<?= e($f->to) ?>" class="form-control form-control-sm"></div>
 <?php $sel('gender', 'Gender (Male / Female)', App\Core\Filters::GENDERS, $f->gender); $sel('course', 'Course', $opts['course'], $f->course); $sel('batch', 'Batch', $opts['batch'], $f->batch);
 $sel('method', 'Method', array_combine(App\Core\Filters::METHODS, App\Core\Filters::METHODS), $f->method); $sel('by', 'Collected by', $collectors, $by); $sel('state', 'Receipt status', ['ok' => 'OK only', 'void' => 'Void only'], $state, 'OK + Void'); ?>
 <div class="col-12 col-md-3 col-xl-2"><label class="form-label small mb-1">Search</label><input name="q" value="<?= e($f->q) ?>" class="form-control form-control-sm" placeholder="Name / ID / phone"></div>
 <div class="col-12 col-md-auto d-flex gap-2"><button class="btn btn-sm btn-navy flex-fill"><i class="bi bi-funnel"></i> Show</button><a class="btn btn-sm btn-light flex-fill" href="payments.php">Clear</a></div>
 <?php if (can('reports.export')): ?><div class="col-12 col-md-auto ms-md-auto d-flex gap-2"><a class="btn btn-sm btn-success flex-fill" href="?<?= e($qs) ?>&export=xlsx"><i class="bi bi-file-earmark-excel"></i> Excel</a>
 <a class="btn btn-sm btn-outline-success flex-fill" href="?<?= e($qs) ?>&export=csv"><i class="bi bi-filetype-csv"></i> CSV</a><a class="btn btn-sm btn-outline-danger flex-fill" href="?<?= e($qs) ?>&export=pdf"><i class="bi bi-file-earmark-pdf"></i> PDF</a></div><?php endif; ?>
</div></form></div></div>
<div class="card"><div class="card-body p-0 p-md-3"><div class="table-responsive"><table class="table table-hover align-middle dt mb-0 rpt"><thead><tr><th>Receipt</th><th>Date</th><th>Student</th><th>Gender</th><th>Course</th><th class="text-end">Amount</th><th>Method</th><th>Collected by</th><th>Status</th><th data-orderable="false"></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr class="<?= $r['voided'] ? 'row-void' : '' ?>">
<td data-label="Receipt" class="fw-semibold"><?= e($r['receipt_no']) ?></td><td data-label="Date" data-order="<?= e($r['paid_on']) ?>"><?= dfmt($r['paid_on']) ?></td>
<td data-label="Student"><?= e($r['name']) ?><br><small class="text-muted"><?= e($r['student_no']) ?></small></td><td data-label="Gender"><?= $r['gender'] === 'Male' ? '<span class="g-pill g-m">Male</span>' : ($r['gender'] === 'Female' ? '<span class="g-pill g-f">Female</span>' : '<span class="g-pill">—</span>') ?></td>
<td data-label="Course"><?= e($r['course']) ?></td><td data-label="Amount" class="text-end fw-bold <?= $r['voided'] ? 'text-decoration-line-through text-muted' : '' ?>"><?= money($r['amount']) ?></td><td data-label="Method"><?= e($r['method']) ?></td><td data-label="Collected by"><?= e($r['collector']) ?></td>
<td data-label="Status"><?= $r['voided'] ? '<span class="badge bg-danger">VOID</span>' : '<span class="badge bg-success">OK</span>' ?></td><td><a class="btn btn-sm btn-outline-primary" href="receipt.php?id=<?= (int)$r['id'] ?>">Open</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php if (!$rows): ?><div class="p-4 text-center text-muted">No receipts for these filters.</div><?php endif; ?></div></div>
