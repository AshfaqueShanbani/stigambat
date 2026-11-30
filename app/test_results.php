<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('trainer.portal');
$id = (int)($_GET['id'] ?? 0); $t = q1("SELECT t.*, b.name batch_name FROM tests t JOIN batches b ON b.id=t.batch_id WHERE t.id=?", [$id]);
if (!$t || !own_or_admin((int)$t['trainer_id'])) { flash('danger', 'Not found.'); redirect('app/tests.php'); }
$rows = qa("SELECT s.student_no, s.name, ta.score, ta.total, ta.submitted_at FROM students s LEFT JOIN test_attempts ta ON ta.student_id=s.id AND ta.test_id=? WHERE s.batch_id=? AND s.status='active' ORDER BY s.name", [$id, $t['batch_id']]);
$out = []; foreach ($rows as $r) { $done = $r['submitted_at'] !== null; $pc = $done && $r['total'] > 0 ? round($r['score'] / $r['total'] * 100, 1) : null;
    $out[] = [$r['student_no'], $r['name'], $done ? (float)$r['score'] : '', $done ? (float)$r['total'] : '', $pc ?? '', $done ? ($pc >= $t['pass_percent'] ? 'Pass' : 'Fail') : 'Not attempted']; }
if (($_GET['export'] ?? '') === 'csv') { require_once __DIR__ . '/../inc/pdf.php'; csv_out('test-' . $id . '.csv', ['Student ID', 'Name', 'Score', 'Total', 'Percentage', 'Result'], $out); }
page_start('Results: ' . $t['title']); ?>
<a href="tests.php" class="btn btn-sm btn-light mb-3">← Tests</a> <a href="?id=<?= $id ?>&export=csv" class="btn btn-sm btn-outline-success mb-3">CSV</a>
<div class="card"><div class="card-header"><?= e($t['batch_name']) ?> · pass mark <?= (int)$t['pass_percent'] ?>%</div><div class="card-body"><?php table_open(['ID', 'Student', 'Score', 'Total', '%', 'Result']); foreach ($out as $r): ?><tr><td><?= e($r[0]) ?></td><td><?= e($r[1]) ?></td><td><?= e($r[2]) ?></td><td><?= e($r[3]) ?></td><td><?= e($r[4]) ?></td><td><?= $r[5] === 'Pass' ? '<span class="badge bg-success">Pass</span>' : ($r[5] === 'Fail' ? '<span class="badge bg-danger">Fail</span>' : '<span class="badge bg-secondary">Not attempted</span>') ?></td></tr><?php endforeach; table_close(); ?></div></div>
<?php page_end();
