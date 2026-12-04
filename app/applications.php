<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('applications.manage');
$id = (int)($_GET['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)post('id'); $do = post('do'); $a = q1("SELECT * FROM applications WHERE id=?", [$id]);
    try {
        if (!$a) throw new RuntimeException('Application not found.');
        if ($do === 'status' && in_array(post('status'), ['new', 'contacted', 'rejected'])) { ex("UPDATE applications SET status=?, note=? WHERE id=?", [post('status'), nul(post('note')), $id]); flash('success', 'Updated.'); }
        elseif ($do === 'del') { ex("DELETE FROM applications WHERE id=?", [$id]); flash('success', 'Deleted.'); redirect('app/applications.php'); }
        elseif ($do === 'approve') {
            if ($a['status'] === 'approved') throw new RuntimeException('Already approved.');
            $cid = (int)post('course_id'); $c = q1("SELECT * FROM courses WHERE id=?", [$cid]); if (!$c) throw new RuntimeException('Select a course.');
            $d = ['name' => $a['full_name'], 'father_name' => $a['father_name'], 'cnic' => $a['cnic'], 'gender' => $a['gender'], 'dob' => $a['dob'], 'phone' => $a['phone'], 'email' => $a['email'], 'address' => $a['address'], 'photo' => $a['photo'],
                  'course_id' => $cid, 'shift_id' => (int)post('shift_id'), 'batch_id' => (int)post('batch_id'), 'admission_date' => post('admission_date') ?: date('Y-m-d'), 'application_id' => $id];
            $plan = ['total_fee' => (float)post('total_fee'), 'discount' => (float)post('discount'), 'installments' => max(1, (int)post('installments')), 'first_due' => post('first_due') ?: $d['admission_date'], 'due_day' => (int)post('due_day'), 'admission_fee' => (float)post('admission_fee')];
            [$sid, $no, $pw] = admit_student($d, $plan, !empty($_POST['create_login']));
            ex("UPDATE applications SET status='approved', student_id=? WHERE id=?", [$sid, $id]); audit('application_approve', $a['ref_no'] . ' -> ' . $no);
            $m = "Approved. Student ID <b>$no</b>." . ($pw ? " Login <b>$no</b> / <b>$pw</b> (shown once)." : '');
            if ($a['email']) { $st = q1("SELECT * FROM students WHERE id=?", [$sid]); $m .= ($pw ? (email_welcome($st, $no, $pw) ? ' Welcome email sent.' : ' (Welcome email failed.)') : (send_mail($a['email'], 'Admission approved', mail_wrap('Admission Approved', "<p>Dear " . e($a['full_name']) . ", your admission is confirmed. Student ID: <b>$no</b>.</p>")) ? ' Email sent.' : '')); }
            flash('success', $m); redirect('app/student_view.php?id=' . $sid);
        }
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
    redirect('app/applications.php?id=' . $id);
}
if ($id && ($a = q1("SELECT a.*, c.name course_name, c.total_fee, c.installments, c.admission_fee FROM applications a LEFT JOIN courses c ON c.id=a.course_id WHERE a.id=?", [$id]))) {
    $courses = qa("SELECT id,name,total_fee,installments,admission_fee FROM courses WHERE status='active' ORDER BY name"); $shifts = array_column(qa("SELECT id,name FROM shifts"), 'name', 'id');
    $batches = qa("SELECT id,name,course_id FROM batches WHERE status<>'closed' ORDER BY name");
    page_start('Application ' . $a['ref_no']); ?>
<a href="applications.php" class="btn btn-sm btn-light mb-3">← All applications</a>
<div class="row g-3"><div class="col-lg-5"><div class="card"><div class="card-header d-flex">Applicant <span class="ms-auto"><?= badge_status($a['status']) ?></span></div><div class="card-body">
<?php if ($a['photo']): ?><img src="<?= e(img($a['photo'])) ?>" style="height:110px" class="rounded mb-2"><?php endif; ?>
<table class="table table-sm"><?php foreach ([['Name', $a['full_name']], ['Father', $a['father_name']], ['CNIC', $a['cnic']], ['Gender / DOB', $a['gender'] . ' · ' . dfmt($a['dob'])], ['Phone', $a['phone']], ['Email', $a['email']], ['Address', $a['address']], ['Qualification', $a['qualification']], ['Applied for', $a['course_name']], ['Message', $a['message']], ['Source', $a['source'] . ' · ' . dfmt($a['created_at'], 'd M Y H:i')]] as [$k, $v]) echo "<tr><th>" . e($k) . "</th><td>" . e($v) . "</td></tr>"; ?></table>
<?php if ($a['status'] !== 'approved'): ?><form method="post" class="d-flex gap-2"><?= csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="status"><select name="status" class="form-select form-select-sm"><option value="contacted">Mark contacted</option><option value="rejected">Reject</option><option value="new">Back to new</option></select><input name="note" class="form-control form-control-sm" placeholder="Note" value="<?= e($a['note']) ?>"><button class="btn btn-sm btn-outline-primary">Save</button></form><?php endif; ?>
<form method="post" class="mt-2" data-confirm="Delete this application?"><?= csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="del"><button class="btn btn-sm btn-outline-danger">Delete</button></form></div></div></div>
<div class="col-lg-7"><?php if ($a['status'] === 'approved'): ?><div class="alert alert-success">Approved — <a href="student_view.php?id=<?= (int)$a['student_id'] ?>">open student profile</a>.</div><?php else: ?>
<div class="card"><div class="card-header">Approve → admit as student & decide fees</div><div class="card-body"><form method="post" class="row g-3"><?= csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="approve">
<div class="col-md-6"><label class="form-label">Course</label><select name="course_id" id="course" class="form-select" required><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" data-fee="<?= $c['total_fee'] ?>" data-adm="<?= (float)($c['admission_fee'] ?? 0) ?>" data-inst="<?= $c['installments'] ?>" <?= $a['course_id'] == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
<?php f_select('shift_id', 'Shift', $shifts, $a['shift_id'] ?? '', '', 'col-md-3'); ?><div class="col-md-3"><label class="form-label">Batch</label><select name="batch_id" class="form-select"><option value="">— later —</option><?php foreach ($batches as $b): ?><option value="<?= $b['id'] ?>" data-course="<?= $b['course_id'] ?>"><?= e($b['name']) ?></option><?php endforeach; ?></select></div>
<?php $__adm = (float)($a['admission_fee'] ?? 0); f_input('total_fee', 'Total fee', $a['total_fee'] ?? 0, 'number', 'id="tf" step="1" min="0"', 'col-md-3'); f_input('discount', 'Discount', 0, 'number', 'step="1" min="0"', 'col-md-3'); f_input('admission_fee', 'Admission fee (part of total)', $__adm ?? 0, 'number', 'id="af" step="1" min="0"', 'col-md-3'); f_input('installments', 'Installments', $a['installments'] ?? 1, 'number', 'id="ni" min="1" max="60"', 'col-md-2'); f_input('first_due', 'First due date', date('Y-m-d'), 'date', '', 'col-md-2'); f_input('due_day', 'Monthly due day', '', 'number', 'min="1" max="28" placeholder="auto"', 'col-md-2');
f_input('admission_date', 'Admission date', date('Y-m-d'), 'date', '', 'col-md-4'); f_check('create_login', 'Create student login & email credentials', true, 'col-md-8'); ?>
<div class="col-12"><button class="btn btn-teal btn-lg">Approve & create student</button></div></form></div></div><?php endif; ?></div></div>
<?php page_end("<script>var c=document.getElementById('course');if(c){c.addEventListener('change',function(){var o=c.options[c.selectedIndex];document.getElementById('tf').value=o.dataset.fee||'';document.getElementById('ni').value=o.dataset.inst||1;var af=document.getElementById('af');if(af)af.value=o.dataset.adm||0;});}</script>"); exit; }
$st = in_array($_GET['st'] ?? 'new', ['new', 'contacted', 'approved', 'rejected', 'all'], true) ? $_GET['st'] ?? 'new' : 'new';
$g = is_string($_GET['gender'] ?? null) && isset(App\Core\Filters::GENDERS[$_GET['gender']]) ? $_GET['gender'] : '';
$fc = (int)($_GET['course'] ?? 0); $w = ['1=1']; $p = [];
if ($st !== 'all') { $w[] = 'a.status=?'; $p[] = $st; }
if ($g === 'none') $w[] = "(a.gender IS NULL OR a.gender='')"; elseif ($g !== '') { $w[] = 'a.gender=?'; $p[] = $g; }
if ($fc) { $w[] = 'a.course_id=?'; $p[] = $fc; }
$rows = qa("SELECT a.*, c.name course_name FROM applications a LEFT JOIN courses c ON c.id=a.course_id WHERE " . implode(' AND ', $w) . " ORDER BY a.id DESC", $p);
if (($_GET['export'] ?? '') !== '' && can('reports.export')) {
    App\Services\Export::send('xlsx', 'Applications', 'applications-' . date('Ymd'), ['Ref', 'Date', 'Name', 'Father', 'Gender', 'CNIC', 'DOB', 'Phone', 'Email', 'Address', 'Qualification', 'Course', 'Source', 'Status'],
        array_map(fn($a) => [$a['ref_no'], $a['created_at'], $a['full_name'], $a['father_name'], $a['gender'], $a['cnic'], $a['dob'], $a['phone'], $a['email'], $a['address'], $a['qualification'], $a['course_name'], $a['source'], $a['status']], $rows));
}
page_start('Applications'); ?>
<div class="d-flex flex-wrap gap-2 mb-3"><div class="btn-group flex-wrap"><?php foreach (['new' => 'New', 'contacted' => 'Contacted', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $l): ?><a class="btn btn-sm btn-<?= $st === $k ? 'navy' : 'outline-secondary' ?>" href="?<?= e(http_build_query(array_filter(['st' => $k, 'gender' => $g, 'course' => $fc]))) ?>"><?= $l ?></a><?php endforeach; ?></div>
<form class="d-flex flex-wrap gap-2 ms-md-auto"><input type="hidden" name="st" value="<?= e($st) ?>"><select name="gender" class="form-select form-select-sm w-auto" onchange="this.form.submit()"><option value="">All genders</option><?php foreach (App\Core\Filters::GENDERS as $k => $l): ?><option value="<?= e($k) ?>" <?= $g === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
<select name="course" class="form-select form-select-sm w-auto" onchange="this.form.submit()"><option value="">All courses</option><?php foreach (qa("SELECT id,name FROM courses ORDER BY name") as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $fc === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
<?php if (can('reports.export')): ?><a class="btn btn-sm btn-success" href="?<?= e(http_build_query(array_filter(['st' => $st, 'gender' => $g, 'course' => $fc, 'export' => 'xlsx']))) ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a><?php endif; ?></form></div>
<div class="card"><div class="card-body"><?php table_open(['Ref', 'Date', 'Applicant', 'Gender', 'Course', 'Phone', 'Source', 'Status', '']); foreach ($rows as $a): ?><tr><td><?= e($a['ref_no']) ?></td><td data-order="<?= e($a['created_at']) ?>"><?= dfmt($a['created_at']) ?></td><td><b><?= e($a['full_name']) ?></b><br><small><?= e($a['email']) ?></small></td><td><?= e($a['gender']) ?></td><td><?= e($a['course_name']) ?></td><td><?= e($a['phone']) ?></td><td><?= e($a['source']) ?></td><td><?= badge_status($a['status']) ?></td><td><a class="btn btn-sm btn-teal" href="?id=<?= $a['id'] ?>">Open</a></td></tr><?php endforeach; table_close(); ?></div></div>
<?php page_end();
