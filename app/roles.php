<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('roles.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    if ($do === 'save') {
        foreach (qa("SELECT id FROM roles WHERE slug NOT IN ('admin','developer')") as $r) {
            ex("DELETE FROM role_permissions WHERE role_id=?", [(int)$r['id']]);
            foreach (array_keys(all_perms()) as $p) if (!empty($_POST['p'][$r['id']][$p])) ex("INSERT INTO role_permissions (role_id,perm) VALUES (?,?)", [(int)$r['id'], $p]);
        }
        audit('roles_save'); flash('success', 'Rights saved.');
    } elseif ($do === 'add' && post('name') !== '') {
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '_', post('name'))) . '_' . substr(bin2hex(random_bytes(2)), 0, 3);
        ex("INSERT INTO roles (slug,name,is_system) VALUES (?,?,0)", [$slug, post('name')]); flash('success', 'Role added. Tick its rights below.');
    } elseif ($do === 'del') {
        $r = q1("SELECT * FROM roles WHERE id=?", [(int)post('id')]);
        if ($r && !$r['is_system'] && !qv("SELECT 1 FROM users WHERE role_id=?", [(int)$r['id']])) { ex("DELETE FROM roles WHERE id=?", [(int)$r['id']]); flash('success', 'Role deleted.'); }
        else flash('danger', 'Only custom roles without users can be deleted.');
    }
    redirect('app/roles.php');
}
$roles = qa("SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role_id=r.id) n FROM roles r WHERE r.slug<>'developer' ORDER BY r.id");
$has = []; foreach (qa("SELECT role_id, perm FROM role_permissions") as $x) $has[$x['role_id']][$x['perm']] = 1;
page_start('Roles & Rights'); ?>
<p class="text-muted">Choose what each type of user can do. <b>Administrator</b> always has all rights. Create extra roles (e.g. "Reception", "Exam Controller") if needed, then assign them to users in <a href="users.php">Users</a>.</p>
<form method="post"><?= csrf() ?><input type="hidden" name="do" value="save"><div class="card"><div class="table-responsive"><table class="table perm-table mb-0 align-middle"><thead><tr><th>Right</th>
<?php foreach ($roles as $r): ?><th class="text-center"><?= e($r['name']) ?><br><small class="text-muted"><?= $r['n'] ?> user(s)</small></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach (PERMS as $g => $list): ?><tr class="grp"><td colspan="<?= count($roles) + 1 ?>"><?= e($g) ?></td></tr>
<?php foreach ($list as $p => $label): ?><tr><td><?= e($label) ?><br><code class="small"><?= e($p) ?></code></td>
<?php foreach ($roles as $r): $adm = $r['slug'] === 'admin'; ?><td class="text-center"><input type="checkbox" class="form-check-input" name="p[<?= $r['id'] ?>][<?= e($p) ?>]" value="1" <?= ($adm || !empty($has[$r['id']][$p])) ? 'checked' : '' ?> <?= $adm ? 'disabled' : '' ?>></td><?php endforeach; ?></tr>
<?php endforeach; endforeach; ?></tbody></table></div><div class="card-body"><button class="btn btn-navy">Save rights</button></div></div></form>
<div class="row g-3 mt-1"><div class="col-md-5"><div class="card"><div class="card-header">Add custom role</div><div class="card-body"><form method="post" class="d-flex gap-2"><?= csrf() ?><input type="hidden" name="do" value="add"><input name="name" class="form-control" placeholder="Role name" required><button class="btn btn-teal">Add</button></form></div></div></div>
<div class="col-md-7"><div class="card"><div class="card-header">Custom roles</div><div class="card-body"><?php $c = 0; foreach ($roles as $r) if (!$r['is_system']) { $c++; ?>
<form method="post" class="d-inline" data-confirm="Delete this role?"><?= csrf() ?><input type="hidden" name="do" value="del"><input type="hidden" name="id" value="<?= $r['id'] ?>"><span class="badge bg-light text-dark border p-2"><?= e($r['name']) ?> <button class="btn btn-sm text-danger p-0 ms-1">✕</button></span></form> <?php } if (!$c) echo '<span class="text-muted">None yet.</span>'; ?></div></div></div></div>
<?php page_end();
