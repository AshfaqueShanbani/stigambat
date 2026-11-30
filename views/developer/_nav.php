<?php /** Tab bar for the Developer Console. Vars: $tabs, $tab */ ?>
<?php if (S('maintenance') === '1'): ?><div class="alert alert-warning py-2"><i class="bi bi-cone-striped"></i> <b>Maintenance mode is ON</b> — only Developers can use the system. <a href="?tab=tools">Turn off</a></div><?php endif; ?>
<div class="report-tabs mb-3"><?php foreach ($tabs as $k => [$l, $ic]): ?><a class="btn btn-sm <?= $k === $tab ? 'btn-dev' : 'btn-outline-secondary' ?>" href="?tab=<?= e($k) ?>"><i class="bi <?= e($ic) ?>"></i> <?= e($l) ?></a><?php endforeach; ?>
<a class="btn btn-sm btn-outline-danger" href="security.php"><i class="bi bi-shield-fill-exclamation"></i> Security</a><a class="btn btn-sm btn-outline-secondary" href="logs.php"><i class="bi bi-clock-history"></i> Audit log</a></div>
