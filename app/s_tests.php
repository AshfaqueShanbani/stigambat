<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('student.portal'); $s = my_student(); page_start('My Mock Tests');
if (!$s || !$s['batch_id']) { echo "<div class='alert alert-info'>You are not in a batch yet.</div>"; page_end(); exit; }
$list = qa("SELECT t.*, u.full_name trainer, ta.id att, ta.submitted_at, ta.score, ta.total, (SELECT COUNT(*) FROM test_questions WHERE test_id=t.id) nq FROM tests t JOIN users u ON u.id=t.trainer_id LEFT JOIN test_attempts ta ON ta.test_id=t.id AND ta.student_id=? WHERE t.batch_id=? AND t.status='published' ORDER BY t.id DESC", [(int)$s['id'], (int)$s['batch_id']]);
?><div class="row g-3"><?php foreach ($list as $t): $now = date('Y-m-d H:i:s'); $open = (!$t['available_from'] || $t['available_from'] <= $now) && (!$t['available_to'] || $t['available_to'] >= $now); ?>
<div class="col-md-6"><div class="card h-100"><div class="card-body"><h6><?= e($t['title']) ?></h6><div class="small text-muted mb-2">By <?= e($t['trainer']) ?> · <?= (int)$t['nq'] ?> questions · <?= (int)$t['duration_min'] ?> min · pass <?= (int)$t['pass_percent'] ?>%</div>
<?php if ($t['submitted_at']): $pc = $t['total'] > 0 ? round($t['score'] / $t['total'] * 100, 1) : 0; ?><?php if ($t['show_result']): ?><div class="alert alert-<?= $pc >= $t['pass_percent'] ? 'success' : 'danger' ?> mb-0">Score <b><?= (float)$t['score'] ?>/<?= (float)$t['total'] ?></b> (<?= $pc ?>%) — <?= $pc >= $t['pass_percent'] ? 'Pass' : 'Fail' ?></div><?php else: ?><div class="alert alert-info mb-0">Submitted. Your trainer will share the result.</div><?php endif; ?>
<?php elseif ($open): ?><a class="btn btn-teal" href="s_test_take.php?id=<?= $t['id'] ?>" onclick="return confirm('Start now? The timer begins immediately and you can attempt only once.')"><?= $t['att'] ? 'Continue' : 'Start test' ?></a>
<?php else: ?><span class="badge bg-secondary">Not open now</span> <small><?= $t['available_from'] ? 'Opens ' . dfmt($t['available_from'], 'd M H:i') : '' ?></small><?php endif; ?></div></div></div><?php endforeach; if (!$list) echo "<div class='col-12'><div class='alert alert-info'>No mock tests yet.</div></div>"; ?></div>
<?php page_end();
