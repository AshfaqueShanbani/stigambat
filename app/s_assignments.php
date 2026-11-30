<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('student.portal'); $s = my_student(); if (!$s || !$s['batch_id']) { page_start('My Assignments'); echo "<div class='alert alert-info'>You are not in a batch yet.</div>"; page_end(); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $a = q1("SELECT * FROM assignments WHERE id=? AND batch_id=?", [(int)post('aid'), (int)$s['batch_id']]); if (!$a) throw new RuntimeException('Assignment not found.');
        $old = q1("SELECT * FROM submissions WHERE assignment_id=? AND student_id=?", [(int)$a['id'], (int)$s['id']]);
        if ($old && $old['marks'] !== null) throw new RuntimeException('Already graded — cannot change.');
        $f = save_doc('file', 'submissions'); if (!$f && !$old) throw new RuntimeException('Please choose a file.');
        if ($old) ex("UPDATE submissions SET " . ($f ? "file=?," : "") . "note=?, submitted_at=NOW() WHERE id=?", array_merge($f ? [$f] : [], [nul(post('note')), (int)$old['id']]));
        else ex("INSERT INTO submissions (assignment_id,student_id,file,note,submitted_at) VALUES (?,?,?,?,NOW())", [(int)$a['id'], (int)$s['id'], $f, nul(post('note'))]);
        flash('success', 'Submitted.');
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
    redirect('app/s_assignments.php');
}
$list = qa("SELECT a.*, u.full_name trainer, sb.id sub_id, sb.marks, sb.feedback, sb.submitted_at FROM assignments a JOIN users u ON u.id=a.trainer_id LEFT JOIN submissions sb ON sb.assignment_id=a.id AND sb.student_id=? WHERE a.batch_id=? ORDER BY a.id DESC", [(int)$s['id'], (int)$s['batch_id']]);
page_start('My Assignments'); foreach ($list as $a): $late = $a['due_date'] && $a['due_date'] < date('Y-m-d') && !$a['sub_id']; ?>
<div class="card mb-3"><div class="card-body"><div class="d-flex"><h6><?= e($a['title']) ?></h6><span class="ms-auto small text-muted">By <?= e($a['trainer']) ?> · Due <?= dfmt($a['due_date']) ?> <?= $late ? '<span class="badge bg-danger">late</span>' : '' ?></span></div>
<p class="small"><?= nl2br(e($a['description'])) ?></p><?php if ($a['file']): ?><a class="btn btn-sm btn-outline-secondary mb-2" href="download.php?t=assign&id=<?= $a['id'] ?>"><i class="bi bi-paperclip"></i> Download attachment</a><?php endif; ?>
<?php if ($a['marks'] !== null): ?><div class="alert alert-success mb-0"><b>Marks: <?= (float)$a['marks'] ?>/<?= (int)$a['max_marks'] ?></b> <?= e($a['feedback']) ?></div>
<?php else: ?><form method="post" enctype="multipart/form-data" class="row g-2"><?= csrf() ?><input type="hidden" name="aid" value="<?= $a['id'] ?>"><div class="col-md-4"><input type="file" name="file" class="form-control"></div><div class="col-md-5"><input name="note" class="form-control" placeholder="Note to trainer (optional)"></div><div class="col-md-3"><button class="btn btn-teal w-100"><?= $a['sub_id'] ? 'Re-submit' : 'Submit' ?></button></div></form>
<?= $a['sub_id'] ? '<small class="text-success">Submitted ' . dfmt($a['submitted_at'], 'd M H:i') . ' — waiting for marks.</small>' : '' ?><?php endif; ?></div></div>
<?php endforeach; if (!$list) echo "<div class='alert alert-info'>No assignments yet.</div>"; page_end();
