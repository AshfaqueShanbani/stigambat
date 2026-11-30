<?php /** Custom website page. Vars: $p */ ?>
<section class="page-head"><div class="container"><nav aria-label="breadcrumb" class="small mb-2"><a href="<?= BASE_URL ?>" class="text-white-50">Home</a> <span class="text-white-50">/</span> <span class="text-white-50"><?= e($p['title']) ?></span></nav><h1><?= e($p['title']) ?></h1></div></section>
<section class="sec pt-4"><div class="container"><div class="row g-4">
<div class="col-lg-8"><article class="form-card page-content">
 <?php if ($p['image']): ?><img src="<?= e(img($p['image'])) ?>" alt="<?= e($p['title']) ?>" class="img-fluid rounded mb-3 w-100" style="max-height:380px;object-fit:cover"><?php endif; ?>
 <?= App\Services\Markup::render($p['content']) ?: '<p class="text-muted">This page will be updated soon.</p>' ?>
 <p class="small text-muted mt-4 mb-0">Last updated <?= dfmt($p['updated_at'] ?: $p['created_at']) ?></p>
</article></div>
<div class="col-lg-4"><div class="side-card"><h2 class="h5"><i class="bi bi-mortarboard"></i> <?= e(S('site_name')) ?></h2><p class="small"><?= e(S('tagline')) ?></p>
 <a href="<?= BASE_URL ?>apply.php" class="btn btn-site w-100 mb-2">Apply online</a><a href="<?= BASE_URL ?>#courses" class="btn btn-light w-100">See all courses</a>
 <?php if (S('phone')): ?><div class="small mt-3"><i class="bi bi-telephone"></i> <a href="tel:<?= e(S('phone')) ?>"><?= e(S('phone')) ?></a></div><?php endif; ?>
 <?php if (S('whatsapp') && ($wa = App\Services\WhatsApp::link(S('whatsapp'), 'Assalam-o-Alaikum, I have a question about: ' . $p['title']))): ?><div class="small mt-1"><i class="bi bi-whatsapp"></i> <a href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp us</a></div><?php endif; ?></div>
 <?php $more = array_filter(App\Models\Page::links('footer'), fn($x) => $x['id'] != $p['id']); if ($more): ?><div class="side-card mt-3"><h2 class="h6">More information</h2><ul class="list-unstyled mb-0"><?php foreach ($more as $x): ?><li class="mb-1"><a href="<?= BASE_URL ?>page/<?= e($x['slug']) ?>"><?= e($x['title']) ?></a></li><?php endforeach; ?></ul></div><?php endif; ?></div>
</div></div></section>
