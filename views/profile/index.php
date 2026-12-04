<?php /** My Profile. Vars: $u (login account), $stu (student record or null), $full (student full editing allowed) */
$photo = $stu['photo'] ?? $u['photo'] ?? null; $lock = '<i class="bi bi-lock-fill text-muted" title="Only the office can change this"></i>'; ?>
<div class="row g-3">
<div class="col-lg-8">
<form method="post" enctype="multipart/form-data"><?= csrf() ?>
<div class="card mb-3"><div class="card-header"><i class="bi bi-person-circle"></i> <?= $stu ? 'My details' : 'Profile' ?></div><div class="card-body">
 <div class="d-flex gap-3 align-items-center mb-3"><img src="<?= e($photo ? img($photo) : 'data:image/svg+xml;utf8,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="80" height="96"><rect width="80" height="96" fill="#eef3f8"/><text x="40" y="58" font-size="30" text-anchor="middle" fill="#9fb0c2">?</text></svg>')) ?>" class="rounded" style="width:80px;height:96px;object-fit:cover">
  <div><b class="fs-5"><?= e($stu['name'] ?? $u['full_name']) ?></b><div class="small text-muted">Username: <b><?= e($u['username']) ?></b> · <?= e($u['role_name']) ?><?= $stu ? ' · Student ID <b>' . e($stu['student_no']) . '</b>' : '' ?></div></div></div>
 <div class="row g-3">
 <?php if (!$stu): ?>
  <?php f_input('full_name', 'Full name', $u['full_name'], 'text', 'required maxlength="120"'); ?>
 <?php elseif ($full): ?>
  <?php f_input('name', 'Full name', $stu['name'], 'text', 'required maxlength="120"'); f_input('father_name', "Father's name", $stu['father_name'] ?? '', 'text', 'maxlength="120"');
  f_input('cnic', 'CNIC / B-Form', $stu['cnic'] ?? '', 'text', 'placeholder="00000-0000000-0" maxlength="15"', 'col-md-4'); f_select('gender', 'Gender', ['Male' => 'Male', 'Female' => 'Female', 'Other' => 'Other'], $stu['gender'] ?? '', '', 'col-md-4');
  f_input('dob', 'Date of birth', $stu['dob'] ?? '', 'date', 'max="' . date('Y-m-d') . '"', 'col-md-4'); f_input('address', 'Address', $stu['address'] ?? '', 'text', 'maxlength="250"', 'col-12'); ?>
 <?php else: ?>
  <div class="col-12"><div class="alert alert-light border small mb-0"><i class="bi bi-info-circle"></i> Name, father's name, CNIC, date of birth and address can only be changed by the office. If something is wrong, use <a href="s_complaints.php">Complaint / Feedback</a> or visit the office.</div></div>
  <?php foreach ([['Full name', $stu['name']], ["Father's name", $stu['father_name']], ['CNIC / B-Form', $stu['cnic']], ['Gender', $stu['gender']], ['Date of birth', $stu['dob'] ? dfmt($stu['dob']) : ''], ['Address', $stu['address']]] as [$l, $v]): ?>
  <div class="col-md-6"><label class="form-label"><?= e($l) ?> <?= $lock ?></label><div class="form-control bg-light"><?= e($v ?: '—') ?></div></div><?php endforeach; ?>
 <?php endif; ?>
  <?php f_input('email', 'Email (fee reminders & receipts come here)', $stu['email'] ?? $u['email'] ?? '', 'email', 'maxlength="120" placeholder="name@gmail.com"'); f_input('phone', 'Phone / WhatsApp', $stu['phone'] ?? $u['phone'] ?? '', 'tel', 'maxlength="40" placeholder="0300-1234567"'); ?>
  <?php f_input('photo', $stu ? 'Photo (used on your ID card)' : 'Photo', '', 'file', 'accept="image/*"', 'col-12'); ?>
 </div></div></div>
<?php if ($stu && $full): $edu = edu_rows($stu['education'] ?? null); ?>
<div class="card mb-3"><div class="card-header"><i class="bi bi-mortarboard"></i> Education <small class="text-muted fw-normal">(optional)</small></div><div class="card-body"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Exam</th><th>Board / University</th><th>Group</th><th>Year</th><th>Roll no</th><th>Total</th><th>Obtained</th><th>Grade</th></tr></thead><tbody>
<?php foreach (EDU_LEVELS as $k => $l): $r = $edu[$k] ?? []; ?><tr><td class="small fw-semibold text-nowrap"><?= e($l) ?></td>
<?php foreach ([['board', 'text', 140], ['subject', 'text', 110], ['year', 'number', 80], ['roll', 'text', 90], ['total', 'number', 80], ['obtained', 'number', 80], ['grade', 'text', 70]] as [$fl, $t, $w]): ?>
<td><input type="<?= $t ?>" name="edu[<?= $k ?>][<?= $fl ?>]" value="<?= e($r[$fl] ?? '') ?>" class="form-control form-control-sm" style="min-width:<?= $w ?>px"<?= $t === 'number' ? ' min="0"' : '' ?>></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div></div></div>
<?php endif; ?>
<button class="btn btn-navy btn-lg mb-3"><i class="bi bi-check2"></i> Save my profile</button>
</form>
<?php if ($stu): ?><div class="card mb-3"><div class="card-header"><i class="bi bi-lock"></i> Admission & fees <small class="text-muted fw-normal">— managed by the office, cannot be edited</small></div><div class="card-body row g-2 small">
 <?php foreach ([['Course', qv("SELECT name FROM courses WHERE id=?", [(int)$stu['course_id']])], ['Admission date', dfmt($stu['admission_date'])], ['Status', ucfirst($stu['status'])], ['ID card valid upto', dfmt($stu['valid_upto'], 'M Y')]] as [$l, $v]): ?>
 <div class="col-6 col-md-3"><div class="text-muted"><?= e($l) ?></div><b><?= e($v ?: '—') ?></b></div><?php endforeach; ?>
 <div class="col-12 mt-2"><a href="s_fees.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-wallet2"></i> See my fees & receipts</a></div></div></div><?php endif; ?>
</div>
<div class="col-lg-4"><div class="card"><div class="card-header"><i class="bi bi-key"></i> Change password</div><div class="card-body"><form method="post" class="row g-3"><?= csrf() ?><input type="hidden" name="do" value="pw">
<?php f_input('old', 'Current password', '', 'password', 'required autocomplete="current-password"', 'col-12'); f_input('new', 'New password (min 8)', '', 'password', 'required minlength="8" autocomplete="new-password"', 'col-12'); f_input('new2', 'Repeat new password', '', 'password', 'required autocomplete="new-password"', 'col-12'); ?>
<div class="col-12"><button class="btn btn-teal w-100">Change password</button></div></form></div></div></div>
</div>
