<?php
/** @var array $types @var string $type @var App\Core\Filters $f @var array $data @var array $opts */
use App\Core\View;
$show = match ($type) {
    'fees' => ['dates', 'group', 'inst', 'course', 'batch', 'shift', 'gender', 'status'],
    'collection' => ['dates', 'gender', 'course', 'batch', 'shift', 'method', 'inst', 'q'],
    'daily' => ['dates', 'gender', 'course', 'batch', 'inst'],
    'expenses' => ['dates', 'inst', 'q'],
    'trainers' => ['dates'],
    'gender' => ['course', 'batch', 'shift', 'year', 'status', 'inst'],
    'pending', 'defaulters', 'students' => ['gender', 'fee', 'course', 'batch', 'shift', 'year', 'status', 'inst', 'q'],
    default => ['gender', 'course', 'batch', 'shift', 'year', 'status', 'inst', 'q'],
};
$qs = $f->query(['r' => $type]);
?>
<div class="report-tabs mb-3"><?php foreach ($types as $k => $l): ?><a class="btn btn-sm <?= $k === $type ? 'btn-navy' : 'btn-outline-secondary' ?>" href="?r=<?= e($k) ?>"><?= e($l) ?></a><?php endforeach; ?></div>
<?= View::render('partials/filters', ['f' => $f, 'opts' => $opts, 'show' => $show, 'hidden' => ['r' => $type], 'exportBase' => '?' . $qs]) ?>
<?php if ($data['totals'] && $data['rows']): $nums = array_filter($data['totals'], fn($v) => is_int($v) || is_float($v));
 $pick = ['fees' => [9, 3, 6, 4], 'collection' => [14, 12, 13], 'daily' => [8, 2, 3, 1], 'pending' => [12, 10, 11, 13], 'defaulters' => [13, 10, 11, 12]][$type] ?? null;
 if ($pick) $nums = array_intersect_key($nums, array_flip($pick)) ; if ($pick) uksort($nums, fn($a, $b) => array_search($a, $pick) <=> array_search($b, $pick)); ?>
<div class="row g-2 mb-3"><?php foreach (array_slice($nums, 0, 4, true) as $i => $v): ?>
  <div class="col-6 col-md-3"><div class="stat py-2"><div><div class="v fs-5"><?= is_float($v) ? e(cur()) . ' ' . money($v) : (int)$v ?></div><div class="l"><?= e($data['heads'][$i]) ?></div></div></div></div><?php endforeach; ?></div>
<?php endif; ?>
<div class="card"><div class="card-header d-flex flex-wrap gap-2 align-items-center"><span><?= e($types[$type]) ?></span><span class="badge bg-light text-dark border"><?= count($data['rows']) ?> rows</span>
<?php if ($d = $f->describe($opts, App\Models\Report::usesStatus($type))): ?><small class="text-muted"><?= e($d) ?></small><?php endif; ?>
<?php if ($data['dated']): ?><small class="text-muted ms-md-auto"><?= dfmt($f->from) ?> → <?= dfmt($f->to) ?></small><?php endif; ?></div>
<div class="card-body p-0 p-md-3"><div class="table-responsive"><table class="table table-sm table-hover align-middle dt mb-0 rpt"><thead><tr><?php foreach ($data['heads'] as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($data['rows'] as $row): ?><tr><?php foreach (array_values($row) as $i => $v): ?><td data-label="<?= e($data['heads'][$i] ?? '') ?>" class="<?= is_float($v) || is_int($v) ? 'text-end' : '' ?>"><?= is_float($v) ? money($v) : e($v) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
<?php if ($data['totals']): ?><tfoot><tr class="table-secondary fw-bold"><?php foreach ($data['totals'] as $v): ?><td class="<?= is_numeric($v) ? 'text-end' : '' ?>"><?= is_float($v) ? money($v) : e($v) ?></td><?php endforeach; ?></tr></tfoot><?php endif; ?>
</table></div><?php if (!$data['rows']): ?><div class="p-4 text-center text-muted">No records for these filters.</div><?php endif; ?></div></div>
<p class="small text-muted mt-2"><i class="bi bi-info-circle"></i> <b>Excel</b> downloads a real .xlsx file with the same filters. Every column has a filter arrow in Excel, so you can filter Male / Female, course etc. there as well.</p>
