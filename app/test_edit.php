<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = need('trainer.portal');
$id = (int)($_GET['id'] ?? 0); $t = q1("SELECT * FROM tests WHERE id=?", [$id]);
if (!$t || !own_or_admin((int)$t['trainer_id'])) { flash('danger', 'Test not found.'); redirect('app/tests.php'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    if ($do === 'q') {
        $c = strtoupper(post('correct')); $opts = [post('opt_a'), post('opt_b'), nul(post('opt_c')), nul(post('opt_d'))];
        if (post('question') === '' || !$opts[0] || !$opts[1] || !in_array($c, ['A', 'B', 'C', 'D']) || ($c === 'C' && !$opts[2]) || ($c === 'D' && !$opts[3])) flash('danger', 'Enter question, at least options A and B, and a valid correct answer.');
        else { ex("INSERT INTO test_questions (test_id,question,opt_a,opt_b,opt_c,opt_d,correct,marks) VALUES (?,?,?,?,?,?,?,?)", [$id, post('question'), $opts[0], $opts[1], $opts[2], $opts[3], $c, max(1, (int)post('marks'))]); flash('success', 'Question added.'); }
    } elseif ($do === 'qdel') { ex("DELETE FROM test_questions WHERE id=? AND test_id=?", [(int)post('qid'), $id]);
    } elseif ($do === 'publish') {
        if ($t['status'] === 'draft' && !qv("SELECT 1 FROM test_questions WHERE test_id=?", [$id])) flash('danger', 'Add at least one question first.');
        else { ex("UPDATE tests SET status=IF(status='draft','published','draft') WHERE id=?", [$id]); flash('success', 'Status changed.'); }
    }
    redirect('app/test_edit.php?id=' . $id);
}
$qs = qa("SELECT * FROM test_questions WHERE test_id=? ORDER BY id", [$id]); $total = array_sum(array_column($qs, 'marks'));
page_start('Test: ' . $t['title']); ?>
<a href="tests.php" class="btn btn-sm btn-light mb-3">← Tests</a>
<div class="d-flex gap-2 align-items-center mb-3"><?= badge_status($t['status']) ?> <span><?= count($qs) ?> questions · <?= $total ?> marks</span><form method="post" class="ms-auto"><?= csrf() ?><input type="hidden" name="do" value="publish"><button class="btn btn-<?= $t['status'] === 'draft' ? 'teal' : 'outline-secondary' ?>"><?= $t['status'] === 'draft' ? 'Publish to students' : 'Unpublish (hide)' ?></button></form></div>
<div class="row g-3"><div class="col-lg-7"><?php foreach ($qs as $i => $q): ?><div class="card mb-2"><div class="card-body"><div class="d-flex"><b>Q<?= $i + 1 ?>. <?= e($q['question']) ?></b><span class="ms-auto small text-muted"><?= (int)$q['marks'] ?> mark(s)</span>
<form method="post" class="ms-2" data-confirm="Delete question?"><?= csrf() ?><input type="hidden" name="do" value="qdel"><input type="hidden" name="qid" value="<?= $q['id'] ?>"><button class="btn btn-sm text-danger p-0">✕</button></form></div>
<?php foreach (['A', 'B', 'C', 'D'] as $L): $o = $q['opt_' . strtolower($L)]; if ($o) echo "<div class='small " . ($q['correct'] === $L ? 'text-success fw-bold' : '') . "'>$L) " . e($o) . ($q['correct'] === $L ? ' ✓' : '') . "</div>"; endforeach; ?></div></div><?php endforeach; ?></div>
<div class="col-lg-5"><div class="card"><div class="card-header">Add question</div><div class="card-body"><form method="post" class="row g-2"><?= csrf() ?><input type="hidden" name="do" value="q"><?php f_area('question', 'Question', '', 2);
foreach (['a' => 'A', 'b' => 'B', 'c' => 'C (optional)', 'd' => 'D (optional)'] as $k => $l) f_input('opt_' . $k, 'Option ' . $l, '', 'text', $k < 'c' ? 'required' : '', 'col-12');
f_select('correct', 'Correct answer', ['A' => 'A', 'B' => 'B', 'C' => 'C', 'D' => 'D'], '', 'required', 'col-6', null); f_input('marks', 'Marks', 1, 'number', 'min="1"', 'col-6'); ?><div class="col-12"><button class="btn btn-navy">Add question</button></div></form></div></div></div></div>
<?php page_end();
