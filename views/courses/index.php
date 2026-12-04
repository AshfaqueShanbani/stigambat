<?php /** Courses & Shifts. Vars: $courses, $cats, $shifts, $e (course being edited, [] = new, null = none), $eShifts, $instOn */
$icons = ['bi-laptop', 'bi-heart-pulse', 'bi-tools', 'bi-lightning-charge', 'bi-palette', 'bi-graph-up', 'bi-code-slash', 'bi-camera'];
$totalStu = array_sum(array_map(fn($c) => (int)$c['n'], $courses)); $openN = count(array_filter($courses, fn($c) => $c['admission_open'] && $c['status'] === 'active'));
?>
<?php if (S('admissions_open', '1') !== '1'): ?><div class="alert alert-danger d-flex flex-wrap align-items-center gap-2"><i class="bi bi-exclamation-triangle-fill fs-4"></i><div><b>Website admissions are switched OFF for all courses.</b> The website shows "Admission Closed" everywhere.</div>
<form method="post" class="ms-auto"><?= csrf() ?><input type="hidden" name="do" value="master_on"><button class="btn btn-success">Turn ON now</button></form></div><?php endif; ?>

<div class="row g-2 mb-3">
<?php foreach ([['Courses', count($courses), 'bi-journal-bookmark-fill', 'bg-n'], ['Admission open', $openN, 'bi-door-open-fill', 'bg-g'], ['Active students', $totalStu, 'bi-people-fill', 'bg-t'], ['Shifts', count($shifts), 'bi-clock-fill', 'bg-o']] as [$l, $v, $ic, $bg]): ?>
<div class="col-6 col-lg-3"><div class="stat"><div class="ic <?= $bg ?>"><i class="bi <?= $ic ?>"></i></div><div><div class="v"><?= (int)$v ?></div><div class="l"><?= e($l) ?></div></div></div></div><?php endforeach; ?>
</div>

<?php if ($e !== null): ?>
<div class="card mb-3 border-teal"><div class="card-header d-flex"><span><i class="bi bi-pencil-square"></i> <?= $e ? 'Edit course: ' . e($e['name']) : 'New course' ?></span><a class="ms-auto btn-close" href="courses.php" aria-label="Close"></a></div><div class="card-body">
<form method="post" enctype="multipart/form-data" class="row g-3"><?= csrf() ?><input type="hidden" name="do" value="course_save"><input type="hidden" name="id" value="<?= (int)($e['id'] ?? 0) ?>">
<?php f_input('name', 'Course name', $e['name'] ?? '', 'text', 'required', 'col-md-6');
f_select('category_id', 'Category', array_column($cats, 'name', 'id'), $e['category_id'] ?? '', '', 'col-md-3');
f_select('status', 'Status', ['active' => 'Active', 'inactive' => 'Inactive'], $e['status'] ?? 'active', '', 'col-md-3', null);
if ($instOn) f_select('institute_id', 'Institute (name + logo on slip, ID card, form)', array_column(institutes(), 'name', 'id'), $e['institute_id'] ?? '', '', 'col-md-6', 'Main institute (' . S('site_name') . ')');
f_input('duration', 'Duration', $e['duration'] ?? '', 'text', 'placeholder="6 Months"', 'col-6 col-md-3'); f_input('total_fee', 'Total fee (' . cur() . ')', $e['total_fee'] ?? 0, 'number', 'step="1" min="0"', 'col-6 col-md-3');
f_input('admission_fee', 'Admission fee (part of total)', $e['admission_fee'] ?? 0, 'number', 'step="1" min="0"', 'col-6 col-md-3'); f_input('installments', 'Tuition installments', $e['installments'] ?? 1, 'number', 'min="1" max="60"', 'col-6 col-md-3');
f_input('admission_start', 'Admission starts (optional)', $e['admission_start'] ?? '', 'date', '', 'col-6 col-md-3'); f_input('admission_end', 'Admission ends (optional)', $e['admission_end'] ?? '', 'date', '', 'col-6 col-md-3');
f_check('admission_open', 'Admission open (Apply button on website)', !isset($e['admission_open']) || $e['admission_open'], 'col-md-6'); ?>
<div class="col-md-6"><label class="form-label">Shifts available</label><div class="d-flex flex-wrap gap-2"><?php foreach ($shifts as $s): ?><label class="chip"><input type="checkbox" class="form-check-input m-0" name="shifts[]" value="<?= (int)$s['id'] ?>" <?= in_array($s['id'], $eShifts) ? 'checked' : '' ?>> <?= e($s['name']) ?></label><?php endforeach; ?></div></div>
<?php f_input('image', 'Course image (website)', '', 'file', 'accept="image/*"', 'col-md-6'); f_area('description', 'Description (shown on website + Google)', $e['description'] ?? '', 3); ?>
<div class="col-12 d-flex gap-2"><button class="btn btn-navy"><i class="bi bi-check2"></i> Save course</button><a class="btn btn-light" href="courses.php">Cancel</a></div></form></div></div>
<?php endif; ?>

<div class="row g-3">
<div class="col-xl-9">
 <div class="d-flex flex-wrap gap-2 mb-3 align-items-center"><div class="input-group input-group-sm" style="max-width:320px"><span class="input-group-text"><i class="bi bi-search"></i></span><input id="cSearch" class="form-control" placeholder="Search courses"></div>
  <div class="btn-group btn-group-sm" id="cFilter"><button class="btn btn-navy" data-f="all">All</button><button class="btn btn-outline-secondary" data-f="open">Admission open</button><button class="btn btn-outline-secondary" data-f="closed">Closed</button><button class="btn btn-outline-secondary" data-f="inactive">Inactive</button></div>
  <a class="btn btn-sm btn-teal ms-auto" href="?edit=0"><i class="bi bi-plus-lg"></i> New course</a></div>
 <div class="row g-3" id="cGrid">
 <?php foreach ($courses as $i => $c): $why = course_closed_reason($c); $st = $c['status'] === 'inactive' ? 'inactive' : ($c['admission_open'] ? 'open' : 'closed'); ?>
  <div class="col-md-6 col-xxl-4 c-item" data-st="<?= $st ?>" data-name="<?= e(mb_strtolower($c['name'] . ' ' . $c['cat'])) ?>"><div class="course-card <?= $st === 'inactive' ? 'is-off' : '' ?>">
   <div class="cc-top"><?php if ($c['image']): ?><img src="<?= e(img($c['image'])) ?>" alt="" loading="lazy"><?php else: ?><div class="cc-ph ph<?= $i % 4 ?>"><i class="bi <?= $icons[$i % count($icons)] ?>"></i></div><?php endif; ?>
    <span class="cc-badge <?= $why ? 'off' : 'on' ?>"><?= $why ? 'Closed' : 'Admission open' ?></span></div>
   <div class="cc-body"><div class="d-flex gap-1 flex-wrap mb-1"><?php if ($c['cat']): ?><span class="badge bg-light text-dark border"><?= e($c['cat']) ?></span><?php endif; ?><?php if ($instOn && !empty($c['institute_id'])): ?><span class="badge bg-warning text-dark"><?= e(inst_name((int)$c['institute_id'])) ?></span><?php endif; ?><?= $c['status'] === 'inactive' ? badge_status('inactive') : '' ?></div>
    <h3 class="cc-title"><?= e($c['name']) ?></h3>
    <div class="cc-meta"><?php if ($c['duration']): ?><span><i class="bi bi-clock"></i> <?= e($c['duration']) ?></span><?php endif; ?><span><i class="bi bi-people"></i> <?= (int)$c['n'] ?> students</span><?php if ($c['shift_names']): ?><span><i class="bi bi-sun"></i> <?= e($c['shift_names']) ?></span><?php endif; ?></div>
    <div class="cc-fee"><b><?= e(cur()) ?> <?= money($c['total_fee']) ?></b> <small class="text-muted">· <?= (int)$c['installments'] ?> installment<?= (int)$c['installments'] > 1 ? 's' : '' ?></small></div>
    <?php if ((float)($c['admission_fee'] ?? 0) > 0): ?><div class="small text-muted mb-1">Admission <?= money($c['admission_fee']) ?> + tuition <?= money((float)$c['total_fee'] - (float)$c['admission_fee']) ?></div><?php endif; ?>
    <div class="small <?= $why ? 'text-danger' : 'text-success' ?> mb-2"><i class="bi bi-globe"></i> <?= $why ? 'Website: ' . e($why) : 'Website: Apply button shown' ?></div>
    <div class="d-flex gap-2 flex-wrap mt-auto">
     <form method="post"><?= csrf() ?><input type="hidden" name="do" value="admission"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm <?= $c['admission_open'] ? 'btn-success' : 'btn-outline-secondary' ?>" title="Switch admission open / closed"><i class="bi bi-toggle-<?= $c['admission_open'] ? 'on' : 'off' ?>"></i> <?= $c['admission_open'] ? 'Open' : 'Closed' ?></button></form>
     <a class="btn btn-sm btn-outline-primary" href="?edit=<?= (int)$c['id'] ?>"><i class="bi bi-pencil"></i> Edit</a>
     <a class="btn btn-sm btn-outline-secondary" href="students.php?course=<?= (int)$c['id'] ?>&status=active"><i class="bi bi-people"></i> Students</a>
     <form method="post" class="ms-auto" data-confirm="Delete this course?"><?= csrf() ?><input type="hidden" name="do" value="course_del"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button></form>
    </div></div></div></div>
 <?php endforeach; ?>
 <?php if (!$courses): ?><div class="col-12"><div class="card"><div class="card-body text-center text-muted py-5">No courses yet. <a href="?edit=0">Add the first course</a>.</div></div></div><?php endif; ?>
 </div>
</div>
<div class="col-xl-3">
 <div class="card mb-3"><div class="card-header"><i class="bi bi-tags"></i> Categories</div><div class="card-body"><div class="d-flex flex-wrap gap-2 mb-2"><?php foreach ($cats as $c): ?>
  <form method="post" data-confirm="Delete category? Its courses stay but become uncategorized."><?= csrf() ?><input type="hidden" name="do" value="cat_del"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><span class="chip"><?= e($c['name']) ?> <small class="text-muted">(<?= (int)$c['n'] ?>)</small><button class="btn btn-sm p-0 text-danger border-0" title="Delete"><i class="bi bi-x-lg"></i></button></span></form><?php endforeach; ?>
  <?php if (!$cats): ?><small class="text-muted">No categories yet (e.g. IT, Medical).</small><?php endif; ?></div>
  <form method="post" class="input-group input-group-sm"><?= csrf() ?><input type="hidden" name="do" value="cat_add"><input name="name" class="form-control" placeholder="New category" required><button class="btn btn-teal">Add</button></form></div></div>
 <div class="card"><div class="card-header"><i class="bi bi-clock"></i> Shifts</div><div class="card-body"><div class="d-flex flex-wrap gap-2 mb-2"><?php foreach ($shifts as $s): ?>
  <form method="post" data-confirm="Delete shift?"><?= csrf() ?><input type="hidden" name="do" value="shift_del"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><span class="chip"><?= e($s['name']) ?><button class="btn btn-sm p-0 text-danger border-0" title="Delete"><i class="bi bi-x-lg"></i></button></span></form><?php endforeach; ?></div>
  <form method="post" class="input-group input-group-sm"><?= csrf() ?><input type="hidden" name="do" value="shift_add"><input name="name" class="form-control" placeholder="New shift" required><button class="btn btn-teal">Add</button></form></div></div>
</div></div>
<script>(function(){var q=document.getElementById('cSearch'),f='all';function run(){var t=(q.value||'').toLowerCase();document.querySelectorAll('.c-item').forEach(function(i){i.style.display=(f==='all'||i.dataset.st===f)&&i.dataset.name.indexOf(t)>-1?'':'none'})}
q.addEventListener('input',run);document.querySelectorAll('#cFilter button').forEach(function(b){b.addEventListener('click',function(){document.querySelectorAll('#cFilter button').forEach(function(x){x.className='btn btn-outline-secondary'});b.className='btn btn-navy';f=b.dataset.f;run()})});})();</script>
