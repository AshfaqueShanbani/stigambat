<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('student.portal'); $s = my_student(); $id = (int)($_GET['id'] ?? post('id'));
$t = $s ? q1("SELECT * FROM tests WHERE id=? AND batch_id=? AND status='published'", [$id, (int)$s['batch_id']]) : null;   // only students of the test's batch
if (!$t) { flash('danger', 'Test not available.'); redirect('app/s_tests.php'); }
$now = date('Y-m-d H:i:s'); if (($t['available_from'] && $t['available_from'] > $now) || ($t['available_to'] && $t['available_to'] < $now)) { flash('danger', 'Test is not open now.'); redirect('app/s_tests.php'); }
$att = q1("SELECT * FROM test_attempts WHERE test_id=? AND student_id=?", [$id, (int)$s['id']]);
if ($att && $att['submitted_at']) redirect('app/s_tests.php');
if (!$att) { ex("INSERT INTO test_attempts (test_id,student_id,started_at) VALUES (?,?,NOW())", [$id, (int)$s['id']]); $att = q1("SELECT * FROM test_attempts WHERE test_id=? AND student_id=?", [$id, (int)$s['id']]); }
$qs = qa("SELECT * FROM test_questions WHERE test_id=? ORDER BY id", [$id]);
$deadline = strtotime($att['started_at']) + $t['duration_min'] * 60;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ans = $_POST['a'] ?? []; $score = 0; $total = array_sum(array_column($qs, 'marks'));
    if (time() <= $deadline + 60) foreach ($qs as $q) if (strtoupper($ans[$q['id']] ?? '') === $q['correct']) $score += $q['marks'];
    ex("UPDATE test_attempts SET submitted_at=NOW(), score=?, total=?, answers=? WHERE id=?", [(float)$score, (float)$total, json_encode($ans), (int)$att['id']]);
    flash(time() <= $deadline + 60 ? 'success' : 'warning', time() <= $deadline + 60 ? 'Test submitted.' : 'Time was over — answers were not counted.'); redirect('app/s_tests.php');
}
page_start($t['title']); ?>
<div class="alert alert-warning d-flex"><span><?= e($t['description']) ?: 'Answer all questions.' ?></span><b class="ms-auto">Time left: <span id="tm"></span></b></div>
<form method="post" id="tf"><?= csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><?php foreach ($qs as $i => $q): ?><div class="card mb-3"><div class="card-body qopt"><b>Q<?= $i + 1 ?>. <?= e($q['question']) ?></b> <small class="text-muted">(<?= (int)$q['marks'] ?>)</small><div class="mt-2">
<?php foreach (['A', 'B', 'C', 'D'] as $L): $o = $q['opt_' . strtolower($L)]; if ($o): ?><label><input type="radio" name="a[<?= $q['id'] ?>]" value="<?= $L ?>"> <span><?= $L ?>) <?= e($o) ?></span></label><?php endif; endforeach; ?></div></div></div><?php endforeach; ?>
<button class="btn btn-navy btn-lg">Submit test</button></form>
<?php page_end("<script>var left=" . max(0, $deadline - time()) . ";var el=document.getElementById('tm');function tick(){var m=Math.floor(left/60),s=left%60;el.textContent=m+':'+(s<10?'0':'')+s;if(left<=0){document.getElementById('tf').submit();return}left--;setTimeout(tick,1000)}tick();</script>");
