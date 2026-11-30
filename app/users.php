<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$me = need('users.manage');
function role_is_trainer(int $rid): bool { return (bool)qv("SELECT 1 FROM roles r LEFT JOIN role_permissions p ON p.role_id=r.id AND p.perm='trainer.portal' WHERE r.id=? AND (r.slug='trainer' OR p.perm IS NOT NULL)", [$rid]); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do'); $id = (int)post('id');
    try {
        $devRole = (int)qv("SELECT id FROM roles WHERE slug='developer'");
        if (!is_dev() && $id && $devRole && (int)qv("SELECT role_id FROM users WHERE id=?", [$id]) === $devRole) throw new RuntimeException('This account is managed by the Developer.');
        if (!is_dev() && $devRole && (int)post('role_id') === $devRole) throw new RuntimeException('Only the Developer can create Developer accounts.');
        if ($do === 'toggle') {
            if ($id === (int)$me['id']) throw new RuntimeException('You cannot disable your own account.');
            ex("UPDATE users SET status=IF(status='active','disabled','active') WHERE id=?", [$id]); audit('user_toggle', "#$id"); flash('success', 'Status updated.');
        } else {
            $un = post('username'); $rid = (int)post('role_id'); $pw = $_POST['password'] ?? ''; $gen = false;
            if (!preg_match('/^[A-Za-z0-9_.@-]{3,50}$/', $un)) throw new RuntimeException('Username: 3-50 characters, letters/numbers/. _ - @');
            if (post('full_name') === '' || !$rid) throw new RuntimeException('Name and role are required.');
            if (qv("SELECT 1 FROM users WHERE username=? AND id<>?", [$un, $id])) throw new RuntimeException('Username already taken.');
            if ($id === (int)$me['id'] && q1("SELECT slug FROM roles WHERE id=?", [$rid])['slug'] !== 'admin') throw new RuntimeException('You cannot remove your own admin role.');
            if (!$id && $pw === '') { $pw = substr(bin2hex(random_bytes(5)), 0, 10); $gen = true; }
            if ($pw !== '' && strlen($pw) < 8) throw new RuntimeException('Password must be at least 8 characters.');
            $photo = save_image('photo', 'users', 600, false, 0.78);
            if ($id) {
                ex("UPDATE users SET username=?,full_name=?,email=?,phone=?,role_id=?" . ($pw !== '' ? ",password=?" : "") . ($photo ? ",photo=?" : "") . " WHERE id=?",
                   array_merge([$un, post('full_name'), nul(post('email')), nul(post('phone')), $rid], $pw !== '' ? [password_hash($pw, PASSWORD_DEFAULT)] : [], $photo ? [$photo] : [], [$id]));
            } else {
                $id = (int)ex("INSERT INTO users (username,full_name,email,phone,role_id,password,photo) VALUES (?,?,?,?,?,?,?)", [$un, post('full_name'), nul(post('email')), nul(post('phone')), $rid, password_hash($pw, PASSWORD_DEFAULT), $photo]);
            }
            if (role_is_trainer($rid)) {
                $pt = in_array(post('pay_type'), ['percentage', 'fixed', 'none']) ? post('pay_type') : 'none'; $pv = min(max((float)post('pay_value'), 0), $pt === 'percentage' ? 100 : 99999999);
                ex("INSERT INTO trainers (user_id,qualification,specialization,cnic,pay_type,pay_value) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE qualification=VALUES(qualification),specialization=VALUES(specialization),cnic=VALUES(cnic),pay_type=VALUES(pay_type),pay_value=VALUES(pay_value)",
                   [$id, nul(post('qualification')), nul(post('specialization')), nul(post('cnic')), $pt, (float)$pv]);
            }
            audit('user_save', $un);
            $msg = 'User saved.' . ($gen ? " Login: <b>" . e($un) . "</b> / Password: <b>" . e($pw) . "</b> (shown once)" : '');
            if (post('send_mail') && post('email') && $pw !== '') { $ok = send_mail(post('email'), 'Your login details', mail_wrap('Account created', "<p>Dear " . e(post('full_name')) . ",</p><p>Login: <a href='" . e(site_url() . 'login.php') . "'>" . e(site_url() . 'login.php') . "</a><br>Username: <b>" . e($un) . "</b><br>Password: <b>" . e($pw) . "</b></p><p>Please change your password after login.</p>")); $msg .= $ok ? ' Email sent.' : ' (Email could not be sent — check Settings > Email.)'; }
            flash('success', $msg);
        }
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
    redirect('app/users.php');
}
$roles = array_column(qa("SELECT id,name FROM roles WHERE slug<>'student'" . (is_dev() ? '' : " AND slug<>'developer'") . " ORDER BY id"), 'name', 'id');
$edit = isset($_GET['id']) ? q1("SELECT u.*, t.qualification,t.specialization,t.cnic,t.pay_type,t.pay_value FROM users u LEFT JOIN trainers t ON t.user_id=u.id WHERE u.id=?", [(int)$_GET['id']]) : null;
if ($edit && !is_dev() && (int)$edit['role_id'] === (int)qv("SELECT id FROM roles WHERE slug='developer'")) $edit = null;   // developer accounts are private
$users = qa("SELECT u.*, r.name role_name, t.pay_type, t.pay_value FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN trainers t ON t.user_id=u.id WHERE r.slug<>'student'" . (is_dev() ? '' : " AND r.slug<>'developer'") . " ORDER BY u.status, r.id, u.full_name");
$trainerRoles = array_column(qa("SELECT DISTINCT r.id FROM roles r LEFT JOIN role_permissions p ON p.role_id=r.id AND p.perm='trainer.portal' WHERE r.slug='trainer' OR p.perm IS NOT NULL"), 'id');
page_start('Users & Trainers'); ?>
<div class="row g-3"><div class="col-lg-8"><div class="card"><div class="card-header d-flex">Staff, finance, collectors & trainers <a class="btn btn-sm btn-teal ms-auto" href="?id=0">+ New user</a></div><div class="card-body">
<?php table_open(['Name', 'Username', 'Role', 'Contact', 'Pay', 'Status', '']); foreach ($users as $x): ?>
<tr><td><?= e($x['full_name']) ?></td><td><code><?= e($x['username']) ?></code></td><td><?= e($x['role_name']) ?></td><td><?= e($x['email']) ?><br><small><?= e($x['phone']) ?></small></td>
<td><?= $x['pay_type'] === 'percentage' ? (float)$x['pay_value'] . '% of fees' : ($x['pay_type'] === 'fixed' ? cur() . ' ' . money($x['pay_value']) . '/mo' : '—') ?></td><td><?= badge_status($x['status']) ?></td>
<td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="?id=<?= $x['id'] ?>">Edit</a>
<form method="post" class="d-inline"><?= csrf() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn btn-sm btn-outline-<?= $x['status'] === 'active' ? 'danger' : 'success' ?>"><?= $x['status'] === 'active' ? 'Disable' : 'Enable' ?></button></form></td></tr>
<?php endforeach; table_close(); ?></div></div></div>
<?php if ($edit !== null || isset($_GET['id'])): $x = $edit ?: []; ?>
<div class="col-lg-4"><div class="card"><div class="card-header"><?= $edit ? 'Edit user' : 'New user' ?></div><div class="card-body"><form method="post" enctype="multipart/form-data" class="row g-3"><?= csrf() ?><input type="hidden" name="id" value="<?= (int)($x['id'] ?? 0) ?>">
<?php f_input('full_name', 'Full name', $x['full_name'] ?? '', 'text', 'required', 'col-12'); f_input('username', 'Username', $x['username'] ?? '', 'text', 'required', 'col-md-6'); f_select('role_id', 'Role', $roles, $x['role_id'] ?? '', 'required id="roleSel"', 'col-md-6');
f_input('email', 'Email', $x['email'] ?? '', 'email', '', 'col-md-6'); f_input('phone', 'Phone', $x['phone'] ?? '', 'text', '', 'col-md-6');
f_input('password', $edit ? 'New password (leave blank to keep)' : 'Password (blank = auto-generate)', '', 'text', 'autocomplete="off"', 'col-12'); f_input('photo', 'Photo', '', 'file', 'accept="image/*"', 'col-12'); ?>
<div id="trainerBox" class="row g-3 m-0 p-0" style="display:none"><div class="col-12"><hr class="my-1"><b>Trainer details</b></div>
<?php f_input('qualification', 'Qualification', $x['qualification'] ?? '', 'text', '', 'col-12'); f_input('specialization', 'Specialization', $x['specialization'] ?? '', 'text', '', 'col-12'); f_input('cnic', 'CNIC', $x['cnic'] ?? '', 'text', '', 'col-12');
f_select('pay_type', 'Payment type', ['none' => 'Not set', 'percentage' => 'Percentage of fees (his students)', 'fixed' => 'Fixed monthly salary'], $x['pay_type'] ?? 'none', '', 'col-md-7', null); f_input('pay_value', 'Value (% or amount)', $x['pay_value'] ?? 0, 'number', 'step="0.01" min="0"', 'col-md-5'); ?></div>
<div class="col-12"><div class="form-check"><input type="checkbox" class="form-check-input" name="send_mail" value="1" id="sm"><label class="form-check-label" for="sm">Email login details to user</label></div></div>
<div class="col-12"><button class="btn btn-navy">Save</button> <a class="btn btn-light" href="users.php">Cancel</a></div></form></div></div></div><?php endif; ?></div>
<?php page_end("<script>var tr=" . json_encode(array_map('intval', $trainerRoles)) . ";function t(){var s=document.getElementById('roleSel');if(s)document.getElementById('trainerBox').style.display=tr.indexOf(+s.value)>-1?'flex':'none'}var rs=document.getElementById('roleSel');if(rs){rs.addEventListener('change',t);t()}</script>");
