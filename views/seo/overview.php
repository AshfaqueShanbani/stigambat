<?= App\Core\View::render('seo/_nav', ['tabs' => $tabs, 'tab' => $tab]) ?>
<?php $col = $score >= 80 ? '#1e8449' : ($score >= 50 ? '#e67e22' : '#c0392b'); $icon = ['ok' => ['bi-check-circle-fill', 'text-success'], 'warn' => ['bi-exclamation-circle-fill', 'text-warning'], 'bad' => ['bi-x-circle-fill', 'text-danger']];
$bad = count(array_filter($checks, fn($c) => $c[1] !== 'ok')); ?>
<div class="row g-3 mb-3">
 <div class="col-md-4"><div class="card h-100"><div class="card-body text-center">
  <div class="seo-ring mx-auto" style="--p:<?= (int)$score ?>;--c:<?= $col ?>"><span><?= (int)$score ?></span></div>
  <h5 class="mt-3 mb-1">SEO score</h5><div class="text-muted small"><?= $bad ? "$bad things to improve — fix the red ones first" : 'Excellent — keep adding fresh content' ?></div></div></div></div>
 <div class="col-md-8"><div class="card h-100"><div class="card-header"><i class="bi bi-google"></i> How your institute looks on Google</div><div class="card-body">
  <div class="g-prev"><div class="g-url"><?= e(preg_replace('#^https?://#', '', site_url())) ?></div><div class="g-title"><?= e(mb_strimwidth(App\Models\Page::meta('home')['title'] ?? (S('site_name') . (S('tagline') ? ' — ' . S('tagline') : '')), 0, 62, '…')) ?></div>
  <div class="g-desc"><?= e(mb_strimwidth(App\Models\Page::meta('home')['description'] ?? (S('seo_description') ?: S('tagline')), 0, 160, '…')) ?: '<i class="text-danger">No description yet — Google will pick random text.</i>' ?></div></div>
  <div class="small text-muted mt-2">Change it in <a href="?tab=pages">Pages → Home page</a> or <a href="?tab=settings">SEO settings</a>.</div></div></div></div>
</div>
<div class="card mb-3"><div class="card-header"><i class="bi bi-list-check"></i> Checklist</div><div class="list-group list-group-flush">
<?php foreach ($checks as [$l, $st, $tip, $link]): ?><div class="list-group-item d-flex gap-3 align-items-start"><i class="bi <?= $icon[$st][0] ?> <?= $icon[$st][1] ?> fs-5"></i>
 <div class="flex-fill"><b><?= e($l) ?></b><div class="small text-muted"><?= e($tip) ?></div></div><?php if ($st !== 'ok' && $link): ?><a class="btn btn-sm btn-outline-primary text-nowrap" href="<?= e($link) ?>">Fix</a><?php endif; ?></div><?php endforeach; ?>
</div></div>
<div class="row g-3">
 <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-1-circle-fill text-primary"></i> Put the website on Google (one time, 10 minutes)</div><div class="card-body small"><ol class="mb-0 ps-3">
  <li>Open <a href="https://search.google.com/search-console" target="_blank" rel="noopener">Google Search Console</a> and sign in with the institute's Gmail.</li>
  <li>Choose <b>URL prefix</b> and type <code><?= e(site_url()) ?></code>.</li>
  <li>Pick the <b>HTML tag</b> method, copy the tag and paste it in <a href="?tab=settings">SEO settings → Google Search Console code</a>. Save, then press <b>Verify</b> in Google.</li>
  <li>In Search Console open <b>Sitemaps</b>, type <code>sitemap.xml</code> and press Submit.</li>
  <li>Use <b>URL inspection → Request indexing</b> for the home page and your main course pages.</li></ol></div></div></div>
 <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-2-circle-fill text-primary"></i> Rank higher (keep doing this)</div><div class="card-body small"><ul class="mb-0 ps-3">
  <li>Create a free <a href="https://business.google.com" target="_blank" rel="noopener">Google Business Profile</a> (Google Maps) with the same name, address and phone as the website — the biggest help for "<?= e(S('city', 'your city')) ?>" searches.</li>
  <li>Write a real description for <b>every course</b> (what you learn, duration, jobs) — <a href="?tab=courses">Courses SEO</a>.</li>
  <li>Add pages like Fee Structure, Admission Procedure, FAQ — <a href="?tab=pages">Pages</a>.</li>
  <li>Post on Facebook with a link to the website and course pages; ask students to leave Google reviews.</li>
  <li>Add new gallery photos, notices and success stories every month — Google likes fresh content.</li></ul></div></div></div>
</div>
