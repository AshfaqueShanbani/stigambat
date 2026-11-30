<?= App\Core\View::render('seo/_nav', ['tabs' => $tabs, 'tab' => $tab]) ?>
<form method="post"><?= csrf() ?><input type="hidden" name="do" value="settings">
<div class="row g-3">
<div class="col-lg-7"><div class="card mb-3"><div class="card-header"><i class="bi bi-google"></i> Google search</div><div class="card-body row g-3">
 <div class="col-12"><label class="form-label">Google description (shown under your name in Google)</label><textarea name="seo_description" rows="3" maxlength="400" class="form-control" data-count="160" data-prev="#gp .g-desc" placeholder="e.g. Sachal Technical Institute Gambat offers DIT, CIT, nursing and short IT courses with easy fee installments. Admissions open — apply online."><?= e(S('seo_description')) ?></textarea><span class="cnt small"></span></div>
 <div class="col-12"><label class="form-label">Keywords (what people type in Google, comma separated)</label><input name="seo_keywords" class="form-control" value="<?= e(S('seo_keywords', 'technical institute Gambat, computer course Gambat, DIT course Khairpur, CIT course, nursing course Gambat, IT courses Sindh')) ?>"></div>
 <div class="col-md-6"><label class="form-label">City / area</label><input name="city" class="form-control" value="<?= e(S('city', 'Gambat')) ?>"></div>
 <div class="col-md-6"><label class="form-label">Established in (year)</label><input name="founded_year" type="number" min="1900" max="2100" class="form-control" value="<?= e(S('founded_year')) ?>"></div>
 <div class="col-12"><div class="g-prev" id="gp"><div class="g-url"><?= e(preg_replace('#^https?://#', '', site_url())) ?></div><div class="g-title"><?= e(S('site_name')) ?><?= S('tagline') ? ' — ' . e(S('tagline')) : '' ?></div><div class="g-desc"></div></div></div>
</div></div>
<div class="card mb-3"><div class="card-header"><i class="bi bi-clock-history"></i> History timeline (Our History page)</div><div class="card-body">
 <textarea name="history" rows="7" class="form-control" style="font-size:13px" placeholder="2010 | Institute founded | Started with one computer lab in Gambat&#10;2016 | 1000 students trained | ...&#10;2024 | Medical wing opened | ..."><?= e(S('history')) ?></textarea>
 <div class="form-text">One event per line: <code>Year | Title | Details</code></div></div></div></div>
<div class="col-lg-5"><div class="card mb-3"><div class="card-header"><i class="bi bi-patch-check"></i> Verification &amp; visitors</div><div class="card-body row g-3">
 <div class="col-12"><label class="form-label">Google Search Console code</label><input name="google_verification" class="form-control" value="<?= e(S('google_verification')) ?>" placeholder='paste the whole <meta name="google-site-verification" ...> tag'><div class="form-text">You can paste the complete tag — the code is taken out automatically.</div></div>
 <div class="col-12"><label class="form-label">Bing Webmaster code (optional)</label><input name="bing_verification" class="form-control" value="<?= e(S('bing_verification')) ?>"></div>
 <div class="col-12"><label class="form-label">Google Analytics ID (optional)</label><input name="ga_id" class="form-control" value="<?= e(S('ga_id')) ?>" placeholder="G-XXXXXXXXXX"></div></div></div>
<div class="card mb-3"><div class="card-header"><i class="bi bi-share"></i> Social pages (shown on website + told to Google)</div><div class="card-body row g-3">
 <?php foreach (['facebook_url' => ['Facebook page 1', 'https://www.facebook.com/SachalTechnicalInstitute'], 'facebook_url2' => ['Facebook page 2', 'https://www.facebook.com/profile.php?id=100067742070572'], 'youtube_url' => ['YouTube', ''], 'instagram_url' => ['Instagram', '']] as $k => [$l, $d]): ?>
 <div class="col-12"><label class="form-label"><?= e($l) ?></label><input name="<?= e($k) ?>" type="url" class="form-control" value="<?= e(S($k, $d)) ?>" placeholder="https://"></div><?php endforeach; ?></div></div></div>
</div>
<button class="btn btn-navy btn-lg"><i class="bi bi-check2"></i> Save SEO settings</button></form>
