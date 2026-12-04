<?php
/**
 * Shared filter bar.  Vars: $f (Filters), $opts (Report::options()), $show (list of fields), $hidden (extra hidden inputs), $exportBase (url or '').
 * On phones the bar is folded behind a "Filters" button so the list stays visible.
 */
use App\Core\Filters;
$show = $show ?? ['gender', 'course', 'batch', 'status', 'q'];
$hidden = $hidden ?? [];
$sel = function (string $name, string $label, array $o, $val, string $blank = 'All') {
    echo "<div class='col-6 col-md-3 col-xl-2'><label class='form-label small mb-1'>" . e($label) . "</label><select name='" . e($name) . "' class='form-select form-select-sm'>";
    if ($blank !== '') echo "<option value=''>" . e($blank) . "</option>";
    foreach ($o as $k => $t) echo "<option value='" . e($k) . "'" . ((string)$k === (string)$val ? ' selected' : '') . ">" . e($t) . "</option>";
    echo '</select></div>';
};
$active = array_filter([$f->gender, $f->fee, $f->course, $f->batch, $f->shift, $f->year, $f->inst, $f->method, $f->q]);
?>
<div class="card mb-3 filter-card"><div class="card-body py-2">
<button class="btn btn-sm btn-outline-secondary w-100 d-md-none mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#fbar"><i class="bi bi-funnel"></i> Filters<?= $active ? ' (' . count($active) . ' on)' : '' ?></button>
<form method="get" class="collapse d-md-block" id="fbar"><div class="row g-2 align-items-end">
<?php foreach ($hidden as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
<?php
foreach ($show as $fld) {
    switch ($fld) {
        case 'dates': ?>
            <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-1">From</label><input type="date" name="from" value="<?= e($f->from) ?>" class="form-control form-control-sm"></div>
            <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-1">To</label><input type="date" name="to" value="<?= e($f->to) ?>" class="form-control form-control-sm"></div>
            <?php $quick = ['Today' => [date('Y-m-d'), date('Y-m-d')], 'Yesterday' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
                'This week' => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d')], 'This month' => [date('Y-m-01'), date('Y-m-d')],
                'Last month' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))], 'This year' => [date('Y-01-01'), date('Y-m-d')]]; ?>
            <div class="col-12 order-last d-flex flex-wrap gap-1 quick-dates"><span class="small text-muted me-1 align-self-center">Quick:</span><?php foreach ($quick as $ql => [$qf, $qt]): ?><a class="btn btn-xs <?= $f->from === $qf && $f->to === $qt ? 'btn-navy' : 'btn-light border' ?>" href="?<?= e($f->query($hidden + ['from' => $qf, 'to' => $qt])) ?>"><?= e($ql) ?></a><?php endforeach; ?></div>
        <?php break;
        case 'gender': $sel('gender', 'Gender (Male / Female)', Filters::GENDERS, $f->gender); break;
        case 'fee': $sel('fee', 'Fee status', Filters::FEE, $f->fee); break;
        case 'group': $sel('group', 'Show per', ['institute' => 'Institute', 'course' => 'Course'], $f->group, ''); break;
        case 'course': $sel('course', 'Course', $opts['course'], $f->course); break;
        case 'batch': $sel('batch', 'Batch', $opts['batch'], $f->batch); break;
        case 'shift': $sel('shift', 'Shift', $opts['shift'], $f->shift); break;
        case 'year': $sel('year', 'Admission year', $opts['year'], $f->year); break;
        case 'inst': if ($opts['inst']) $sel('inst', 'Institute', $opts['inst'], $f->inst); break;
        case 'status': $sel('status', 'Status', Filters::STATUSES, $f->status, ''); break;
        case 'method': $sel('method', 'Payment method', array_combine(Filters::METHODS, Filters::METHODS), $f->method); break;
        case 'q': ?><div class="col-12 col-md-3 col-xl-2"><label class="form-label small mb-1">Search</label><input name="q" value="<?= e($f->q) ?>" maxlength="60" class="form-control form-control-sm" placeholder="Name / ID / phone / CNIC"></div><?php break;
    }
}
?>
<div class="col-12 col-md-auto d-flex gap-2"><button class="btn btn-sm btn-navy flex-fill"><i class="bi bi-funnel"></i> Show</button>
<a class="btn btn-sm btn-light flex-fill" href="?<?= e(http_build_query($hidden)) ?>">Clear</a></div>
<?php if (!empty($exportBase) && can('reports.export')): ?>
<div class="col-12 col-md-auto ms-md-auto d-flex gap-2">
  <a class="btn btn-sm btn-success flex-fill" href="<?= e($exportBase . '&export=xlsx') ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a>
  <a class="btn btn-sm btn-outline-success flex-fill" href="<?= e($exportBase . '&export=csv') ?>"><i class="bi bi-filetype-csv"></i> CSV</a>
  <a class="btn btn-sm btn-outline-danger flex-fill" href="<?= e($exportBase . '&export=pdf') ?>"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
</div><?php endif; ?>
</div></form></div></div>
