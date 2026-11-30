<?php
/** Security Center. Vars from SecurityController::index() */
$labels = ['sqli' => 'SQL injection', 'xss' => 'XSS / script injection', 'traversal' => 'Path traversal / file read', 'cmd' => 'Command injection', 'php' => 'PHP code injection',
           'probe' => 'Probing hidden files (.env, wp-admin …)', 'scanner' => 'Hacking tool / scanner', 'no_agent' => 'No browser (bot)', 'bruteforce' => 'Password guessing',
           'session_hijack' => 'Stolen session cookie', 'csrf' => 'Forged form (CSRF)', 'rate_limit' => 'Too many requests', 'upload' => 'Dangerous upload'];
$sev = fn(int $s) => $s >= 8 ? 'danger' : ($s >= 5 ? 'warning' : 'secondary');
?>
<div class="alert alert-light border small"><i class="bi bi-shield-lock-fill text-success"></i> The firewall checks every request for SQL injection, XSS, path traversal, command / PHP injection, hacking tools, file probing, password guessing and stolen sessions.
Serious attacks from visitors are <b>blocked</b>. An IP that keeps attacking (score ≥ <?= App\Security\Firewall::AUTO_BLOCK_SCORE ?> in <?= App\Security\Firewall::WINDOW_MIN ?> min) is <b>blocked for <?= App\Security\Firewall::AUTO_BLOCK_HOURS ?> hours automatically</b>. Your IP: <code><?= e($myIp) ?></code></div>

<div class="d-flex flex-wrap gap-2 mb-3"><?php foreach ([1 => 'Today', 7 => '7 days', 30 => '30 days', 90 => '90 days'] as $d => $l): ?><a class="btn btn-sm <?= $days === $d ? 'btn-navy' : 'btn-outline-secondary' ?>" href="?days=<?= $d ?>"><?= $l ?></a><?php endforeach; ?>
<a class="btn btn-sm btn-success ms-auto" href="?<?= e(http_build_query(array_filter(['days' => $days, 'type' => $type, 'ip' => $fip, 'export' => 1]))) ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a></div>

<div class="row g-3 mb-3">
<?php foreach ([['Attack events', $stats['n'] ?? 0, 'bi-bug-fill', 'bg-r'], ['Attacker IPs', $stats['ips'] ?? 0, 'bi-globe2', 'bg-o'], ['Requests blocked', $stats['blocked'] ?? 0, 'bi-shield-fill-x', 'bg-n'], ['High severity', $stats['high'] ?? 0, 'bi-exclamation-octagon-fill', 'bg-r']] as [$l, $v, $ic, $bg]): ?>
<div class="col-6 col-lg-3"><div class="stat"><div class="ic <?= $bg ?>"><i class="bi <?= $ic ?>"></i></div><div><div class="v"><?= (int)$v ?></div><div class="l"><?= e($l) ?></div></div></div></div><?php endforeach; ?></div>

<div class="row g-3 mb-3">
 <div class="col-lg-7"><div class="card h-100"><div class="card-header">Top attackers</div><div class="table-responsive"><table class="table table-sm mb-0 align-middle rpt"><thead><tr><th>IP</th><th>Events</th><th>Score</th><th>Attack types</th><th>Last seen</th><th></th></tr></thead><tbody>
 <?php foreach ($top as $t): ?><tr><td data-label="IP"><a href="?ip=<?= e(urlencode($t['ip'])) ?>&days=<?= $days ?>"><code><?= e($t['ip']) ?></code></a><br><small class="text-muted text-break"><?= e(mb_strimwidth((string)$t['ua'], 0, 60, '…')) ?></small></td>
 <td data-label="Events"><?= (int)$t['n'] ?></td><td data-label="Score"><span class="badge bg-<?= $sev(min(10, intdiv((int)$t['score'], 3))) ?>"><?= (int)$t['score'] ?></span></td><td data-label="Types"><small><?= e(str_replace(',', ', ', (string)$t['types'])) ?></small></td><td data-label="Last"><small><?= e($t['last']) ?></small></td>
 <td><form method="post" data-confirm="Block <?= e($t['ip']) ?>?"><?= csrf() ?><input type="hidden" name="do" value="block"><input type="hidden" name="ip" value="<?= e($t['ip']) ?>"><input type="hidden" name="hours" value="0"><input type="hidden" name="reason" value="Blocked from Top attackers"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-slash-circle"></i> Block</button></form></td></tr><?php endforeach; ?>
 <?php if (!$top): ?><tr><td colspan="6" class="text-muted p-3">No attacks recorded in this period. 👍</td></tr><?php endif; ?></tbody></table></div></div></div>
 <div class="col-lg-5"><div class="card mb-3"><div class="card-header">Attack types</div><ul class="list-group list-group-flush"><?php foreach ($byType as $b): ?><a class="list-group-item list-group-item-action d-flex" href="?type=<?= e($b['type']) ?>&days=<?= $days ?>"><span><?= e($labels[$b['type']] ?? $b['type']) ?></span><b class="ms-auto"><?= (int)$b['n'] ?></b></a><?php endforeach; if (!$byType) echo "<li class='list-group-item text-muted'>—</li>"; ?></ul></div>
 <div class="card"><div class="card-header">Block an IP manually</div><div class="card-body"><form method="post" class="row g-2"><?= csrf() ?><input type="hidden" name="do" value="block">
  <div class="col-7"><input name="ip" class="form-control form-control-sm" placeholder="e.g. 45.12.33.9" required></div><div class="col-5"><select name="hours" class="form-select form-select-sm"><option value="24">24 hours</option><option value="168">7 days</option><option value="720">30 days</option><option value="0">Permanent</option></select></div>
  <div class="col-12"><input name="reason" class="form-control form-control-sm" placeholder="Reason (optional)"></div><div class="col-12"><button class="btn btn-sm btn-danger w-100">Block IP</button></div></form></div></div></div>
</div>

<div class="card mb-3"><div class="card-header">Blocked IPs (<?= count($blocked) ?>)</div><div class="table-responsive"><table class="table table-sm mb-0 align-middle rpt"><thead><tr><th>IP</th><th>Reason</th><th>Until</th><th>Blocked hits</th><th>By</th><th></th></tr></thead><tbody>
<?php foreach ($blocked as $b): ?><tr><td data-label="IP"><code><?= e($b['ip']) ?></code></td><td data-label="Reason"><small><?= e($b['reason']) ?></small></td><td data-label="Until"><?= $b['blocked_until'] ? e($b['blocked_until']) : '<span class="badge bg-dark">Permanent</span>' ?></td><td data-label="Hits"><?= (int)$b['hits'] ?></td><td data-label="By"><?= e($b['username'] ?: 'Firewall (auto)') ?></td>
<td><form method="post"><?= csrf() ?><input type="hidden" name="do" value="unblock"><input type="hidden" name="ip" value="<?= e($b['ip']) ?>"><button class="btn btn-sm btn-outline-success">Unblock</button></form></td></tr><?php endforeach; ?>
<?php if (!$blocked): ?><tr><td colspan="6" class="text-muted p-3">No IP is blocked.</td></tr><?php endif; ?></tbody></table></div></div>

<div class="card mb-3"><div class="card-header d-flex flex-wrap gap-2">Attack log — attacker details <?php if ($type || $fip): ?><a class="small ms-2" href="?days=<?= $days ?>">clear filter (<?= e(trim("$type $fip")) ?>)</a><?php endif; ?></div>
<div class="card-body p-0 p-md-3"><div class="table-responsive"><table class="table table-sm align-middle dt rpt"><thead><tr><th>Time</th><th>IP</th><th>Attack</th><th>Sev.</th><th>Action</th><th>Where</th><th>Payload</th><th>Browser / tool</th></tr></thead><tbody>
<?php foreach ($events as $x): ?><tr><td data-label="Time" data-order="<?= e($x['created_at']) ?>"><small><?= e($x['created_at']) ?></small></td><td data-label="IP"><a href="?ip=<?= e(urlencode($x['ip'])) ?>&days=<?= $days ?>"><code><?= e($x['ip']) ?></code></a><?= $x['username'] ? '<br><small>user: ' . e($x['username']) . '</small>' : '' ?></td>
<td data-label="Attack"><?= e($labels[$x['type']] ?? $x['type']) ?></td><td data-label="Severity"><span class="badge bg-<?= $sev((int)$x['severity']) ?>"><?= (int)$x['severity'] ?></span></td>
<td data-label="Action"><?= $x['action'] === 'blocked' ? '<span class="badge bg-danger">blocked</span>' : '<span class="badge bg-secondary">logged</span>' ?></td>
<td data-label="Where"><small><?= e($x['method']) ?> <span class="text-break"><?= e(mb_strimwidth((string)$x['uri'], 0, 70, '…')) ?></span><br><?= e($x['field']) ?></small></td>
<td data-label="Payload"><code class="small text-danger text-break"><?= e(mb_strimwidth((string)$x['payload'], 0, 90, '…')) ?></code></td><td data-label="Browser"><small class="text-muted text-break"><?= e(mb_strimwidth((string)$x['user_agent'], 0, 70, '…')) ?></small></td></tr><?php endforeach; ?>
</tbody></table></div></div></div>

<div class="row g-3">
 <div class="col-lg-6"><div class="card h-100"><div class="card-header">Failed logins (last 24 h)</div><div class="table-responsive"><table class="table table-sm mb-0 rpt"><thead><tr><th>IP</th><th>Username tried</th><th>Tries</th><th>Last</th></tr></thead><tbody>
 <?php foreach ($logins as $l): ?><tr><td data-label="IP"><code><?= e($l['ip']) ?></code></td><td data-label="Username"><?= e($l['username']) ?></td><td data-label="Tries"><?= (int)$l['n'] ?></td><td data-label="Last"><small><?= e($l['last']) ?></small></td></tr><?php endforeach; if (!$logins) echo "<tr><td colspan='4' class='text-muted p-3'>None.</td></tr>"; ?></tbody></table></div></div></div>
 <div class="col-lg-6"><div class="card h-100"><div class="card-header">Trusted IPs (never blocked)</div><div class="card-body"><form method="post"><?= csrf() ?><input type="hidden" name="do" value="trusted">
  <input name="trusted_ips" class="form-control mb-2" value="<?= e(S('trusted_ips')) ?>" placeholder="Office IPs, comma separated"><button class="btn btn-sm btn-navy">Save</button></form>
  <form method="post" class="mt-3" data-confirm="Delete security events older than 90 days?"><?= csrf() ?><input type="hidden" name="do" value="purge"><button class="btn btn-sm btn-outline-secondary">Delete events older than 90 days</button></form></div></div></div>
</div>
