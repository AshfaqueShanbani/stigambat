<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = need_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (post('do') === 'pw') {
            $new = $_POST['new'] ?? '';
            if (!password_verify($_POST['old'] ?? '', $u['password'])) throw new RuntimeException('Current password is wrong.');
            if (strlen($new) < 8) throw new RuntimeException('New password must be at least 8 characters.');
            if ($new !== ($_POST['new2'] ?? '')) throw new RuntimeException('New passwords do not match.');
            ex("UPDATE users SET password=? WHERE id=?", [password_hash($new, PASSWORD_DEFAULT), (int)$u['id']]); audit('password_change'); flash('success', 'Password changed.');
        } else {
            $photo = save_image('photo', 'users', 600, false, 0.78);
            ex("UPDATE users SET full_name=?, email=?, phone=?" . ($photo ? ", photo=?" : "") . " WHERE id=?", array_merge([post('full_name'), nul(post('email')), nul(post('phone'))], $photo ? [$photo] : [], [(int)$u['id']]));
            if ($photo && ($s = my_student())) ex("UPDATE students SET photo=? WHERE id=?", [$photo, (int)$s['id']]);
            flash('success', 'Profile updated.');
        }
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
    redirect('app/profile.php');
}
page_start('My Profile'); ?>
<div class="row g-3"><div class="col-md-6"><div class="card"><div class="card-header">Profile</div><div class="card-body"><form method="post" enctype="multipart/form-data" class="row g-3"><?= csrf() ?>
<?php f_input('full_name', 'Full name', $u['full_name'], 'text', 'required'); f_input('email', 'Email (used for reminders & receipts)', $u['email'], 'email'); f_input('phone', 'Phone', $u['phone']); f_input('photo', 'Photo (used on ID card)', '', 'file', 'accept="image/*"'); ?>
<div class="col-12 text-muted small">Username: <b><?= e($u['username']) ?></b> · Role: <?= e($u['role_name']) ?></div><div class="col-12"><button class="btn btn-navy">Save</button></div></form></div></div></div>
<div class="col-md-6"><div class="card"><div class="card-header">Change password</div><div class="card-body"><form method="post" class="row g-3"><?= csrf() ?><input type="hidden" name="do" value="pw">
<?php f_input('old', 'Current password', '', 'password', 'required', 'col-12'); f_input('new', 'New password (min 8)', '', 'password', 'required minlength=8', 'col-12'); f_input('new2', 'Repeat new password', '', 'password', 'required', 'col-12'); ?>
<div class="col-12"><button class="btn btn-teal">Change password</button></div></form></div></div></div></div>
<?php page_end();
