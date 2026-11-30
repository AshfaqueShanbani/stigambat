<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = need('trainer.portal');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    try {
        if ($do === 'new') {
            if (!in_array((int)post('batch_id'), my_batch_ids())) throw new RuntimeException('Choose one of your batches.'); if (post('title') === '') throw new RuntimeException('Title is required.');
            $f = save_doc('file', 'assignments'); ex("INSERT INTO assignments (batch_id,trainer_id,title,description,file,due_date,max_marks) VALUES (?,?,?,?,?,?,?)", [(int)post('batch_id'), (int)$u['id'], post('title'), nul(post('description')), $f, nul(post('due_date')), max(1, (int)post('max_marks'))]); flash('success', 'Assignment published to the batch.');
        } elseif ($do === 'del') { ex("DELETE FROM assignments WHERE id=? AND trainer_id=?", [(int)post('id'), (int)$u['id']]); flash('success', 'Deleted.');
        } elseif ($do === 'grade') {
            $sb = q1("SELECT sb.*, a.max_marks, a.trainer_id FROM submissions sb JOIN assignments a ON a.id=sb.assignment_id WHERE sb.id=?", [(int)post('sub')]);
            if (!$sb || !own_or_admin((int)$sb['trainer_id'])) throw new RuntimeException('Not allowed.');
            $m = (float)post('marks'); if ($m < 0 || $m > $sb['max_marks']) throw new RuntimeException('Marks must be between 0 and ' . $sb['max_marks']);
            ex("UPDATE submissions SET marks=?, feedback=?, graded_at=NOW() WHERE id=?", [$m, nul(post('feedback')), (int)$sb['id']]); flash('success', 'Marks saved.'); redirect('app/assignments.php?id=' . $sb['assignment_id']);
        }
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
    redirect('app/assignments.php');
}
if ($id = (int)($_GET['id'] ?? 0)) {
    $a = q1("SELECT a.*, b.name batch_name FROM assignments a JOIN batches b ON b.id=a.batch_id WHERE a.id=?", [$id]);
    if (!$a || !own_or_admin((int)$a['trainer_id'])) { flash('danger', 'Not found.'); redirect('app/assignments.php'); }
    $rows = qa("SELECT s.id sid,s.student_no,s.name, sb.* FROM students s LEFT JOIN submissions sb ON sb.student_id=s.id AND sb.assignment_id=? WHERE s.batch_id=? AND s.status='active' ORDER BY s.name", [$id, $a['batch_id']]);
    page_start($a['title']); ?>
<a href="assignments.php" class="btn btn-sm btn-light mb-3">← Assignments</a>
<div class="card"><div class="card-header"><?= e($a['batch_name']) ?> · Due <?= dfmt($a['due_date']) ?> · Max <?= (int)$a['max_marks'] ?> marks</div><div class="card-body"><?php table_open(['Student', 'Submitted', 'File', 'Note', 'Marks / Feedback'], ''); foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?><br><small><?= e($r['student_no']) ?></small></td>
<td><?= $r['submitted_at'] ? dfmt($r['submitted_at'], 'd M H:i') : '<span class="badge bg-secondary">Not yet</span>' ?></td><td><?= !empty($r['file']) ? '<a href="download.php?t=sub&id=' . $r['id'] . '">Download</a>' : '—' ?></td><td><small><?= e($r['note'] ?? '') ?></small></td>
<td><?php if ($r['submitted_at']): ?><form method="post" class="d-flex gap-1"><?= csrf() ?><input type="hidden" name="do" value="grade"><input type="hidden" name="sub" value="<?= $r['id'] ?>"><input type="number" step="0.5" name="marks" class="form-control form-control-sm" style="width:80px" value="<?= e($r['marks']) ?>" required><input name="feedback" class="form-control form-control-sm" placeholder="Feedback" value="<?= e($r['feedback']) ?>"><button class="btn btn-sm btn-teal">Save</button></form><?php endif; ?></td></tr><?php endforeach; table_close(); ?></div></div>
<?php page_end(); exit; }
$list = qa("SELECT a.*, b.name batch_name, (SELECT COUNT(*) FROM submissions WHERE assignment_id=a.id) subs, (SELECT COUNT(*) FROM students WHERE batch_id=a.batch_id AND status='active') total FROM assignments a JOIN batches b ON b.id=a.batch_id WHERE a.trainer_id=? ORDER BY a.id DESC", [(int)$u['id']]);
$mb = array_column(my_batches(), 'name', 'id');
page_start('Assignments'); ?>
<div class="row g-3"><div class="col-lg-8"><div class="card"><div class="card-header">My assignments</div><div class="card-body"><?php table_open(['Title', 'Batch', 'Due', 'Submitted', '']); foreach ($list as $a): ?><tr><td><?= e($a['title']) ?></td><td><?= e($a['batch_name']) ?></td><td><?= dfmt($a['due_date']) ?></td><td><?= $a['subs'] ?>/<?= $a['total'] ?></td><td class="text-nowrap"><a class="btn btn-sm btn-teal" href="?id=<?= $a['id'] ?>">Check</a>
<form method="post" class="d-inline" data-confirm="Delete assignment and all submissions?"><?= csrf() ?><input type="hidden" name="do" value="del"><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="btn btn-sm btn-outline-danger">✕</button></form></td></tr><?php endforeach; table_close(); ?></div></div></div>
<div class="col-lg-4"><div class="card"><div class="card-header">New assignment</div><div class="card-body"><form method="post" enctype="multipart/form-data" class="row g-3"><?= csrf() ?><input type="hidden" name="do" value="new">
<?php f_select('batch_id', 'Batch', $mb, '', 'required', 'col-12'); f_input('title', 'Title', '', 'text', 'required', 'col-12'); f_area('description', 'Instructions', '', 3); f_input('due_date', 'Due date', '', 'date', '', 'col-6'); f_input('max_marks', 'Max marks', 100, 'number', 'min="1"', 'col-6'); f_input('file', 'Attachment (max ' . S('max_doc_mb', 5) . ' MB)', '', 'file', '', 'col-12'); ?><div class="col-12"><button class="btn btn-navy">Publish</button></div></form></div></div></div></div>
<?php page_end();
