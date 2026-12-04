<?php /** Course detail page (SEO landing page). Vars: $c, $others */ $inst = max(1, (int)$c['installments']); ?>
<section class="page-head"><div class="container"><nav aria-label="breadcrumb" class="small mb-2"><a href="<?= BASE_URL ?>" class="text-white-50">Home</a> <span class="text-white-50">/</span> <a href="<?= BASE_URL ?>#courses" class="text-white-50">Courses</a></nav>
<h1><?= e($c['name']) ?></h1><p><?= e(S('site_name')) ?><?= $c['cat_name'] ? ' · ' . e($c['cat_name']) : '' ?></p></div></section>
<section class="sec pt-4"><div class="container"><div class="row g-4">
<div class="col-lg-8"><div class="form-card">
  <?php if ($c['image']): ?><img src="<?= e(img($c['image'])) ?>" alt="<?= e($c['name']) ?>" class="img-fluid rounded mb-3 w-100" style="max-height:360px;object-fit:cover"><?php endif; ?>
  <h2 class="h4">About this course</h2>
  <p><?= $c['description'] ? nl2br(e($c['description'])) : e($c['name'] . ' is offered at ' . S('site_name') . '. Contact the office for the full outline.') ?></p>
  <div class="row g-3 my-2">
    <?php foreach ([['bi-clock', 'Duration', $c['duration'] ?: '—'], ['bi-sun', 'Timings / shifts', $c['shifts'] ?: 'Ask office'], ['bi-wallet2', 'Fee', (float)$c['total_fee'] > 0 ? cur() . ' ' . money($c['total_fee']) . ((float)($c['admission_fee'] ?? 0) > 0 ? ' (admission ' . money($c['admission_fee']) . ')' : '') : 'Contact for fee'], ['bi-calendar-check', 'Installments', $inst > 1 ? "$inst easy installments" : 'One payment']] as [$ic, $l, $v]): ?>
    <div class="col-6 col-md-3"><div class="feat h-100"><i class="bi <?= $ic ?>"></i><b><?= e($l) ?></b><span><?= e($v) ?></span></div></div><?php endforeach; ?>
  </div>
  <?php if ($c['open']): ?><a class="btn btn-site btn-lg" href="<?= BASE_URL ?>apply.php?course=<?= (int)$c['id'] ?>"><i class="bi bi-pencil-square"></i> Apply for <?= e($c['name']) ?></a>
  <?php else: ?><div class="alert alert-warning mb-0">Admission for this course is closed right now. <?php if (S('phone')): ?>Call <a href="tel:<?= e(S('phone')) ?>"><?= e(S('phone')) ?></a> for the next batch.<?php endif; ?></div><?php endif; ?>
</div></div>
<div class="col-lg-4"><div class="side-card"><h2 class="h5"><i class="bi bi-info-circle"></i> Admission</h2><ol><li>Apply online (2 minutes).</li><li>The office calls you to confirm timing and fee plan.</li><li>Pay the first installment, get your student login &amp; ID card.</li></ol>
<?php if (S('whatsapp')): ?><a class="btn btn-success w-100" target="_blank" rel="noopener" href="<?= e(\App\Services\WhatsApp::link(S('whatsapp'), 'Assalam-o-Alaikum, I want information about the ' . $c['name'] . ' course.')) ?>"><i class="bi bi-whatsapp"></i> Ask on WhatsApp</a><?php endif; ?></div>
<?php if ($others): ?><div class="side-card mt-3"><h2 class="h6">Other courses</h2><ul class="list-unstyled mb-0"><?php foreach ($others as $o): ?><li class="mb-1"><a href="<?= e($o['url']) ?>"><?= e($o['name']) ?></a></li><?php endforeach; ?></ul></div><?php endif; ?></div>
</div></div></section>
