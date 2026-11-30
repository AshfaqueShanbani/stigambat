<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('content.manage');
$tab = $_GET['tab'] ?? 'gallery';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    try {
        if ($do === 'g_add') { $f = save_image('image', 'gallery', 1400); if (!$f) throw new RuntimeException('Choose an image.'); ex("INSERT INTO gallery (title,image,category) VALUES (?,?,?)", [nul(post('title')), $f, nul(post('category'))]); }
        elseif ($do === 'g_del') { if ($g = q1("SELECT image FROM gallery WHERE id=?", [(int)post('id')])) { delete_upload($g['image']); ex("DELETE FROM gallery WHERE id=?", [(int)post('id')]); } }
        elseif ($do === 's_save') { if (post('student_name') === '' || post('story') === '') throw new RuntimeException('Name and story are required.'); $f = save_image('photo', 'stories', 500);
            ex("INSERT INTO stories (student_name,course_name,story,photo,published) VALUES (?,?,?,?,?)", [post('student_name'), nul(post('course_name')), post('story'), $f, !empty($_POST['published']) ? 1 : 0]); }
        elseif ($do === 's_toggle') { ex("UPDATE stories SET published=1-published WHERE id=?", [(int)post('id')]); }
        elseif ($do === 's_del') { if ($g = q1("SELECT photo FROM stories WHERE id=?", [(int)post('id')])) { delete_upload($g['photo']); ex("DELETE FROM stories WHERE id=?", [(int)post('id')]); } }
        elseif ($do === 'n_add') { if (post('title') === '') throw new RuntimeException('Title required.'); ex("INSERT INTO announcements (title,body,show_on_site) VALUES (?,?,?)", [post('title'), nul(post('body')), !empty($_POST['show_on_site']) ? 1 : 0]); }
        elseif ($do === 'n_del') { ex("DELETE FROM announcements WHERE id=?", [(int)post('id')]); }
        flash('success', 'Saved.');
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
    redirect('app/content.php?tab=' . $tab);
}
page_start('Website Content'); ?>
<ul class="nav nav-pills mb-3"><?php foreach (['gallery' => 'Gallery', 'stories' => 'Success stories', 'notices' => 'Notices / News'] as $k => $l): ?><li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="?tab=<?= $k ?>"><?= $l ?></a></li><?php endforeach; ?></ul>
<?php if ($tab === 'gallery'): $g = qa("SELECT * FROM gallery ORDER BY id DESC"); ?>
<div class="card mb-3"><div class="card-body"><form method="post" enctype="multipart/form-data" class="row g-2 align-items-end"><?= csrf() ?><input type="hidden" name="do" value="g_add"><?php f_input('image', 'Image (any size — auto-resized)', '', 'file', 'accept="image/*" required', 'col-md-4'); f_input('title', 'Caption', '', 'text', '', 'col-md-4'); f_input('category', 'Category', '', 'text', 'placeholder="Events, Labs, Convocation"', 'col-md-2'); ?><div class="col-md-2"><button class="btn btn-teal w-100">Upload</button></div></form></div></div>
<div class="row g-3"><?php foreach ($g as $x): ?><div class="col-6 col-md-3"><div class="card"><img src="<?= e(img($x['image'])) ?>" style="height:150px;object-fit:cover" class="card-img-top"><div class="card-body p-2 small"><?= e($x['title']) ?> <form method="post" class="float-end" data-confirm="Delete image?"><?= csrf() ?><input type="hidden" name="do" value="g_del"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn btn-sm text-danger p-0">✕</button></form></div></div></div><?php endforeach; ?></div>
<?php elseif ($tab === 'stories'): $st = qa("SELECT * FROM stories ORDER BY id DESC"); ?>
<div class="row g-3"><div class="col-lg-4"><div class="card"><div class="card-header">Add success story</div><div class="card-body"><form method="post" enctype="multipart/form-data" class="row g-2"><?= csrf() ?><input type="hidden" name="do" value="s_save"><?php f_input('student_name', 'Student name', '', 'text', 'required', 'col-12'); f_input('course_name', 'Course / Job now', '', 'text', '', 'col-12'); f_area('story', 'Story', '', 4); f_input('photo', 'Photo', '', 'file', 'accept="image/*"', 'col-12'); f_check('published', 'Show on website', true, 'col-12'); ?><div class="col-12"><button class="btn btn-navy">Save</button></div></form></div></div></div>
<div class="col-lg-8"><?php foreach ($st as $x): ?><div class="card mb-2"><div class="card-body d-flex gap-3"><?php if ($x['photo']): ?><img src="<?= e(img($x['photo'])) ?>" style="width:70px;height:70px;object-fit:cover" class="rounded-circle"><?php endif; ?><div><b><?= e($x['student_name']) ?></b> <small class="text-muted"><?= e($x['course_name']) ?></small> <?= $x['published'] ? '' : badge_status('draft') ?><div class="small"><?= e(mb_strimwidth($x['story'], 0, 200, '…')) ?></div></div>
<div class="ms-auto text-nowrap"><form method="post" class="d-inline"><?= csrf() ?><input type="hidden" name="do" value="s_toggle"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn btn-sm btn-outline-secondary"><?= $x['published'] ? 'Hide' : 'Show' ?></button></form> <form method="post" class="d-inline" data-confirm="Delete story?"><?= csrf() ?><input type="hidden" name="do" value="s_del"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn btn-sm btn-outline-danger">✕</button></form></div></div></div><?php endforeach; ?></div></div>
<?php else: $nn = qa("SELECT * FROM announcements ORDER BY id DESC"); ?>
<div class="row g-3"><div class="col-lg-4"><div class="card"><div class="card-header">New notice</div><div class="card-body"><form method="post" class="row g-2"><?= csrf() ?><input type="hidden" name="do" value="n_add"><?php f_input('title', 'Title', '', 'text', 'required', 'col-12'); f_area('body', 'Details', '', 3); f_check('show_on_site', 'Show on website (also in student portal)', true, 'col-12'); ?><div class="col-12"><button class="btn btn-navy">Publish</button></div></form></div></div></div>
<div class="col-lg-8"><?php foreach ($nn as $x): ?><div class="card mb-2"><div class="card-body d-flex"><div><b><?= e($x['title']) ?></b> <small class="text-muted"><?= dfmt($x['created_at']) ?></small><div class="small"><?= e($x['body']) ?></div></div><form method="post" class="ms-auto" data-confirm="Delete?"><?= csrf() ?><input type="hidden" name="do" value="n_del"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn btn-sm btn-outline-danger">✕</button></form></div></div><?php endforeach; ?></div></div><?php endif; ?>
<?php page_end();
