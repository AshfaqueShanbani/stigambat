<?= App\Core\View::render('developer/_nav', ['tabs' => $tabs, 'tab' => $tab]) ?>
<?php $lv = fn($l) => in_array($l, ['exception', 'fatal', 'parse'], true) ? 'danger' : ($l === 'warning' ? 'warning text-dark' : 'secondary'); ?>
<?php if ($one): ?>
<a href="?tab=errors" class="btn btn-sm btn-light mb-2">← All errors</a>
<div class="card mb-3"><div class="card-header d-flex flex-wrap gap-2 align-items-center"><span class="badge bg-<?= $lv($one['level']) ?>"><?= e($one['level']) ?></span> <code>#<?= e($one['ref']) ?></code>
 <?= $one['resolved'] ? '<span class="badge bg-success">fixed</span>' : '<span class="badge bg-danger">open</span>' ?><span class="ms-auto small text-muted"><?= (int)$one['hits'] ?> times · first <?= e($one['first_seen']) ?> · last <?= e($one['last_seen']) ?></span></div>
<div class="card-body"><h6 class="text-break"><?= e($one['message']) ?></h6>
 <table class="table table-sm small mb-3"><tr><th style="width:140px">File : line</th><td><code><?= e($one['file']) ?>:<?= (int)$one['line'] ?></code></td></tr><tr><th>Last page</th><td class="text-break"><?= e($one['method']) ?> <?= e($one['url']) ?></td></tr>
 <tr><th>Last user</th><td><?= e($one['username'] ?: 'visitor (not logged in)') ?> · IP <code><?= e($one['ip']) ?></code></td></tr><tr><th>Browser</th><td class="text-break"><small><?= e($one['user_agent']) ?></small></td></tr><?php if ($one['note']): ?><tr><th>Note</th><td><?= e($one['note']) ?></td></tr><?php endif; ?></table>
 <?php if ($one['trace']): ?><b class="small">Stack trace</b><pre class="dev-pre"><?= e($one['trace']) ?></pre><?php endif; ?>
 <div class="d-flex flex-wrap gap-2"><?php if (!$one['resolved']): ?><form method="post" class="d-flex gap-2 flex-grow-1"><?= csrf() ?><input type="hidden" name="do" value="err_fix"><input type="hidden" name="id" value="<?= (int)$one['id'] ?>"><input name="note" class="form-control form-control-sm" placeholder="What was fixed? (optional)"><button class="btn btn-sm btn-success text-nowrap"><i class="bi bi-check2"></i> Mark fixed</button></form>
 <?php else: ?><form method="post"><?= csrf() ?><input type="hidden" name="do" value="err_open"><input type="hidden" name="id" value="<?= (int)$one['id'] ?>"><button class="btn btn-sm btn-outline-warning">Re-open</button></form><?php endif; ?>
 <form method="post" data-confirm="Delete this error?"><?= csrf() ?><input type="hidden" name="do" value="err_del"><input type="hidden" name="id" value="<?= (int)$one['id'] ?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form></div>
</div></div>
<?php endif; ?>
<div class="card mb-3 filter-card"><div class="card-body py-2"><form class="row g-2 align-items-end"><input type="hidden" name="tab" value="errors">
 <div class="col-6 col-md-2"><label class="form-label small mb-1">Status</label><select name="state" class="form-select form-select-sm"><?php foreach (['open' => 'Open', 'fixed' => 'Fixed', 'all' => 'All'] as $k => $l): ?><option value="<?= $k ?>" <?= $state === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
 <div class="col-6 col-md-2"><label class="form-label small mb-1">Level</label><select name="level" class="form-select form-select-sm"><option value="">All</option><?php foreach (['exception', 'fatal', 'warning', 'notice', 'deprecated'] as $l): ?><option <?= $level === $l ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
 <div class="col-12 col-md-4"><label class="form-label small mb-1">Search (reference #, message, file, page)</label><input name="q" value="<?= e($q) ?>" class="form-control form-control-sm" placeholder="e.g. 3FA9C21B"></div>
 <div class="col-12 col-md-auto d-flex gap-2"><button class="btn btn-sm btn-navy">Show</button><a class="btn btn-sm btn-success" href="?<?= e(http_build_query(['tab' => 'errors', 'state' => $state, 'level' => $level, 'q' => $q, 'export' => 1])) ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a></div>
 <div class="col-12 col-md-auto ms-md-auto d-flex gap-2"><button form="ftest" class="btn btn-sm btn-outline-secondary">Log a test error</button><button form="fclear" class="btn btn-sm btn-outline-danger">Delete fixed</button></div>
</form><form method="post" id="ftest"><?= csrf() ?><input type="hidden" name="do" value="err_test"></form><form method="post" id="fclear" data-confirm="Delete all fixed errors?"><?= csrf() ?><input type="hidden" name="do" value="err_clear"></form></div></div>

<div class="card mb-3"><div class="card-header">Errors (<?= count($rows) ?>) <small class="text-muted">— same error on the same line is grouped; users only saw "Something went wrong #ref"</small></div>
<div class="card-body p-0 p-md-3"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 rpt"><thead><tr><th>Ref</th><th>Level</th><th>Error</th><th>Where</th><th>Times</th><th>Last seen</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $x): ?><tr class="<?= $x['resolved'] ? 'text-muted' : '' ?>"><td data-label="Ref"><a href="?tab=errors&id=<?= (int)$x['id'] ?>"><code>#<?= e($x['ref']) ?></code></a></td><td data-label="Level"><span class="badge bg-<?= $lv($x['level']) ?>"><?= e($x['level']) ?></span></td>
<td data-label="Error"><a class="text-reset text-break" href="?tab=errors&id=<?= (int)$x['id'] ?>"><?= e(mb_strimwidth($x['message'], 0, 120, '…')) ?></a><br><small class="text-muted text-break"><?= e(mb_strimwidth((string)$x['url'], 0, 70, '…')) ?></small></td>
<td data-label="Where"><small><code><?= e(basename((string)$x['file'])) ?>:<?= (int)$x['line'] ?></code></small></td><td data-label="Times"><b><?= (int)$x['hits'] ?></b></td><td data-label="Last seen"><small><?= e($x['last_seen']) ?></small></td>
<td data-label="Status"><?= $x['resolved'] ? '<span class="badge bg-success">fixed</span>' : '<span class="badge bg-danger">open</span>' ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php if (!$rows): ?><div class="p-4 text-center text-success"><i class="bi bi-check-circle-fill"></i> No errors here.</div><?php endif; ?></div></div>

<?php if ($fileLog !== ''): ?><div class="card"><div class="card-header d-flex">File log <small class="text-muted ms-2">(errors that happened while the database was not reachable)</small>
<form method="post" class="ms-auto" data-confirm="Empty the file log?"><?= csrf() ?><input type="hidden" name="do" value="err_file_clear"><button class="btn btn-sm btn-outline-secondary">Empty</button></form></div><div class="card-body"><pre class="dev-pre"><?= e($fileLog) ?></pre></div></div><?php endif; ?>
