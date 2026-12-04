<?= App\Core\View::render('developer/_nav', ['tabs' => $tabs, 'tab' => $tab]) ?>
<div class="row g-3">
<div class="<?= $edit || $new ? 'col-lg-8' : 'col-12' ?>">
<div class="card mb-3 filter-card"><div class="card-body py-2"><form class="row g-2 align-items-end"><input type="hidden" name="tab" value="accounts">
 <div class="col-6 col-md-3"><label class="form-label small mb-1">Role</label><select name="role" class="form-select form-select-sm"><option value="">All roles</option><?php foreach ($roles as $k => $l): ?><option value="<?= (int)$k ?>" <?= $role === (int)$k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
 <div class="col-6 col-md-4"><label class="form-label small mb-1">Search</label><input name="q" value="<?= e($q) ?>" class="form-control form-control-sm" placeholder="Name, username, email, phone"></div>
 <div class="col-12 col-md-auto d-flex gap-2"><button class="btn btn-sm btn-navy">Show</button><a class="btn btn-sm btn-dev" href="?tab=accounts&new=1"><i class="bi bi-person-plus-fill"></i> New account</a></div></form></div></div>
<div class="card"><div class="card-header">Accounts (<?= count($users) ?>) <small class="text-muted">— every role: developer, admin, staff, trainers, students</small></div>
<div class="card-body p-0 p-md-3"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 dt rpt"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Contact</th><th>Last login</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($users as $u): $self = (int)$u['id'] === (int)$me['id']; ?><tr>
<td data-label="Name"><b><?= e($u['full_name']) ?></b><?= $self ? ' <span class="badge bg-dev">you</span>' : '' ?></td><td data-label="Username"><code><?= e($u['username']) ?></code><?= (int)$u['fails'] >= 5 ? ' <span class="badge bg-danger" title="Too many wrong passwords">locked</span>' : '' ?></td>
<td data-label="Role"><span class="badge <?= $u['slug'] === 'developer' ? 'bg-dev' : ($u['slug'] === 'admin' ? 'bg-dark' : 'bg-light text-dark border') ?>"><?= e($u['role_name']) ?></span></td>
<td data-label="Contact"><small><?= e($u['email']) ?><br><?= e($u['phone']) ?></small></td><td data-label="Last login"><small><?= e($u['last_login'] ?: 'never') ?></small></td><td data-label="Status"><?= badge_status($u['status']) ?></td>
<td class="text-nowrap"><div class="d-flex flex-wrap gap-1">
 <a class="btn btn-sm btn-outline-primary" href="?tab=accounts&id=<?= (int)$u['id'] ?>" title="Edit"><i class="bi bi-pencil"></i></a>
 <button type="button" class="btn btn-sm btn-outline-secondary" title="Reset password" data-bs-toggle="collapse" data-bs-target="#rp<?= (int)$u['id'] ?>"><i class="bi bi-key"></i></button>
 <?php if ((int)$u['fails'] >= 5): ?><form method="post"><?= csrf() ?><input type="hidden" name="do" value="acc_unlock"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-sm btn-outline-warning" title="Remove login lock"><i class="bi bi-unlock"></i></button></form><?php endif; ?>
 <?php if (!$self): ?><form method="post"><?= csrf() ?><input type="hidden" name="do" value="acc_toggle"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-sm btn-outline-<?= $u['status'] === 'active' ? 'danger' : 'success' ?>" title="<?= $u['status'] === 'active' ? 'Disable' : 'Enable' ?>"><i class="bi bi-<?= $u['status'] === 'active' ? 'slash-circle' : 'check-circle' ?>"></i></button></form><?php endif; ?>
 <?php if (!$self && $u['slug'] !== 'developer' && $u['status'] === 'active'): ?><form method="post" data-confirm="Open the system as <?= e($u['full_name']) ?>? (to see what they see)"><?= csrf() ?><input type="hidden" name="do" value="acc_loginas"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-sm btn-outline-dark" title="Login as this user"><i class="bi bi-box-arrow-in-right"></i></button></form><?php endif; ?>
</div><div class="collapse mt-2" id="rp<?= (int)$u['id'] ?>"><form method="post" class="small"><?= csrf() ?><input type="hidden" name="do" value="acc_reset"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><?= App\Services\Accounts::chooserHtml('d') ?><button class="btn btn-sm btn-dev">Set password</button></form></div></td></tr><?php endforeach; ?></tbody></table></div></div></div>
</div>
<?php if ($edit || $new): $x = $edit ?: []; ?>
<div class="col-lg-4"><div class="card"><div class="card-header"><?= $edit ? 'Edit account' : 'New account' ?></div><div class="card-body">
<form method="post" class="row g-2"><?= csrf() ?><input type="hidden" name="do" value="acc_save"><input type="hidden" name="id" value="<?= (int)($x['id'] ?? 0) ?>">
<?php f_input('full_name', 'Full name', $x['full_name'] ?? '', 'text', 'required', 'col-12'); f_input('username', 'Username', $x['username'] ?? '', 'text', 'required autocomplete="off"', 'col-12');
f_select('role_id', 'Role', $roles, $x['role_id'] ?? '', 'required', 'col-12'); f_input('email', 'Email', $x['email'] ?? '', 'email', '', 'col-12'); f_input('phone', 'Phone', $x['phone'] ?? '', 'text', '', 'col-12');
f_select('status', 'Status', ['active' => 'Active', 'disabled' => 'Disabled'], $x['status'] ?? 'active', '', 'col-12', null);
f_input('password', $edit ? 'New password (empty = keep)' : 'Password (empty = generate a strong one)', '', 'text', 'autocomplete="new-password"', 'col-12'); ?>
<div class="col-12 small text-muted">Min. 8 characters with letters and numbers. A generated password is shown once after saving. Students should normally be added from <a href="student_form.php">Add Student</a> so their fee plan is created.</div>
<div class="col-12 d-flex gap-2"><button class="btn btn-dev">Save account</button><a class="btn btn-light" href="?tab=accounts">Cancel</a></div></form></div></div></div><?php endif; ?>
</div>
