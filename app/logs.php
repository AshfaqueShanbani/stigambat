<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('logs.view'); $t = $_GET['t'] ?? 'audit';
page_start('Logs'); ?>
<div class="btn-group mb-3"><a class="btn btn-<?= $t === 'audit' ? 'navy' : 'outline-secondary' ?>" href="?t=audit">Activity log</a><a class="btn btn-<?= $t === 'mail' ? 'navy' : 'outline-secondary' ?>" href="?t=mail">Email log</a></div>
<div class="card"><div class="card-body"><?php if ($t === 'mail'): table_open(['Time', 'To', 'Subject', 'Status', 'Error']); foreach (qa("SELECT * FROM email_log ORDER BY id DESC LIMIT 500") as $x): ?><tr><td><?= e($x['created_at']) ?></td><td><?= e($x['to_email']) ?></td><td><?= e($x['subject']) ?></td><td><?= $x['status'] === 'sent' ? '<span class="badge bg-success">sent</span>' : '<span class="badge bg-danger">failed</span>' ?></td><td><small><?= e($x['error']) ?></small></td></tr><?php endforeach; table_close();
else: table_open(['Time', 'User', 'Action', 'Detail', 'IP']); foreach (qa("SELECT a.*, u.username FROM audit_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 500") as $x): ?><tr><td><?= e($x['created_at']) ?></td><td><?= e($x['username']) ?></td><td><?= e($x['action']) ?></td><td><?= e($x['detail']) ?></td><td><?= e($x['ip']) ?></td></tr><?php endforeach; table_close(); endif; ?></div></div>
<?php page_end();
