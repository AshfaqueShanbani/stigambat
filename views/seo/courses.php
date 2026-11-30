<?= App\Core\View::render('seo/_nav', ['tabs' => $tabs, 'tab' => $tab]) ?>
<div class="alert alert-light border small"><i class="bi bi-lightbulb text-warning"></i> Every course has its own page on Google. Write <b>at least 2–3 sentences</b>: what students learn, duration, timings, jobs after the course, and the city name. Example title: <i>“DIT Course in <?= e(S('city', 'Gambat')) ?> — 1 Year Diploma | <?= e(S('site_short', S('site_name'))) ?>”</i></div>
<?php foreach ($courses as $c): $m = $c['meta']; $len = mb_strlen(trim((string)$c['description'])); $id = 'c' . (int)$c['id']; ?>
<div class="card mb-3" id="<?= $id ?>"><div class="card-header"><b><?= e($c['name']) ?></b> <?= $c['status'] !== 'active' ? badge_status('inactive') : '' ?>
 <span class="badge <?= $len >= 120 ? 'bg-success' : ($len ? 'bg-warning text-dark' : 'bg-danger') ?>"><?= $len >= 120 ? 'Good description' : ($len ? 'Description too short' : 'No description') ?></span>
 <a class="small ms-auto" target="_blank" href="<?= e($c['url']) ?>">View page <i class="bi bi-box-arrow-up-right"></i></a></div><div class="card-body">
<form method="post" class="row g-2"><?= csrf() ?><input type="hidden" name="do" value="meta"><input type="hidden" name="k" value="course:<?= (int)$c['id'] ?>">
 <div class="col-lg-6"><label class="form-label small mb-1">Course description (shown on the website)</label><textarea name="course_description" rows="5" class="form-control form-control-sm" data-count="600"><?= e($c['description']) ?></textarea><span class="cnt small"></span></div>
 <div class="col-lg-6 row g-2 m-0 p-0">
  <div class="col-12"><div class="g-prev" id="g<?= $id ?>"><div class="g-url"><?= e(preg_replace('#^https?://#', '', $c['url'])) ?></div><div class="g-title t"></div><div class="g-desc d"></div></div></div>
  <div class="col-12"><input name="title" maxlength="80" class="form-control form-control-sm" value="<?= e($m['title'] ?? '') ?>" placeholder="<?= e($c['name'] . ' course in ' . S('city', 'Gambat') . ' — ' . S('site_name')) ?>" data-count="60" data-prev="#g<?= $id ?> .t"><span class="cnt small"></span></div>
  <div class="col-12"><textarea name="description" rows="2" maxlength="200" class="form-control form-control-sm" placeholder="<?= e(App\Services\Seo::description($c['description'] ?: $c['name'] . ' course at ' . S('site_name'))) ?>" data-count="160" data-prev="#g<?= $id ?> .d"><?= e($m['description'] ?? '') ?></textarea><span class="cnt small"></span></div>
  <div class="col-md-8"><input name="keywords" class="form-control form-control-sm" value="<?= e($m['keywords'] ?? '') ?>" placeholder="Keywords, e.g. <?= e(strtolower($c['name'])) ?> course <?= e(strtolower(S('city', 'gambat'))) ?>"></div>
  <div class="col-md-4 d-flex gap-2 align-items-center"><label class="small text-nowrap"><input type="checkbox" name="noindex" value="1" <?= !empty($m['noindex']) ? 'checked' : '' ?>> Hide</label><button class="btn btn-sm btn-navy ms-auto">Save</button></div>
 </div></form></div></div>
<?php endforeach; ?>
<?php if (!$courses): ?><div class="card"><div class="card-body text-muted">No courses yet. <a href="courses.php">Add courses</a>.</div></div><?php endif; ?>
