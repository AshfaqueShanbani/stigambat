<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('student.portal'); $s = my_student();
page_start('My Dashboard');
if (!$s) { echo "<div class='alert alert-warning'>Your account is not linked to a student record. Please contact the office.</div>"; page_end(); exit; }
$f = fin((int)$s['id']); $b = $s['batch_id'] ? q1("SELECT b.name, c.name course FROM batches b JOIN courses c ON c.id=b.course_id WHERE b.id=?", [(int)$s['batch_id']]) : null;
$assign = $s['batch_id'] ? qa("SELECT a.*, sb.id sub_id, sb.marks FROM assignments a LEFT JOIN submissions sb ON sb.assignment_id=a.id AND sb.student_id=? WHERE a.batch_id=? AND sb.id IS NULL ORDER BY a.due_date LIMIT 5", [(int)$s['id'], (int)$s['batch_id']]) : [];
$tests = $s['batch_id'] ? qa("SELECT t.* FROM tests t LEFT JOIN test_attempts ta ON ta.test_id=t.id AND ta.student_id=? WHERE t.batch_id=? AND t.status='published' AND ta.id IS NULL AND (t.available_to IS NULL OR t.available_to>NOW()) LIMIT 5", [(int)$s['id'], (int)$s['batch_id']]) : [];
$ann = qa("SELECT * FROM announcements ORDER BY id DESC LIMIT 3");
?>
<?php if ($f['overdue'] > 0): ?><div class="alert alert-danger"><b>Fee overdue:</b> <?= cur() . ' ' . money($f['overdue']) ?> is overdue. Please pay at the fee counter.</div>
<?php elseif ($f['next_due'] && $f['next_due'] <= date('Y-m-d', strtotime('+7 days'))): ?><div class="alert alert-warning"><b>Reminder:</b> your next installment is due on <?= dfmt($f['next_due']) ?>.</div><?php endif; ?>
<div class="row g-3 mb-3"><div class="col-md-4"><div class="stat"><div class="ic bg-n"><i class="bi bi-mortarboard"></i></div><div><div class="v fs-6"><?= e($s['name']) ?></div><div class="l"><?= e($s['student_no']) ?> · <?= e($b['course'] ?? '') ?> <?= e($b['name'] ?? '') ?></div></div></div></div>
<div class="col-md-4"><div class="stat"><div class="ic bg-g"><i class="bi bi-cash-coin"></i></div><div><div class="v"><?= money($f['paid']) ?></div><div class="l">Paid (<?= cur() ?>)</div></div></div></div><div class="col-md-4"><div class="stat"><div class="ic bg-r"><i class="bi bi-hourglass-split"></i></div><div><div class="v"><?= money($f['remaining']) ?></div><div class="l">Remaining (<?= cur() ?>)</div></div></div></div></div>
<div class="row g-3"><div class="col-md-6"><div class="card"><div class="card-header">Assignments to do</div><div class="list-group list-group-flush"><?php foreach ($assign as $a): ?><a href="s_assignments.php" class="list-group-item list-group-item-action"><?= e($a['title']) ?><small class="float-end text-muted">Due <?= dfmt($a['due_date']) ?></small></a><?php endforeach; if (!$assign) echo "<div class='p-3 text-muted'>All done 🎉</div>"; ?></div></div></div>
<div class="col-md-6"><div class="card"><div class="card-header">Mock tests available</div><div class="list-group list-group-flush"><?php foreach ($tests as $t): ?><a href="s_tests.php" class="list-group-item list-group-item-action"><?= e($t['title']) ?><small class="float-end text-muted"><?= (int)$t['duration_min'] ?> min</small></a><?php endforeach; if (!$tests) echo "<div class='p-3 text-muted'>No test right now.</div>"; ?></div></div></div>
<?php foreach ($ann as $n): ?><div class="col-12"><div class="alert alert-info mb-0"><b><?= e($n['title']) ?></b> — <?= e($n['body']) ?></div></div><?php endforeach; ?></div>
<?php page_end();
