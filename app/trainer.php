<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = need('trainer.portal');
$bid = (int)($_GET['batch'] ?? 0);
if ($bid) {
    if (!in_array($bid, my_batch_ids())) { flash('danger', 'This batch is not assigned to you.'); redirect('app/trainer.php'); }
    $b = q1("SELECT b.*, c.name course_name FROM batches b JOIN courses c ON c.id=b.course_id WHERE b.id=?", [$bid]); brand_course((int)$b['course_id']);
    $stu = qa("SELECT s.id,s.student_no,s.name,s.phone,s.email,
        (SELECT COUNT(*) FROM submissions sb JOIN assignments a ON a.id=sb.assignment_id WHERE sb.student_id=s.id AND a.batch_id=s.batch_id) subs,
        (SELECT COUNT(*) FROM assignments WHERE batch_id=s.batch_id) assigns,
        (SELECT ROUND(AVG(score/total*100),1) FROM test_attempts ta JOIN tests t ON t.id=ta.test_id WHERE ta.student_id=s.id AND t.batch_id=s.batch_id AND ta.total>0) avg_test
        FROM students s WHERE s.batch_id=? AND s.status='active' ORDER BY s.name", [$bid]);
    page_start('Batch: ' . $b['name']); ?>
<a href="trainer.php" class="btn btn-sm btn-light mb-3">← My batches</a>
<div class="card"><div class="card-header"><?= e($b['course_name']) ?> — <?= count($stu) ?> students</div><div class="card-body"><?php table_open(['ID', 'Student', 'Phone', 'Assignments done', 'Avg test %']); foreach ($stu as $s): ?><tr><td><?= e($s['student_no']) ?></td><td><?= e($s['name']) ?></td><td><?= e($s['phone']) ?></td><td><?= (int)$s['subs'] ?>/<?= (int)$s['assigns'] ?></td><td><?= $s['avg_test'] !== null ? $s['avg_test'] . '%' : '—' ?></td></tr><?php endforeach; table_close(); ?></div></div>
<?php page_end(); exit; }
$batches = my_batches(); $tr = q1("SELECT * FROM trainers WHERE user_id=?", [(int)$u['id']]);
$cnt = fn($id) => (int)qv("SELECT COUNT(*) FROM students WHERE batch_id=? AND status='active'", [$id]);
$toGrade = (int)qv("SELECT COUNT(*) FROM submissions sb JOIN assignments a ON a.id=sb.assignment_id WHERE a.trainer_id=? AND sb.marks IS NULL", [(int)$u['id']]);
page_start('Trainer Home'); ?>
<div class="row g-3 mb-3"><div class="col-md-4"><div class="stat"><div class="ic bg-n"><i class="bi bi-collection"></i></div><div><div class="v"><?= count($batches) ?></div><div class="l">My batches</div></div></div></div>
<div class="col-md-4"><div class="stat"><div class="ic bg-o"><i class="bi bi-journal-check"></i></div><div><div class="v"><?= $toGrade ?></div><div class="l">Submissions to grade</div></div></div></div>
<?php if ($tr && $tr['pay_type'] === 'percentage'): $e = trainer_earnings(date('Y-m-01'), date('Y-m-d'), (int)$u['id']); ?><div class="col-md-4"><div class="stat"><div class="ic bg-g"><i class="bi bi-wallet2"></i></div><div><div class="v"><?= cur() . ' ' . money(array_sum(array_column($e, 'share'))) ?></div><div class="l">My share this month (<?= (float)$tr['pay_value'] ?>%)</div></div></div></div>
<?php elseif ($tr && $tr['pay_type'] === 'fixed'): ?><div class="col-md-4"><div class="stat"><div class="ic bg-g"><i class="bi bi-wallet2"></i></div><div><div class="v"><?= cur() . ' ' . money($tr['pay_value']) ?></div><div class="l">Monthly salary</div></div></div></div><?php endif; ?></div>
<div class="row g-3"><?php foreach ($batches as $b): ?><div class="col-md-4"><div class="card h-100"><div class="card-body"><h6><?= e($b['name']) ?></h6><div class="text-muted small"><?php if (!empty($b['institute_id'])): ?><span class="badge bg-warning text-dark me-1"><?= e(inst_name((int)$b['institute_id'])) ?></span><?php endif; ?><?= e($b['course_name']) ?><?= $b['subject'] ? ' · ' . e($b['subject']) : '' ?></div>
<div class="my-2"><span class="badge bg-info"><?= $b['mode'] === 'single' ? 'Single trainer' : 'Multi trainers' ?></span> <span class="badge bg-secondary"><?= $cnt($b['id']) ?> students</span></div><a class="btn btn-sm btn-teal" href="?batch=<?= $b['id'] ?>">Students</a></div></div></div><?php endforeach; if (!$batches) echo "<div class='col-12'><div class='alert alert-info'>No batch is assigned to you yet. Ask the admin.</div></div>"; ?></div>
<?php page_end();
