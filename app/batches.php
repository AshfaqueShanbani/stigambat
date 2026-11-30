<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('batches.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do'); $id = (int)post('id');
    try {
        if ($do === 'save') {
            if (post('name') === '' || !(int)post('course_id')) throw new RuntimeException('Batch name and course are required.');
            $v = [(int)post('course_id'), (int)post('shift_id') ?: null, post('name'), nul(post('start_date')), nul(post('end_date')), post('mode') === 'multi' ? 'multi' : 'single', max(1, (int)post('capacity')), in_array(post('status'), ['open', 'running', 'closed']) ? post('status') : 'open'];
            if ($id) ex("UPDATE batches SET course_id=?,shift_id=?,name=?,start_date=?,end_date=?,mode=?,capacity=?,status=? WHERE id=?", array_merge($v, [$id]));
            else { $id = (int)ex("INSERT INTO batches (course_id,shift_id,name,start_date,end_date,mode,capacity,status) VALUES (?,?,?,?,?,?,?,?)", $v); }
            if (post('mode') !== 'multi' && (int)qv("SELECT COUNT(*) FROM batch_trainers WHERE batch_id=?", [$id]) > 1) flash('warning', 'Batch is now Single-trainer but has several trainers assigned — remove extra trainers in the batch page.');
            flash('success', 'Batch saved.'); audit('batch_save', post('name'));
        } elseif ($do === 'del') {
            if (qv("SELECT 1 FROM students WHERE batch_id=?", [$id])) throw new RuntimeException('Batch has students. Move them first.');
            ex("DELETE FROM batches WHERE id=?", [$id]); flash('success', 'Batch deleted.');
        } elseif ($do === 't_add') {
            $b = q1("SELECT * FROM batches WHERE id=?", [$id]); $tid = (int)post('trainer_id');
            if (!$b || !$tid) throw new RuntimeException('Select a trainer.');
            if ($b['mode'] === 'single' && qv("SELECT 1 FROM batch_trainers WHERE batch_id=?", [$id])) throw new RuntimeException('This is a Single-trainer batch and already has a trainer. Change mode to Multi-trainer to add more.');
            $sp = $b['mode'] === 'single' ? '' : post('subject');
            if ($b['mode'] === 'multi' && $sp === '') throw new RuntimeException('Enter the subject this trainer teaches.');
            $sh = post('share_percent') === '' ? null : min(100, max(0, (float)post('share_percent')));
            ex("INSERT INTO batch_trainers (batch_id,trainer_id,subject,share_percent) VALUES (?,?,?,?)", [$id, $tid, $sp, $sh]); flash('success', 'Trainer assigned.');
        } elseif ($do === 't_del') { ex("DELETE FROM batch_trainers WHERE id=?", [(int)post('bt')]); flash('success', 'Trainer removed.');
        } elseif ($do === 's_add') {
            $b = q1("SELECT * FROM batches WHERE id=?", [$id]); $sid = (int)post('student_id');
            if ($b && $sid) { ex("UPDATE students SET batch_id=? WHERE id=?", [$id, $sid]); flash('success', 'Student added to batch.'); }
        } elseif ($do === 's_del') { ex("UPDATE students SET batch_id=NULL WHERE id=? AND batch_id=?", [(int)post('student_id'), $id]); flash('success', 'Student removed from batch.'); }
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
    redirect('app/batches.php' . (in_array($do, ['t_add', 't_del', 's_add', 's_del']) ? '?id=' . $id : ''));
}
$courses = array_column(qa("SELECT id,name FROM courses WHERE status='active' ORDER BY name"), 'name', 'id');
$shifts = array_column(qa("SELECT id,name FROM shifts"), 'name', 'id');
if (isset($_GET['id']) && ($b = q1("SELECT b.*, c.name course_name FROM batches b JOIN courses c ON c.id=b.course_id WHERE b.id=?", [(int)$_GET['id']]))) {
    $bt = qa("SELECT bt.*, u.full_name, t.pay_type, t.pay_value FROM batch_trainers bt JOIN users u ON u.id=bt.trainer_id JOIN trainers t ON t.user_id=bt.trainer_id WHERE bt.batch_id=?", [$b['id']]);
    $trainers = array_column(qa("SELECT u.id,u.full_name FROM users u JOIN trainers t ON t.user_id=u.id WHERE u.status='active' ORDER BY u.full_name"), 'full_name', 'id');
    $stu = qa("SELECT id,student_no,name,phone,status FROM students WHERE batch_id=? ORDER BY name", [$b['id']]);
    $free = qa("SELECT id,student_no,name FROM students WHERE course_id=? AND (batch_id IS NULL OR batch_id<>?) AND status='active' ORDER BY name", [$b['course_id'], $b['id']]);
    page_start('Batch: ' . $b['name']); ?>
<a href="batches.php" class="btn btn-sm btn-light mb-3">← All batches</a>
<div class="row g-3"><div class="col-lg-5"><div class="card"><div class="card-header">Trainers — <?= $b['mode'] === 'single' ? 'Single trainer batch' : 'Multi-trainer batch' ?></div><div class="card-body">
<?php table_open(['Trainer', 'Subject', 'Share %', ''], ''); foreach ($bt as $x): ?><tr><td><?= e($x['full_name']) ?></td><td><?= e($x['subject'] ?: '—') ?></td>
<td><?= $x['share_percent'] !== null ? (float)$x['share_percent'] . '%' : ($x['pay_type'] === 'percentage' ? (float)$x['pay_value'] . '% (default)' : ($x['pay_type'] === 'fixed' ? 'Fixed salary' : '—')) ?></td>
<td><form method="post" data-confirm="Remove trainer?"><?= csrf() ?><input type="hidden" name="do" value="t_del"><input type="hidden" name="id" value="<?= $b['id'] ?>"><input type="hidden" name="bt" value="<?= $x['id'] ?>"><button class="btn btn-sm btn-outline-danger">✕</button></form></td></tr><?php endforeach; table_close(); ?>
<?php if ($b['mode'] === 'multi' || !$bt): ?><form method="post" class="row g-2 mt-1"><?= csrf() ?><input type="hidden" name="do" value="t_add"><input type="hidden" name="id" value="<?= $b['id'] ?>">
<?php f_select('trainer_id', 'Add trainer', $trainers, '', 'required', 'col-12'); if ($b['mode'] === 'multi') f_input('subject', 'Subject', '', 'text', 'required', 'col-7'); f_input('share_percent', 'Fee share % (optional)', '', 'number', 'step="0.01" min="0" max="100" placeholder="trainer default"', $b['mode'] === 'multi' ? 'col-5' : 'col-12'); ?>
<div class="col-12"><button class="btn btn-teal">Assign trainer</button></div></form><?php endif; ?>
<p class="small text-muted mt-2 mb-0">Percentage trainers earn their % of fees collected from this batch's students (see Reports → Trainer earnings). A share % entered here overrides the trainer's default.</p></div></div></div>
<div class="col-lg-7"><div class="card"><div class="card-header">Students (<?= count($stu) ?>/<?= (int)$b['capacity'] ?>)</div><div class="card-body">
<form method="post" class="d-flex gap-2 mb-3"><?= csrf() ?><input type="hidden" name="do" value="s_add"><input type="hidden" name="id" value="<?= $b['id'] ?>"><select name="student_id" class="form-select" required><option value="">Add existing student of this course…</option><?php foreach ($free as $f): ?><option value="<?= $f['id'] ?>"><?= e($f['name'] . ' (' . $f['student_no'] . ')') ?></option><?php endforeach; ?></select><button class="btn btn-teal">Add</button></form>
<?php table_open(['ID', 'Name', 'Phone', ''], ''); foreach ($stu as $x): ?><tr><td><?= e($x['student_no']) ?></td><td><a href="student_view.php?id=<?= $x['id'] ?>"><?= e($x['name']) ?></a></td><td><?= e($x['phone']) ?></td>
<td><form method="post"><?= csrf() ?><input type="hidden" name="do" value="s_del"><input type="hidden" name="id" value="<?= $b['id'] ?>"><input type="hidden" name="student_id" value="<?= $x['id'] ?>"><button class="btn btn-sm btn-outline-secondary">Remove</button></form></td></tr><?php endforeach; table_close(); ?></div></div></div></div>
<?php page_end(); exit; }
$batches = qa("SELECT b.*, c.name course_name, sh.name shift_name, (SELECT COUNT(*) FROM students WHERE batch_id=b.id AND status='active') n,
   (SELECT GROUP_CONCAT(u.full_name SEPARATOR ', ') FROM batch_trainers bt JOIN users u ON u.id=bt.trainer_id WHERE bt.batch_id=b.id) trainers
   FROM batches b JOIN courses c ON c.id=b.course_id LEFT JOIN shifts sh ON sh.id=b.shift_id ORDER BY FIELD(b.status,'running','open','closed'), b.start_date DESC");
$e = isset($_GET['edit']) ? (q1("SELECT * FROM batches WHERE id=?", [(int)$_GET['edit']]) ?: []) : null;
page_start('Batches'); ?>
<div class="row g-3"><div class="col-lg-8"><div class="card"><div class="card-header d-flex">Batches <a class="btn btn-sm btn-teal ms-auto" href="?edit=0">+ New batch</a></div><div class="card-body">
<?php table_open(['Batch', 'Course / Shift', 'Mode', 'Trainer(s)', 'Students', 'Status', '']); foreach ($batches as $b): ?>
<tr><td><b><?= e($b['name']) ?></b><br><small class="text-muted"><?= dfmt($b['start_date']) ?></small></td><td><?= e($b['course_name']) ?><br><small><?= e($b['shift_name']) ?></small></td>
<td><span class="badge bg-<?= $b['mode'] === 'single' ? 'info' : 'warning text-dark' ?>"><?= $b['mode'] === 'single' ? 'Single trainer' : 'Multi trainers' ?></span></td><td><small><?= e($b['trainers'] ?: '—') ?></small></td><td><?= (int)$b['n'] ?>/<?= (int)$b['capacity'] ?></td><td><?= badge_status($b['status']) ?></td>
<td class="text-nowrap"><a class="btn btn-sm btn-teal" href="?id=<?= $b['id'] ?>">Manage</a> <a class="btn btn-sm btn-outline-primary" href="?edit=<?= $b['id'] ?>">Edit</a>
<form method="post" class="d-inline" data-confirm="Delete batch?"><?= csrf() ?><input type="hidden" name="do" value="del"><input type="hidden" name="id" value="<?= $b['id'] ?>"><button class="btn btn-sm btn-outline-danger">✕</button></form></td></tr><?php endforeach; table_close(); ?></div></div></div>
<?php if ($e !== null): ?><div class="col-lg-4"><div class="card"><div class="card-header"><?= $e ? 'Edit batch' : 'New batch' ?></div><div class="card-body"><form method="post" class="row g-3"><?= csrf() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int)($e['id'] ?? 0) ?>">
<?php f_input('name', 'Batch name', $e['name'] ?? '', 'text', 'required placeholder="DIT Morning 2026-A"', 'col-12'); f_select('course_id', 'Course', $courses, $e['course_id'] ?? '', 'required', 'col-12'); f_select('shift_id', 'Shift', $shifts, $e['shift_id'] ?? '', '', 'col-6');
f_select('mode', 'Teaching mode', ['single' => 'Single trainer (one teacher for all)', 'multi' => 'Multiple trainers (subject-wise)'], $e['mode'] ?? 'single', '', 'col-12', null); f_input('start_date', 'Start', $e['start_date'] ?? '', 'date', '', 'col-6'); f_input('end_date', 'End', $e['end_date'] ?? '', 'date', '', 'col-6');
f_input('capacity', 'Capacity', $e['capacity'] ?? 40, 'number', 'min="1"', 'col-6'); f_select('status', 'Status', ['open' => 'Open', 'running' => 'Running', 'closed' => 'Closed'], $e['status'] ?? 'open', '', 'col-6', null); ?>
<div class="col-12"><button class="btn btn-navy">Save</button> <a class="btn btn-light" href="batches.php">Cancel</a></div></form></div></div></div><?php endif; ?></div>
<?php page_end();
