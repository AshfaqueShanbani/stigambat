<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = need('trainer.portal');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    if ($do === 'new') {
        if (!in_array((int)post('batch_id'), my_batch_ids()) || post('title') === '') flash('danger', 'Choose your batch and enter a title.');
        else { $id = (int)ex("INSERT INTO tests (batch_id,trainer_id,title,description,duration_min,pass_percent,show_result,available_from,available_to) VALUES (?,?,?,?,?,?,?,?,?)",
            [(int)post('batch_id'), (int)$u['id'], post('title'), nul(post('description')), max(1, (int)post('duration_min')), min(100, max(0, (int)post('pass_percent'))), !empty($_POST['show_result']) ? 1 : 0, nul(str_replace('T', ' ', post('available_from'))), nul(str_replace('T', ' ', post('available_to')))]);
            flash('success', 'Test created. Now add questions.'); redirect('app/test_edit.php?id=' . $id); }
    } elseif ($do === 'del') { ex("DELETE FROM tests WHERE id=? AND trainer_id=?", [(int)post('id'), (int)$u['id']]); flash('success', 'Deleted.'); }
    redirect('app/tests.php');
}
$list = qa("SELECT t.*, b.name batch_name, (SELECT COUNT(*) FROM test_questions WHERE test_id=t.id) nq, (SELECT COUNT(*) FROM test_attempts WHERE test_id=t.id AND submitted_at IS NOT NULL) na FROM tests t JOIN batches b ON b.id=t.batch_id WHERE t.trainer_id=? ORDER BY t.id DESC", [(int)$u['id']]);
$mb = array_column(my_batches(), 'name', 'id');
page_start('Mock Tests'); ?>
<div class="row g-3"><div class="col-lg-8"><div class="card"><div class="card-header">My mock tests <small class="text-muted">(only students of the selected batch can see a test)</small></div><div class="card-body"><?php table_open(['Test', 'Batch', 'Questions', 'Attempts', 'Status', '']); foreach ($list as $t): ?><tr><td><?= e($t['title']) ?><br><small><?= (int)$t['duration_min'] ?> min · pass <?= (int)$t['pass_percent'] ?>%</small></td><td><?= e($t['batch_name']) ?></td><td><?= $t['nq'] ?></td><td><?= $t['na'] ?></td><td><?= badge_status($t['status']) ?></td>
<td class="text-nowrap"><a class="btn btn-sm btn-teal" href="test_edit.php?id=<?= $t['id'] ?>">Questions</a> <a class="btn btn-sm btn-outline-primary" href="test_results.php?id=<?= $t['id'] ?>">Results</a>
<form method="post" class="d-inline" data-confirm="Delete test with all results?"><?= csrf() ?><input type="hidden" name="do" value="del"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-sm btn-outline-danger">✕</button></form></td></tr><?php endforeach; table_close(); ?></div></div></div>
<div class="col-lg-4"><div class="card"><div class="card-header">New test</div><div class="card-body"><form method="post" class="row g-3"><?= csrf() ?><input type="hidden" name="do" value="new">
<?php f_select('batch_id', 'Batch', $mb, '', 'required', 'col-12'); f_input('title', 'Title', '', 'text', 'required', 'col-12'); f_area('description', 'Instructions', '', 2); f_input('duration_min', 'Time (minutes)', 30, 'number', 'min="1"', 'col-6'); f_input('pass_percent', 'Pass %', 50, 'number', 'min="0" max="100"', 'col-6');
f_input('available_from', 'Open from (optional)', '', 'datetime-local', '', 'col-12'); f_input('available_to', 'Closes at (optional)', '', 'datetime-local', '', 'col-12'); f_check('show_result', 'Show score to student after submit', true, 'col-12'); ?><div class="col-12"><button class="btn btn-navy">Create</button></div></form></div></div></div></div>
<?php page_end();
