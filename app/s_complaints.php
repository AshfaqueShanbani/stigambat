<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('student.portal'); $s = my_student(); ensure_complaints_table();
if (!$s) { page_start('Complaint / Feedback'); echo "<div class='alert alert-warning'>No student record is linked to your login.</div>"; page_end(); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $cat = in_array(post('category'), COMPLAINT_CATS, true) ? post('category') : 'Other';
        $sub = mb_substr(post('subject'), 0, 150); $msg = mb_substr(post('message'), 0, 3000);
        if ($sub === '' || mb_strlen($msg) < 5) throw new RuntimeException('Please write a subject and your complaint.');
        if ((int)qv("SELECT COUNT(*) FROM complaints WHERE student_id=? AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)", [(int)$s['id']]) >= 5) throw new RuntimeException('You can send at most 5 complaints per day.');
        ex("INSERT INTO complaints (student_id,category,subject,message) VALUES (?,?,?,?)", [(int)$s['id'], $cat, $sub, $msg]);
        audit('complaint_new', $s['student_no'] . ': ' . $sub);
        $to = defined('ADMIN_EMAIL') && ADMIN_EMAIL ? ADMIN_EMAIL : S('email');
        if ($to) try { send_mail($to, 'New student complaint: ' . $sub, mail_wrap('New Complaint', '<p><b>' . e($s['name']) . '</b> (' . e($s['student_no']) . ') sent a complaint.</p><p><b>' . e($cat) . ' — ' . e($sub) . '</b></p><p>' . nl2br(e($msg)) . '</p><p>Open the admin panel &gt; Student Complaints to reply.</p>')); } catch (Throwable $e) {}
        flash('success', 'Your complaint has been sent to the Administrator. You will see the reply here.');
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
    redirect('app/s_complaints.php');
}
$list = qa("SELECT * FROM complaints WHERE student_id=? ORDER BY id DESC", [(int)$s['id']]);
page_start('Complaint / Feedback'); ?>
<div class="row g-3"><div class="col-lg-5"><div class="card"><div class="card-header"><i class="bi bi-chat-left-dots"></i> New complaint</div><div class="card-body">
<p class="small text-muted mb-3"><i class="bi bi-shield-lock"></i> Your complaint goes <b>only to the Administrator</b>. Trainers and other staff cannot see it.</p>
<form method="post" class="row g-3"><?= csrf() ?>
<?php f_select('category', 'Category', array_combine(COMPLAINT_CATS, COMPLAINT_CATS), '', 'required', 'col-12', null); f_input('subject', 'Subject', '', 'text', 'required maxlength="150"', 'col-12'); f_area('message', 'Your complaint (Urdu or English)', '', 6); ?>
<div class="col-12"><button class="btn btn-navy"><i class="bi bi-send"></i> Send to Administrator</button></div></form></div></div></div>
<div class="col-lg-7"><div class="card"><div class="card-header">My complaints</div><div class="card-body">
<?php if (!$list): ?><p class="text-muted mb-0">You have not sent any complaint yet.</p><?php endif; ?>
<?php foreach ($list as $c): ?><div class="border rounded p-3 mb-2"><div class="d-flex gap-2 align-items-start"><div><b><?= e($c['subject']) ?></b><div class="small text-muted"><?= e($c['category']) ?> · <?= dfmt($c['created_at'], 'd M Y h:i A') ?></div></div><span class="ms-auto"><?= badge_status($c['status']) ?></span></div>
<div class="mt-2" style="white-space:pre-wrap"><?= e($c['message']) ?></div>
<?php if ($c['admin_reply']): ?><div class="mt-2 p-2 rounded" style="background:#eef7f6;border-left:3px solid var(--teal)"><div class="small fw-bold text-success"><i class="bi bi-reply"></i> Administrator reply · <?= dfmt($c['replied_at'], 'd M Y') ?></div><div style="white-space:pre-wrap"><?= e($c['admin_reply']) ?></div></div><?php endif; ?></div><?php endforeach; ?>
</div></div></div></div>
<?php page_end();
