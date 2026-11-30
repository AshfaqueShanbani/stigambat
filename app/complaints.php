<?php
// Student complaints — visible ONLY to the Administrator role (not controlled by Roles & Rights on purpose)
require_once __DIR__ . '/../inc/bootstrap.php';
need_login();
if (!is_admin()) { http_response_code(403); page_start('Access denied'); echo "<div class='alert alert-danger'>Only the Administrator can see student complaints.</div>"; page_end(); exit; }
ensure_complaints_table();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)post('id'); $c = q1("SELECT c.*, s.name, s.email FROM complaints c JOIN students s ON s.id=c.student_id WHERE c.id=?", [$id]);
    if ($c && post('do') === 'reply') {
        $st = in_array(post('status'), ['open', 'in_progress', 'resolved', 'closed'], true) ? post('status') : $c['status'];
        $reply = mb_substr(post('reply'), 0, 3000);
        $changed = $reply !== '' && $reply !== (string)$c['admin_reply'];
        ex("UPDATE complaints SET status=?, admin_reply=?, replied_by=?, replied_at=" . ($changed ? 'NOW()' : 'replied_at') . " WHERE id=?", [$st, nul($reply), (int)me()['id'], $id]);
        if ($changed && $c['email'] && !empty($_POST['notify'])) try { send_mail($c['email'], 'Reply to your complaint: ' . $c['subject'], mail_wrap('Complaint Update', '<p>Dear ' . e($c['name']) . ',</p><p>The Administrator replied to your complaint <b>' . e($c['subject']) . '</b>:</p><p>' . nl2br(e($reply)) . '</p><p>Status: <b>' . e(ucfirst(str_replace('_', ' ', $st))) . '</b></p>')); } catch (Throwable $e) {}
        audit('complaint_update', "#$id $st"); flash('success', 'Complaint updated.');
    } elseif ($c && post('do') === 'delete') { ex("DELETE FROM complaints WHERE id=?", [$id]); audit('complaint_delete', "#$id"); flash('warning', 'Complaint deleted.'); }
    redirect('app/complaints.php?status=' . urlencode($_GET['status'] ?? 'pending'));
}
$status = $_GET['status'] ?? 'pending';
$where = match ($status) { 'all' => '1=1', 'pending' => "c.status IN ('open','in_progress')", default => 'c.status=' . "'" . (in_array($status, ['open', 'in_progress', 'resolved', 'closed'], true) ? $status : 'open') . "'" };
$list = qa("SELECT c.*, s.name, s.student_no, s.phone, co.name course_name, b.name batch_name, u.full_name replier FROM complaints c JOIN students s ON s.id=c.student_id JOIN courses co ON co.id=s.course_id LEFT JOIN batches b ON b.id=s.batch_id LEFT JOIN users u ON u.id=c.replied_by WHERE $where ORDER BY FIELD(c.status,'open','in_progress','resolved','closed'), c.id DESC LIMIT 500");
$counts = array_column(qa("SELECT status, COUNT(*) n FROM complaints GROUP BY status"), 'n', 'status');
page_start('Student Complaints'); ?>
<div class="d-flex flex-wrap gap-2 mb-3"><?php foreach (['pending' => 'Pending', 'open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed', 'all' => 'All'] as $k => $l):
  $n = $k === 'pending' ? ($counts['open'] ?? 0) + ($counts['in_progress'] ?? 0) : ($k === 'all' ? array_sum($counts) : ($counts[$k] ?? 0)); ?>
<a class="btn btn-sm <?= $status === $k ? 'btn-navy' : 'btn-outline-secondary' ?>" href="?status=<?= $k ?>"><?= $l ?> <span class="badge bg-light text-dark"><?= $n ?></span></a><?php endforeach; ?>
<span class="ms-auto small text-muted align-self-center"><i class="bi bi-shield-lock"></i> Only Administrator can see this page</span></div>
<?php if (!$list): ?><div class="card"><div class="card-body text-muted">No complaints here.</div></div><?php endif; ?>
<?php foreach ($list as $c): ?><div class="card mb-3"><div class="card-body">
<div class="d-flex flex-wrap gap-2 align-items-start"><div><b class="fs-6"><?= e($c['subject']) ?></b> <?= badge_status($c['status']) ?><div class="small text-muted"><?= e($c['category']) ?> · #<?= $c['id'] ?> · <?= dfmt($c['created_at'], 'd M Y h:i A') ?></div></div>
<div class="ms-auto text-end small"><a href="student_view.php?id=<?= $c['student_id'] ?>"><b><?= e($c['name']) ?></b></a> (<?= e($c['student_no']) ?>)<br><?= e($c['course_name']) ?><?= $c['batch_name'] ? ' / ' . e($c['batch_name']) : '' ?><?= $c['phone'] ? ' · ' . e($c['phone']) : '' ?></div></div>
<div class="mt-2 p-2 bg-light rounded" style="white-space:pre-wrap"><?= e($c['message']) ?></div>
<form method="post" class="row g-2 mt-1"><?= csrf() ?><input type="hidden" name="do" value="reply"><input type="hidden" name="id" value="<?= $c['id'] ?>">
<div class="col-md-8"><textarea name="reply" rows="2" class="form-control" placeholder="Reply to the student (the student sees it in the portal)"><?= e($c['admin_reply']) ?></textarea><?php if ($c['replied_at']): ?><div class="form-text">Last reply by <?= e($c['replier'] ?: '-') ?> on <?= dfmt($c['replied_at'], 'd M Y h:i A') ?></div><?php endif; ?></div>
<div class="col-md-2"><select name="status" class="form-select"><?php foreach (['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed'] as $k => $l) echo "<option value='$k'" . ($c['status'] === $k ? ' selected' : '') . ">$l</option>"; ?></select>
<div class="form-check small mt-1"><input class="form-check-input" type="checkbox" name="notify" value="1" id="n<?= $c['id'] ?>" checked><label class="form-check-label" for="n<?= $c['id'] ?>">Email student</label></div></div>
<div class="col-md-2 d-grid gap-1"><button class="btn btn-teal btn-sm">Save</button></div></form>
<form method="post" class="text-end" data-confirm="Delete this complaint permanently?"><?= csrf() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-link btn-sm text-danger p-0">Delete</button></form>
</div></div><?php endforeach; ?>
<?php page_end();
