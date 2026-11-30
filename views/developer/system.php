<?= App\Core\View::render('developer/_nav', ['tabs' => $tabs, 'tab' => $tab]) ?>
<div class="row g-3 mb-3">
 <div class="col-lg-6"><div class="card h-100"><div class="card-header">Server</div><table class="table table-sm mb-0 small rpt"><?php foreach ($info as $k => $v): ?><tr><th data-label="" style="width:40%"><?= e($k) ?></th><td><?= e($v) ?></td></tr><?php endforeach; ?></table></div></div>
 <div class="col-lg-6"><div class="card mb-3"><div class="card-header">PHP extensions</div><div class="card-body d-flex flex-wrap gap-2"><?php foreach ($ext as [$n, $on]): ?><span class="badge <?= $on ? 'bg-success' : 'bg-secondary' ?>"><i class="bi bi-<?= $on ? 'check' : 'x' ?>"></i> <?= e($n) ?></span><?php endforeach; ?></div></div>
 <div class="card"><div class="card-header">Folders (must be writable)</div><div class="card-body d-flex flex-wrap gap-2"><?php foreach ($dirs as $d => $ok): ?><span class="badge <?= $ok ? 'bg-success' : 'bg-danger' ?>"><?= e($d) ?>: <?= $ok ? 'OK' : 'NOT writable' ?></span><?php endforeach; ?></div></div></div>
</div>
<div class="row g-3">
 <div class="col-lg-5"><div class="card"><div class="card-header">Database tables</div><div class="table-responsive" style="max-height:520px"><table class="table table-sm mb-0 small"><thead><tr><th>Table</th><th class="text-end">Rows (approx.)</th><th class="text-end">Size</th></tr></thead><tbody>
 <?php foreach ($tables as $t): ?><tr><td><code><?= e($t['t']) ?></code></td><td class="text-end"><?= number_format((int)$t['n']) ?></td><td class="text-end"><?= number_format((int)$t['kb']) ?> KB</td></tr><?php endforeach; ?></tbody></table></div></div></div>
 <div class="col-lg-7"><div class="card"><div class="card-header">All settings (raw)</div><div class="card-body">
 <form method="post" class="row g-2 mb-3"><?= csrf() ?><input type="hidden" name="do" value="setting"><div class="col-md-4"><input name="k" class="form-control form-control-sm" placeholder="setting name" list="setkeys" required pattern="[a-z0-9_]{2,60}"></div>
 <div class="col-md-6"><input name="v" class="form-control form-control-sm" placeholder="value"></div><div class="col-md-2"><button class="btn btn-sm btn-dev w-100">Set</button></div>
 <datalist id="setkeys"><?php foreach ($settings as $s): ?><option value="<?= e($s['k']) ?>"><?php endforeach; ?></datalist><div class="col-12 small text-muted">Careful — this writes directly. Passwords / keys are hidden and kept.</div></form>
 <div class="table-responsive" style="max-height:420px"><table class="table table-sm small mb-0"><?php foreach ($settings as $s): ?><tr><td style="width:35%"><code><?= e($s['k']) ?></code></td><td class="text-break"><?= e(mb_strimwidth((string)$s['v'], 0, 160, '…')) ?></td></tr><?php endforeach; ?></table></div></div></div></div>
</div>
