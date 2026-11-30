<?php
// Public website layout (header, footer) — shared by index.php and apply.php
function pub_digits(string $p): string { return \App\Services\WhatsApp::number($p) ?: preg_replace('/\D/', '', $p); }
function pub_start(string $title, string $active = '', ?string $head = null): void {
    $logo = logo_url(); $n = S('site_name', 'Technical College'); $open = S('admissions_open', '1') === '1'; ?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?= $head ?? \App\Services\Seo::head(\App\Services\Seo::withMeta(basename((string)($_SERVER['SCRIPT_NAME'] ?? ''), '.php') === 'apply' ? 'apply' : '-', ['title' => $title === 'Home' ? $n : $title . ' — ' . $n, 'url' => site_url() . ltrim((string)($_SERVER['SCRIPT_NAME'] ?? '') === BASE_URL . 'index.php' ? '' : basename((string)($_SERVER['SCRIPT_NAME'] ?? '')), '/')])) ?>
<?php if (S('favicon')): ?><link rel="icon" href="<?= e(img(S('favicon'))) ?>"><?php elseif ($logo): ?><link rel="icon" href="<?= e($logo) ?>"><?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/site.css?v=6"></head><body class="site">
<div class="topbar-site d-none d-md-block"><div class="container d-flex gap-4 align-items-center">
  <?php if (S('phone')): ?><a href="tel:<?= e(S('phone')) ?>"><i class="bi bi-telephone-fill"></i> <?= e(S('phone')) ?></a><?php endif; ?>
  <?php if (S('email')): ?><a href="mailto:<?= e(S('email')) ?>"><i class="bi bi-envelope-fill"></i> <?= e(S('email')) ?></a><?php endif; ?>
  <?php if (S('address')): ?><span class="text-truncate"><i class="bi bi-geo-alt-fill"></i> <?= e(S('address')) ?></span><?php endif; ?>
  <span class="ms-auto"><?= $open ? '<span class="pill-open"><i class="bi bi-circle-fill"></i> Admissions Open</span>' : '<span class="pill-closed">Admissions Closed</span>' ?></span></div></div>
<nav class="navbar navbar-expand-lg site-nav sticky-top"><div class="container">
  <a class="navbar-brand d-flex align-items-center gap-2" href="<?= BASE_URL ?>"><?php if ($logo): ?><img src="<?= e($logo) ?>" alt="<?= e($n) ?>" class="brand-logo"><?php else: ?><span class="brand-icon"><i class="bi bi-mortarboard-fill"></i></span><?php endif; ?>
    <span class="brand-text"><?= e($n) ?><?php if (S('tagline')): ?><small><?= e(S('tagline')) ?></small><?php endif; ?></span></a>
  <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nv" aria-label="Menu"><i class="bi bi-list fs-2"></i></button>
  <div class="collapse navbar-collapse" id="nv"><ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
    <li class="nav-item"><a class="nav-link <?= $active === 'home' ? 'active' : '' ?>" href="<?= BASE_URL ?>">Home</a></li>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>#courses">Courses</a></li>
    <li class="nav-item"><a class="nav-link <?= $active === 'history' ? 'active' : '' ?>" href="<?= BASE_URL ?>history">Our History</a></li>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>#gallery">Gallery</a></li>
    <?php foreach (\App\Models\Page::links('menu') as $mp): ?><li class="nav-item"><a class="nav-link <?= $active === 'page:' . $mp['slug'] ? 'active' : '' ?>" href="<?= BASE_URL ?>page/<?= e($mp['slug']) ?>"><?= e($mp['title']) ?></a></li><?php endforeach; ?>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>#contact">Contact</a></li>
    <li class="nav-item ms-lg-2"><a class="btn btn-site-outline" href="<?= BASE_URL ?>login.php"><i class="bi bi-person-circle"></i> Login</a></li>
    <li class="nav-item"><a class="btn btn-site" href="<?= BASE_URL ?>apply.php">Apply Online</a></li></ul></div></div></nav>
<?php }
function pub_end(string $js = ''): void {
    $n = S('site_name', 'Technical College'); $logo = logo_url();
    $top = []; try { $top = qa("SELECT id,name FROM courses WHERE status='active' ORDER BY admission_open DESC, id LIMIT 6"); } catch (Throwable $e) {} ?>
<footer class="site-footer"><div class="container"><div class="row g-4">
  <div class="col-lg-4"><div class="d-flex align-items-center gap-2 mb-3"><?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" class="foot-logo"><?php endif; ?><h5 class="m-0"><?= e($n) ?></h5></div>
    <p class="small opacity-75"><?= e(mb_strimwidth((string)S('about', S('tagline', 'Quality technical education and skills for a better future.')), 0, 220, '…')) ?></p>
    <div class="d-flex gap-2"><?php foreach (\App\Services\Seo::socials() as $sl): ?><a class="soc" href="<?= e($sl) ?>" target="_blank" rel="noopener" aria-label="Facebook"><i class="bi bi-<?= str_contains($sl, 'youtube') ? 'youtube' : (str_contains($sl, 'instagram') ? 'instagram' : 'facebook') ?>"></i></a><?php endforeach; ?><?php if (S('whatsapp')): ?><a class="soc" href="https://wa.me/<?= e(pub_digits(S('whatsapp'))) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i></a><?php endif; ?>
      <?php if (S('email')): ?><a class="soc" href="mailto:<?= e(S('email')) ?>" aria-label="Email"><i class="bi bi-envelope"></i></a><?php endif; ?><?php if (S('phone')): ?><a class="soc" href="tel:<?= e(S('phone')) ?>" aria-label="Call"><i class="bi bi-telephone"></i></a><?php endif; ?></div></div>
  <div class="col-6 col-lg-2"><h6>Quick Links</h6><ul class="foot-links"><li><a href="<?= BASE_URL ?>">Home</a></li><li><a href="<?= BASE_URL ?>#courses">Courses</a></li><li><a href="<?= BASE_URL ?>apply.php">Apply Online</a></li><li><a href="<?= BASE_URL ?>history">Our History</a></li><?php foreach (\App\Models\Page::links('footer') as $fp): ?><li><a href="<?= BASE_URL ?>page/<?= e($fp['slug']) ?>"><?= e($fp['title']) ?></a></li><?php endforeach; ?><li><a href="<?= BASE_URL ?>login.php">Student Login</a></li><li><a href="<?= BASE_URL ?>#contact">Contact</a></li></ul></div>
  <div class="col-6 col-lg-3"><h6>Our Courses</h6><ul class="foot-links"><?php foreach ($top as $c): ?><li><a href="<?= e(\App\Services\Seo::courseUrl($c)) ?>"><?= e($c['name']) ?></a></li><?php endforeach; ?></ul></div>
  <div class="col-lg-3"><h6>Contact Us</h6><ul class="foot-contact"><?php if (S('address')): ?><li><i class="bi bi-geo-alt"></i><span><?= e(S('address')) ?></span></li><?php endif; ?><?php if (S('phone')): ?><li><i class="bi bi-telephone"></i><a href="tel:<?= e(S('phone')) ?>"><?= e(S('phone')) ?></a></li><?php endif; ?>
    <?php if (S('whatsapp')): ?><li><i class="bi bi-whatsapp"></i><a href="https://wa.me/<?= e(pub_digits(S('whatsapp'))) ?>" target="_blank" rel="noopener"><?= e(S('whatsapp')) ?></a></li><?php endif; ?><?php if (S('email')): ?><li><i class="bi bi-envelope"></i><a href="mailto:<?= e(S('email')) ?>"><?= e(S('email')) ?></a></li><?php endif; ?></ul></div>
</div></div>
<div class="foot-bottom"><div class="container d-flex flex-wrap gap-2 justify-content-between"><span>© <?= date('Y') ?> <?= e($n) ?>. All rights reserved.</span><span>Powered by <a href="https://techlancepvt.com" target="_blank" rel="noopener">Techlancepvt.com</a> · info@techlancepvt.com · 03011188861</span></div></div></footer>
<?php if (S('whatsapp')): ?><a class="wa-float" href="https://wa.me/<?= e(pub_digits(S('whatsapp'))) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i></a><?php endif; ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script><script src="<?= BASE_URL ?>assets/js/app.js"></script><?= $js ?></body></html><?php }

