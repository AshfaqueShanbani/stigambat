<?php
define('NO_CSRF_LOGIN', 1);
require_once __DIR__ . '/inc/bootstrap.php'; require_once __DIR__ . '/inc/public.php';
$err = ''; $ref = '';
$courses = array_values(array_filter(qa("SELECT * FROM courses WHERE status='active' ORDER BY name"), 'course_admission_open'));
$shifts = qa("SELECT cs.course_id, s.id, s.name FROM course_shift cs JOIN shifts s ON s.id=cs.shift_id");
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!empty($_POST['website'])) throw new RuntimeException('Spam detected.');           // honeypot
        $photo = save_image('photo', 'applications', 600, false, 0.78);
        $ref = submit_application($_POST, $photo, 'website');
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}
pub_start('Apply Online'); $sel = (int)($_POST['course_id'] ?? $_GET['course'] ?? 0); ?>
<section class="page-head"><div class="container"><h1>Online Admission Form</h1><p>Fill in your details. Our office will contact you to confirm admission and fee.</p></div></section>
<section class="sec pt-4"><div class="container"><div class="row g-4">
<div class="col-lg-8"><div class="form-card">
<?php if ($ref): ?><div class="text-center py-4"><div class="ok-icon"><i class="bi bi-check-lg"></i></div><h3>Application received!</h3><p class="lead">Your reference number is <b><?= e($ref) ?></b></p><p class="text-muted">Please note it down. We will call you soon on the number you gave.</p><a href="index.php" class="btn btn-site">Back to home</a></div>
<?php elseif (!$courses): ?><div class="alert alert-warning mb-0"><b>Admissions are not open right now.</b> Please check again later or call <?= e(S('phone')) ?>.</div>
<?php else: ?><?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="row g-3"><?= csrf() ?><input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off">
<div class="col-12"><h5 class="form-sec"><span>1</span> Course</h5></div>
<div class="col-md-8"><label class="form-label">Course *</label><select name="course_id" id="course" class="form-select" required><option value="">— select course —</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= $sel === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?><?= (float)$c['total_fee'] > 0 ? ' — ' . cur() . ' ' . money($c['total_fee']) : '' ?></option><?php endforeach; ?></select></div>
<div class="col-md-4"><label class="form-label">Preferred shift</label><select name="shift_id" id="shift" class="form-select"><option value="">Any</option></select></div>
<div class="col-12"><h5 class="form-sec"><span>2</span> Personal details</h5></div>
<?php f_input('full_name', 'Full name *', $_POST['full_name'] ?? '', 'text', 'required'); f_input('father_name', "Father's name", $_POST['father_name'] ?? ''); f_input('cnic', 'CNIC / B-Form', $_POST['cnic'] ?? '', 'text', 'placeholder="00000-0000000-0"', 'col-md-4'); f_select('gender', 'Gender', ['Male' => 'Male', 'Female' => 'Female', 'Other' => 'Other'], $_POST['gender'] ?? '', '', 'col-md-4'); f_input('dob', 'Date of birth', $_POST['dob'] ?? '', 'date', '', 'col-md-4'); ?>
<div class="col-12"><h5 class="form-sec"><span>3</span> Contact</h5></div>
<?php f_input('phone', 'Phone / WhatsApp *', $_POST['phone'] ?? '', 'tel', 'required placeholder="03xx-xxxxxxx"'); f_input('email', 'Email', $_POST['email'] ?? '', 'email'); f_input('address', 'Address', $_POST['address'] ?? '', 'text', '', 'col-12'); ?>
<div class="col-12"><h5 class="form-sec"><span>4</span> Other</h5></div>
<?php f_input('qualification', 'Last qualification', $_POST['qualification'] ?? '', 'text', 'placeholder="Matric / Intermediate…"', 'col-md-6'); f_input('photo', 'Passport photo (optional)', '', 'file', 'accept="image/*"', 'col-md-6'); f_area('message', 'Message (optional)', $_POST['message'] ?? '', 2); ?>
<div class="col-12"><button class="btn btn-site btn-lg px-5"><i class="bi bi-send"></i> Submit application</button></div></form><?php endif; ?></div></div>
<div class="col-lg-4"><div class="side-card"><h5><i class="bi bi-info-circle"></i> How admission works</h5><ol><li>Submit this form.</li><li>Our office calls you to confirm course, timing and fee plan.</li><li>Pay the first installment and get your student login &amp; ID card.</li></ol>
<?php if (S('phone') || S('whatsapp')): ?><hr><div class="small">Questions? <?php if (S('phone')): ?><br><i class="bi bi-telephone"></i> <a href="tel:<?= e(S('phone')) ?>"><?= e(S('phone')) ?></a><?php endif; ?><?php if (S('whatsapp')): ?><br><i class="bi bi-whatsapp"></i> <a href="https://wa.me/<?= e(pub_digits(S('whatsapp'))) ?>" target="_blank" rel="noopener"><?= e(S('whatsapp')) ?></a><?php endif; ?></div><?php endif; ?></div></div>
</div></div></section>
<?php pub_end($courses ? "<script>var sh=" . json_encode($shifts) . ";var c=document.getElementById('course'),s=document.getElementById('shift');function f(){if(!c)return;s.innerHTML='<option value=\"\">Any</option>';sh.filter(function(x){return x.course_id==c.value}).forEach(function(x){var o=document.createElement('option');o.value=x.id;o.textContent=x.name;s.appendChild(o)})}if(c){c.addEventListener('change',f);f();}</script>" : '');
