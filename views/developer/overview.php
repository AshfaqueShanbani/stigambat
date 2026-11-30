<?= App\Core\View::render('developer/_nav', ['tabs' => $tabs, 'tab' => $tab]) ?>
<div class="row g-3 mb-3">
<?php foreach ([['Open errors', (int)($err['open'] ?? 0), 'bi-bug-fill', (int)($err['open'] ?? 0) ? 'bg-r' : 'bg-g', '?tab=errors'], ['New errors (24 h)', (int)($err['today'] ?? 0), 'bi-lightning-fill', 'bg-o', '?tab=errors'],
               ['Attacks (24 h)', $sec, 'bi-shield-fill-x', $sec ? 'bg-r' : 'bg-g', 'security.php?days=1'], ['Failed logins (24 h)', (int)$counts['bad_logins'], 'bi-key-fill', 'bg-o', '?tab=accounts'],
               ['Active accounts', (int)$counts['users'], 'bi-people-fill', 'bg-n', '?tab=accounts'], ['Active students', (int)$counts['students'], 'bi-mortarboard-fill', 'bg-t', 'students.php'],
               ['Payments today', (int)$counts['pays_today'], 'bi-cash-coin', 'bg-g', 'payments.php'], ['Database size', $dbMb . ' MB', 'bi-database-fill', 'bg-n', '?tab=system']] as [$l, $v, $ic, $bg, $href]): ?>
<div class="col-6 col-lg-3"><a class="stat text-decoration-none text-reset" href="<?= e($href) ?>"><div class="ic <?= $bg ?>"><i class="bi <?= $ic ?>"></i></div><div><div class="v"><?= e($v) ?></div><div class="l"><?= e($l) ?></div></div></a></div><?php endforeach; ?>
</div>
<div class="row g-3">
 <div class="col-lg-7"><div class="card h-100"><div class="card-header d-flex">Latest open errors <a class="ms-auto small" href="?tab=errors">All errors</a></div><div class="list-group list-group-flush">
 <?php foreach ($recent as $x): ?><a class="list-group-item list-group-item-action" href="?tab=errors&id=<?= (int)$x['id'] ?>"><span class="badge bg-<?= in_array($x['level'], ['exception', 'fatal', 'parse'], true) ? 'danger' : 'warning text-dark' ?>"><?= e($x['level']) ?></span> <code>#<?= e($x['ref']) ?></code> <small class="text-muted"><?= (int)$x['hits'] ?>× · <?= e($x['last_seen']) ?></small><br><small class="text-break"><?= e(mb_strimwidth($x['message'], 0, 140, '…')) ?></small></a><?php endforeach; ?>
 <?php if (!$recent): ?><div class="p-3 text-success"><i class="bi bi-check-circle-fill"></i> No open errors. Everything is running fine.</div><?php endif; ?></div></div></div>
 <div class="col-lg-5"><div class="card h-100"><div class="card-header">Recent activity</div><div class="list-group list-group-flush small">
 <?php foreach ($audit as $a): ?><div class="list-group-item"><b><?= e($a['action']) ?></b> <span class="text-muted">by <?= e($a['username'] ?: 'system') ?> · <?= e($a['created_at']) ?></span><br><span class="text-break"><?= e($a['detail']) ?></span></div><?php endforeach; ?></div></div></div>
</div>
