<?php
// Extra institutes (e.g. a Medical / Nursing wing): own name, logo, address, phone. Courses pick an institute.
require_once __DIR__ . '/../inc/bootstrap.php';
need('settings.manage');
$ready = inst_ready();
if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do'); $id = (int)post('id');
    try {
        if ($do === 'save') {
            if (post('name') === '') throw new RuntimeException('Institute name is required.');
            $logo = save_image('logo', 'logo', 500, true);
            $v = [post('name'), nul(post('short_name')), nul(post('tagline')), nul(post('address')), nul(post('phone')), nul(post('email')), nul(post('ntn'))];
            if ($id) {
                $old = q1("SELECT logo FROM institutes WHERE id=?", [$id]);
                ex("UPDATE institutes SET name=?,short_name=?,tagline=?,address=?,phone=?,email=?,ntn=?" . ($logo ? ",logo=?" : "") . " WHERE id=?", array_merge($v, $logo ? [$logo] : [], [$id]));
                if ($logo && $old) delete_upload($old['logo']);
            } else $id = (int)ex("INSERT INTO institutes (name,short_name,tagline,address,phone,email,ntn,logo) VALUES (?,?,?,?,?,?,?,?)", array_merge($v, [$logo]));
            audit('institute_save', post('name')); flash('success', 'Institute saved. Now open <a href="courses.php">Courses</a> and choose it for the courses that belong to it.');
        } elseif ($do === 'del') {
            if (qv("SELECT 1 FROM courses WHERE institute_id=?", [$id])) throw new RuntimeException('Some courses use this institute. Change those courses to another institute first.');
            $old = q1("SELECT logo FROM institutes WHERE id=?", [$id]); ex("DELETE FROM institutes WHERE id=?", [$id]); if ($old) delete_upload($old['logo']);
            audit('institute_del', (string)$id); flash('success', 'Institute deleted.');
        }
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
    redirect('app/institutes.php' . (isset($_GET['edit']) ? '' : ''));
}
$list = $ready ? qa("SELECT i.*, (SELECT COUNT(*) FROM courses WHERE institute_id=i.id) nc, (SELECT COUNT(*) FROM students s JOIN courses c ON c.id=s.course_id WHERE c.institute_id=i.id) ns FROM institutes i ORDER BY i.name") : [];
$e = $ready && isset($_GET['edit']) ? (q1("SELECT * FROM institutes WHERE id=?", [(int)$_GET['edit']]) ?: []) : null;
page_start('Institutes');
if (!$ready) echo "<div class='alert alert-danger'>Could not create the institutes table automatically (database user has no CREATE / ALTER right). Run <code>sql/update_v3_institutes.sql</code> in phpMyAdmin, then reload this page.</div>";
?>
<div class="alert alert-info"><b>How it works:</b> your main name and logo live in <a href="settings.php">Settings</a>. Add a second institute here (for example the medical wing) and choose it inside each course (<a href="courses.php">Courses &amp; Shifts</a>). Students of those courses get that name and logo on fee receipts, ID cards, admission form, emails and in their portal; trainers see it for their batches. Fees stay per course. Fields left empty here are taken from the main institute.</div>
<div class="row g-3"><div class="col-lg-7"><div class="card"><div class="card-header d-flex">Institutes <?php if ($ready): ?><a class="btn btn-sm btn-teal ms-auto" href="?edit=0">+ New institute</a><?php endif; ?></div><div class="card-body">
<div class="d-flex align-items-center gap-3 p-2 mb-2 border rounded bg-light"><?php if (S('logo')): ?><img src="<?= e(img(S('logo'))) ?>" style="height:44px;max-width:80px;object-fit:contain"><?php endif; ?><div class="flex-grow-1"><b><?= e(S('site_name')) ?></b> <span class="badge bg-primary">Main</span><br><small class="text-muted">Used for every course without an institute</small></div><a class="btn btn-sm btn-outline-primary" href="settings.php">Edit in Settings</a></div>
<?php foreach ($list as $i): ?><div class="d-flex align-items-center gap-3 p-2 mb-2 border rounded"><?php if ($i['logo']): ?><img src="<?= e(img($i['logo'])) ?>" style="height:44px;max-width:80px;object-fit:contain"><?php else: ?><span class="text-muted small" style="width:44px">no logo</span><?php endif; ?>
<div class="flex-grow-1"><b><?= e($i['name']) ?></b><br><small class="text-muted"><?= (int)$i['nc'] ?> courses · <?= (int)$i['ns'] ?> students<?= $i['phone'] ? ' · ' . e($i['phone']) : '' ?></small></div>
<a class="btn btn-sm btn-outline-primary" href="?edit=<?= $i['id'] ?>">Edit</a>
<form method="post" class="d-inline" data-confirm="Delete this institute?"><?= csrf() ?><input type="hidden" name="do" value="del"><input type="hidden" name="id" value="<?= $i['id'] ?>"><button class="btn btn-sm btn-outline-danger">✕</button></form></div><?php endforeach; ?>
<?php if ($ready && !$list): ?><div class="text-muted small">No second institute yet. Click "+ New institute".</div><?php endif; ?></div></div></div>
<div class="col-lg-5"><?php if ($e !== null): ?><div class="card"><div class="card-header"><?= $e ? 'Edit institute' : 'New institute' ?></div><div class="card-body"><form method="post" enctype="multipart/form-data" class="row g-3"><?= csrf() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int)($e['id'] ?? 0) ?>">
<?php f_input('name', 'Institute name (printed on slips / cards)', $e['name'] ?? '', 'text', 'required placeholder="e.g. XYZ Institute of Medical Sciences"', 'col-12'); f_input('short_name', 'Short name (portal sidebar)', $e['short_name'] ?? '', 'text', '', 'col-md-6'); f_input('phone', 'Phone', $e['phone'] ?? '', 'text', '', 'col-md-6');
f_input('tagline', 'Tagline (optional)', $e['tagline'] ?? '', 'text', '', 'col-12'); f_input('address', 'Address', $e['address'] ?? '', 'text', '', 'col-12'); f_input('email', 'Email', $e['email'] ?? '', 'email', '', 'col-md-6'); f_input('ntn', 'NTN (optional)', $e['ntn'] ?? '', 'text', '', 'col-md-6'); ?>
<div class="col-12"><label class="form-label">Logo (PNG / JPG)</label><?php if (!empty($e['logo'])): ?><div class="mb-1"><img src="<?= e(img($e['logo'])) ?>" style="max-height:60px"></div><?php endif; ?><input type="file" name="logo" class="form-control" accept="image/*"></div>
<div class="col-12"><button class="btn btn-navy">Save institute</button> <a class="btn btn-light" href="institutes.php">Cancel</a></div></form></div></div><?php endif; ?></div></div>
<?php page_end();
