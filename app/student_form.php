<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('students.manage'); ensure_student_columns();
$id = (int)($_GET['id'] ?? 0); $s = $id ? q1("SELECT * FROM students WHERE id=?", [$id]) : null;
if ($id && !$s) { flash('danger', 'Student not found.'); redirect('app/students.php'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (post('name') === '' || !(int)post('course_id') || post('admission_date') === '') throw new RuntimeException('Name, course and admission date are required.');
        $photo = save_image('photo', 'students', 600, false, 0.78);
        $d = ['name' => post('name'), 'father_name' => post('father_name'), 'cnic' => post('cnic'), 'gender' => post('gender'), 'dob' => post('dob'), 'phone' => post('phone'), 'email' => post('email'), 'address' => post('address'),
              'photo' => $photo, 'course_id' => (int)post('course_id'), 'shift_id' => (int)post('shift_id'), 'batch_id' => (int)post('batch_id'), 'admission_date' => post('admission_date')];
        if ($s) {
            ex("UPDATE students SET name=?,father_name=?,cnic=?,gender=?,dob=?,phone=?,email=?,address=?,course_id=?,shift_id=?,batch_id=?,admission_date=?,status=?,valid_upto=?" . ($photo ? ",photo=?" : "") . " WHERE id=?",
               array_merge([$d['name'], nul($d['father_name']), nul($d['cnic']), nul($d['gender']), nul($d['dob']), nul($d['phone']), nul($d['email']), nul($d['address']), $d['course_id'], $d['shift_id'] ?: null, $d['batch_id'] ?: null, $d['admission_date'], post('status', 'active'), nul(post('valid_upto'))], $photo ? [$photo] : [], [$id]));
            if ($s['user_id']) ex("UPDATE users SET full_name=?, email=?, phone=?" . ($photo ? ",photo=?" : "") . ", status=? WHERE id=?", array_merge([$d['name'], nul($d['email']), nul($d['phone'])], $photo ? [$photo] : [], [in_array(post('status'), ['inactive', 'dropped']) ? 'disabled' : 'active', (int)$s['user_id']]));
            ex("UPDATE students SET education=? WHERE id=?", [edu_from_post(), $id]);
            audit('student_edit', $s['student_no']); flash('success', 'Student updated.'); redirect('app/student_view.php?id=' . $id);
        }
        $c = q1("SELECT * FROM courses WHERE id=?", [$d['course_id']]);
        $plan = ['total_fee' => post('total_fee') === '' ? $c['total_fee'] : (float)post('total_fee'), 'discount' => (float)post('discount'), 'installments' => max(1, (int)post('installments')), 'first_due' => post('first_due') ?: $d['admission_date'], 'due_day' => (int)post('due_day'), 'admission_fee' => (float)post('admission_fee')];
        [$sid, $no, $pw] = admit_student($d, $plan, !empty($_POST['create_login']));
        if ($edu = edu_from_post()) ex("UPDATE students SET education=? WHERE id=?", [$edu, $sid]);
        audit('student_add', $no);
        $msg = "Student admitted: <b>$no</b>." . ($pw ? " Portal login: <b>$no</b> / <b>$pw</b> (shown once)." : '');
        if ($pw && $d['email']) $msg .= email_welcome(q1("SELECT * FROM students WHERE id=?", [$sid]), $no, $pw) ? ' Welcome email sent.' : ' (Welcome email not sent.)';
        $msg .= " <a class='btn btn-sm btn-navy ms-2' target='_blank' href='student_print.php?id=$sid'><i class='bi bi-printer'></i> Print admission form</a> <a class='btn btn-sm btn-outline-dark' target='_blank' href='student_print.php?id=$sid&pdf=1'><i class='bi bi-file-earmark-pdf'></i> PDF</a>";
        flash('success', $msg); redirect('app/student_view.php?id=' . $sid);
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
}
$v = $s ?: ['admission_date' => date('Y-m-d'), 'status' => 'active'] + ($_POST ?: []);
$courses = qa("SELECT id,name,total_fee,installments,admission_fee FROM courses WHERE status='active' OR id=" . (int)($s['course_id'] ?? 0) . " ORDER BY name");
$shifts = array_column(qa("SELECT id,name FROM shifts"), 'name', 'id'); $batches = qa("SELECT id,name,course_id FROM batches WHERE status<>'closed' OR id=" . (int)($s['batch_id'] ?? 0) . " ORDER BY name");
page_start($s ? 'Edit student' : 'Add student'); ?>
<form method="post" enctype="multipart/form-data"><?= csrf() ?><div class="card mb-3"><div class="card-header">Student details</div><div class="card-body"><div class="row g-3">
<?php f_input('name', 'Student name', $v['name'] ?? '', 'text', 'required'); f_input('father_name', "Father's name", $v['father_name'] ?? ''); f_input('cnic', 'CNIC / B-Form', $v['cnic'] ?? '', 'text', 'placeholder="00000-0000000-0"', 'col-md-4'); f_select('gender', 'Gender', ['Male' => 'Male', 'Female' => 'Female', 'Other' => 'Other'], $v['gender'] ?? '', '', 'col-md-4'); f_input('dob', 'Date of birth', $v['dob'] ?? '', 'date', '', 'col-md-4');
f_input('phone', 'Phone', $v['phone'] ?? '', 'text', '', 'col-md-4'); f_input('email', 'Email (reminders & receipts go here)', $v['email'] ?? '', 'email', '', 'col-md-4'); f_input('photo', 'Photo (ID card)', '', 'file', 'accept="image/*"', 'col-md-4'); f_input('address', 'Address', $v['address'] ?? '', 'text', '', 'col-12'); ?></div></div></div>
<?php $edu = edu_rows($v['education'] ?? null); if (!$edu && !empty($_POST['edu'])) $edu = $_POST['edu']; $hasEdu = (bool)$edu; ?>
<div class="card mb-3"><div class="card-header d-flex align-items-center"><span><i class="bi bi-mortarboard"></i> Education <small class="text-muted fw-normal">(optional — can be filled later)</small></span>
<button type="button" class="btn btn-sm btn-outline-secondary ms-auto" data-bs-toggle="collapse" data-bs-target="#eduBox"><?= $hasEdu ? 'Show / hide' : '+ Add education' ?></button></div>
<div class="collapse <?= $hasEdu ? 'show' : '' ?>" id="eduBox"><div class="card-body"><div class="table-responsive"><table class="table table-sm align-middle mb-1"><thead><tr><th>Exam</th><th>Board / University</th><th>Group / Subject</th><th>Passing year</th><th>Roll no</th><th>Total marks</th><th>Obtained</th><th>Grade / Div.</th></tr></thead><tbody>
<?php foreach (EDU_LEVELS as $k => $l): $r = $edu[$k] ?? []; ?><tr><td class="small fw-semibold text-nowrap"><?= e($l) ?></td>
<?php foreach ([['board', 'BISE Sukkur', 'text', 150], ['subject', 'Science / Arts', 'text', 120], ['year', '2022', 'number', 80], ['roll', '', 'text', 90], ['total', '1100', 'number', 85], ['obtained', '850', 'number', 85], ['grade', 'A / 1st', 'text', 75]] as [$f, $ph, $t, $w]): ?>
<td><input type="<?= $t ?>" name="edu[<?= $k ?>][<?= $f ?>]" value="<?= e($r[$f] ?? '') ?>" placeholder="<?= $k === 'matric' ? e($ph) : '' ?>" class="form-control form-control-sm" style="min-width:<?= $w ?>px"<?= $t === 'number' ? ' min="0"' : '' ?>></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
<div class="small text-muted">Percentage is calculated automatically from total and obtained marks. Leave rows empty if not known.</div></div></div></div>
<div class="card mb-3"><div class="card-header">Admission</div><div class="card-body"><div class="row g-3">
<div class="col-md-4"><label class="form-label">Course</label><select name="course_id" id="course" class="form-select" required><option value="">— select —</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" data-fee="<?= $c['total_fee'] ?>" data-adm="<?= (float)($c['admission_fee'] ?? 0) ?>" data-inst="<?= $c['installments'] ?>" <?= ($v['course_id'] ?? '') == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
<?php f_select('shift_id', 'Shift', $shifts, $v['shift_id'] ?? '', '', 'col-md-4'); ?>
<div class="col-md-4"><label class="form-label">Batch</label><select name="batch_id" class="form-select"><option value="">— none yet —</option><?php foreach ($batches as $b): ?><option value="<?= $b['id'] ?>" <?= ($v['batch_id'] ?? '') == $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></div>
<?php f_input('admission_date', 'Admission date', $v['admission_date'] ?? '', 'date', 'required', 'col-md-4');
if ($s) { f_select('status', 'Status', ['active' => 'Active', 'inactive' => 'Inactive', 'completed' => 'Completed', 'dropped' => 'Dropped'], $s['status'], '', 'col-md-4', null); f_input('valid_upto', 'ID card valid upto', $s['valid_upto'] ?? '', 'date', '', 'col-md-4'); } ?></div></div></div>
<?php if (!$s): ?><div class="card mb-3"><div class="card-header">Fee plan (decided here)</div><div class="card-body"><div class="row g-3">
<?php f_input('total_fee', 'Total fee', '', 'number', 'id="tf" step="1" min="0"', 'col-md-3'); f_input('discount', 'Discount / scholarship', 0, 'number', 'step="1" min="0"', 'col-md-3'); f_input('admission_fee', 'Admission fee (part of total)', $__adm ?? 0, 'number', 'id="af" step="1" min="0"', 'col-md-3'); f_input('installments', 'No. of installments', 1, 'number', 'id="ni" min="1" max="60"', 'col-md-2'); f_input('first_due', 'First due date', '', 'date', '', 'col-md-2'); f_input('due_day', 'Monthly due day', '', 'number', 'min="1" max="28" placeholder="auto"', 'col-md-2');
f_check('create_login', 'Create student portal login (assignments, fees, ID card) and email the details', true, 'col-12'); ?></div></div></div><?php endif; ?>
<button class="btn btn-navy btn-lg"><?= $s ? 'Save changes' : 'Admit student' ?></button> <a class="btn btn-light btn-lg" href="students.php">Cancel</a></form>
<?php page_end("<script>var c=document.getElementById('course');if(c&&document.getElementById('tf')){c.addEventListener('change',function(){var o=c.options[c.selectedIndex];document.getElementById('tf').value=o.dataset.fee||'';document.getElementById('ni').value=o.dataset.inst||1;var af=document.getElementById('af');if(af)af.value=o.dataset.adm||0;});}</script>");
