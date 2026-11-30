<?php
/** Home page. Vars: $courses, $cats, $ann, $stories, $gal, $nStudents, $nTrainers, $history */
$icons = ['bi-laptop', 'bi-heart-pulse', 'bi-tools', 'bi-lightning-charge', 'bi-palette', 'bi-graph-up', 'bi-code-slash', 'bi-camera'];
$nOpen = count(array_filter($courses, fn($c) => $c['open']));
$heroBg = S('hero') ? "style=\"--hero-img:url('" . e(img(S('hero'))) . "')\"" : '';
$city = S('city', 'Gambat');
?>
<section class="hero-site <?= S('hero') ? 'has-img' : '' ?>" <?= $heroBg ?>><div class="container"><div class="row align-items-center g-5">
  <div class="col-lg-7"><?php if (S('admissions_open', '1') === '1' && $nOpen): ?><span class="hero-badge"><i class="bi bi-stars"></i> Admissions open for <?= date('Y') ?></span><?php endif; ?>
    <h1><?= e(S('site_name', 'Technical College')) ?></h1><p class="lead"><?= e(S('tagline', 'Learn practical, job-ready skills from experienced trainers.')) ?></p>
    <div class="d-flex flex-wrap gap-2 mt-4"><a href="<?= BASE_URL ?>apply.php" class="btn btn-site btn-lg"><i class="bi bi-pencil-square"></i> Apply Now</a><a href="#courses" class="btn btn-light btn-lg"><i class="bi bi-grid"></i> View Courses</a></div>
    <div class="hero-stats"><div><b><?= count($courses) ?></b><span>Courses</span></div><?php if ($nStudents >= 20): ?><div><b><?= number_format(floor($nStudents / 10) * 10) ?>+</b><span>Students</span></div><?php endif; ?><?php if ($nTrainers): ?><div><b><?= $nTrainers ?></b><span>Trainers</span></div><?php endif; ?><?php if (S('founded_year')): ?><div><b><?= e(S('founded_year')) ?></b><span>Since</span></div><?php else: ?><div><b><?= $nOpen ?></b><span>Open now</span></div><?php endif; ?></div></div>
  <div class="col-lg-5 d-none d-lg-block"><div class="hero-card"><?php if (logo_url()): ?><img src="<?= e(logo_url()) ?>" alt="<?= e(S('site_name')) ?> logo" class="hero-logo"><?php endif; ?>
    <h2 class="h5">Start your career today</h2><ul><li><i class="bi bi-check-circle-fill"></i> Practical, hands-on training</li><li><i class="bi bi-check-circle-fill"></i> Easy fee installments</li><li><i class="bi bi-check-circle-fill"></i> Morning &amp; evening classes</li><li><i class="bi bi-check-circle-fill"></i> Certificate on completion</li></ul>
    <a href="<?= BASE_URL ?>apply.php" class="btn btn-site w-100">Apply online in 2 minutes</a><?php if (S('phone')): ?><div class="text-center small mt-2">or call <a href="tel:<?= e(S('phone')) ?>"><b><?= e(S('phone')) ?></b></a></div><?php endif; ?></div></div></div></div></section>

<?php if ($ann): ?><section class="notice-bar"><div class="container d-flex align-items-center gap-3"><span class="nb-label"><i class="bi bi-megaphone-fill"></i> Notice</span><div class="nb-track"><div class="nb-inner"><?php foreach ($ann as $n): ?><span><b><?= e($n['title']) ?></b><?= $n['body'] ? ' — ' . e($n['body']) : '' ?></span><?php endforeach; ?></div></div></div></section><?php endif; ?>

<section class="sec" id="courses"><div class="container">
  <div class="sec-head"><span class="eyebrow">Our Programs</span><h2>Technical &amp; IT courses in <?= e($city) ?></h2><p>Choose a course, check the fee and timing, and apply online.</p></div>
  <?php if (!$courses): ?><div class="empty-box">Courses will be listed here soon. Please contact the office.</div><?php else: ?>
  <?php if (count($cats) > 1): ?><div class="filter-pills" id="cf"><button class="active" data-f="all">All</button><?php foreach ($cats as $k => $n): ?><button data-f="<?= e($k) ?>"><?= e($n) ?></button><?php endforeach; ?></div><?php endif; ?>
  <div class="row g-4"><?php foreach ($courses as $i => $c): $inst = max(1, (int)$c['installments']); $ck = $c['category_id'] ? 'c' . $c['category_id'] : 'other'; ?>
    <div class="col-sm-6 col-lg-4 course-item" data-cat="<?= e($ck) ?>"><article class="course-box">
      <a class="cb-img d-block" href="<?= e($c['url']) ?>"><?php if ($c['image']): ?><img src="<?= e(img($c['image'])) ?>" alt="<?= e($c['name']) ?> course" loading="lazy" width="600" height="340"><?php else: ?><div class="cb-ph ph<?= $i % 4 ?>"><i class="bi <?= $icons[$i % count($icons)] ?>"></i></div><?php endif; ?>
        <span class="cb-status <?= $c['open'] ? 'on' : 'off' ?>"><?= $c['open'] ? 'Admission Open' : 'Admission Closed' ?></span></a>
      <div class="cb-body"><?php if ($c['cat_name']): ?><div class="cb-cat"><?= e($c['cat_name']) ?></div><?php endif; ?><h3><a href="<?= e($c['url']) ?>" class="text-reset text-decoration-none"><?= e($c['name']) ?></a></h3>
        <div class="cb-meta"><?php if ($c['duration']): ?><span><i class="bi bi-clock"></i> <?= e($c['duration']) ?></span><?php endif; ?><?php if ($c['shifts']): ?><span><i class="bi bi-sun"></i> <?= e($c['shifts']) ?></span><?php endif; ?></div>
        <?php if ($c['description']): ?><p><?= e(mb_strimwidth((string)$c['description'], 0, 130, '…')) ?></p><?php endif; ?>
        <div class="cb-foot"><div><?php if ((float)$c['total_fee'] > 0): ?><div class="cb-fee"><?= e(cur()) . ' ' . money($c['total_fee']) ?></div><?php if ($inst > 1): ?><small><?= $inst ?> easy installments</small><?php endif; ?><?php else: ?><div class="cb-fee small">Contact for fee</div><?php endif; ?></div>
          <?php if ($c['open']): ?><a class="btn btn-site btn-sm" href="<?= BASE_URL ?>apply.php?course=<?= (int)$c['id'] ?>">Apply <i class="bi bi-arrow-right"></i></a><?php else: ?><a class="btn btn-light btn-sm" href="<?= e($c['url']) ?>">Details</a><?php endif; ?></div></div></article></div>
  <?php endforeach; ?></div><?php endif; ?></div></section>

<section class="sec sec-alt" id="about"><div class="container"><div class="row g-5 align-items-center">
  <div class="col-lg-6"><span class="eyebrow">About us</span><h2 class="mb-3">Why study at <?= e(S('site_short', S('site_name'))) ?>?</h2>
    <p class="text-muted"><?= nl2br(e(S('about', 'We are a technical training institute focused on practical skills that lead to jobs and self-employment. Our trainers are experienced professionals and our classes are small, so every student gets attention.'))) ?></p>
    <a class="btn btn-site-outline" href="<?= BASE_URL ?>history"><i class="bi bi-clock-history"></i> Read our history</a></div>
  <div class="col-lg-6"><div class="row g-3"><?php foreach ([['bi-person-workspace', 'Expert trainers', 'Learn from people who work in the field.'], ['bi-pc-display', 'Practical labs', 'Hands-on practice in every class.'], ['bi-wallet2', 'Easy installments', 'Pay your fee in monthly installments.'], ['bi-award', 'Certification', 'Get a certificate when you complete the course.']] as [$ic, $t, $d]): ?>
    <div class="col-6"><div class="feat"><i class="bi <?= $ic ?>"></i><b><?= $t ?></b><span><?= $d ?></span></div></div><?php endforeach; ?></div></div></div></div></section>

<?php if ($history): ?><section class="sec"><div class="container"><div class="sec-head"><span class="eyebrow">Our Journey</span><h2>Milestones</h2></div>
<div class="timeline timeline-row"><?php foreach ($history as $h): ?><div class="tl-item"><span class="tl-year"><?= e($h['year']) ?></span><b><?= e($h['title']) ?></b><?php if ($h['text']): ?><p><?= e(mb_strimwidth($h['text'], 0, 140, '…')) ?></p><?php endif; ?></div><?php endforeach; ?></div>
<div class="text-center mt-3"><a href="<?= BASE_URL ?>history" class="btn btn-site">Full history &amp; Facebook updates</a></div></div></section><?php endif; ?>

<?php if ($stories): ?><section class="sec <?= $history ? 'sec-alt' : '' ?>" id="stories"><div class="container"><div class="sec-head"><span class="eyebrow">Success Stories</span><h2>Our students, their success</h2></div><div class="row g-4"><?php foreach ($stories as $s): ?>
  <div class="col-md-6 col-lg-4"><div class="story"><i class="bi bi-quote"></i><p><?= e($s['story']) ?></p><div class="d-flex gap-2 align-items-center"><?php if ($s['photo']): ?><img src="<?= e(img($s['photo'])) ?>" alt="<?= e($s['student_name']) ?>" loading="lazy"><?php else: ?><span class="av"><?= e(mb_strtoupper(mb_substr($s['student_name'], 0, 1))) ?></span><?php endif; ?><div><b><?= e($s['student_name']) ?></b><small><?= e($s['course_name']) ?></small></div></div></div></div><?php endforeach; ?></div></div></section><?php endif; ?>

<?php if ($gal): ?><section class="sec" id="gallery"><div class="container"><div class="sec-head"><span class="eyebrow">Gallery</span><h2>Life at the institute</h2></div><div class="gal-grid"><?php foreach ($gal as $g): ?><a href="<?= e(img($g['image'])) ?>" target="_blank" rel="noopener"><img src="<?= e(img($g['image'])) ?>" alt="<?= e($g['title'] ?: S('site_name') . ' gallery') ?>" loading="lazy"><?php if ($g['title']): ?><span><?= e($g['title']) ?></span><?php endif; ?></a><?php endforeach; ?></div></div></section><?php endif; ?>

<section class="cta-band"><div class="container d-flex flex-wrap align-items-center gap-3"><div><h2 class="h3">Ready to start learning?</h2><p>Fill the online form — our office will call you to confirm your admission.</p></div><a href="<?= BASE_URL ?>apply.php" class="btn btn-light btn-lg ms-auto">Apply Online <i class="bi bi-arrow-right"></i></a></div></section>

<section class="sec" id="contact"><div class="container"><div class="sec-head"><span class="eyebrow">Contact</span><h2>Visit or call us</h2></div><div class="row g-4">
  <div class="col-lg-5"><div class="contact-list"><?php if (S('address')): ?><div><i class="bi bi-geo-alt-fill"></i><span><b>Address</b><?= e(S('address')) ?></span></div><?php endif; ?><?php if (S('phone')): ?><div><i class="bi bi-telephone-fill"></i><span><b>Phone</b><a href="tel:<?= e(S('phone')) ?>"><?= e(S('phone')) ?></a></span></div><?php endif; ?>
    <?php if (S('whatsapp')): ?><div><i class="bi bi-whatsapp"></i><span><b>WhatsApp</b><a href="<?= e(\App\Services\WhatsApp::link(S('whatsapp')) ?: 'tel:' . S('whatsapp')) ?>" target="_blank" rel="noopener"><?= e(S('whatsapp')) ?></a></span></div><?php endif; ?><?php if (S('email')): ?><div><i class="bi bi-envelope-fill"></i><span><b>Email</b><a href="mailto:<?= e(S('email')) ?>"><?= e(S('email')) ?></a></span></div><?php endif; ?>
    <?php foreach (\App\Services\Seo::socials() as $sl): ?><div><i class="bi bi-facebook"></i><span><b>Facebook</b><a href="<?= e($sl) ?>" target="_blank" rel="noopener"><?= e(preg_replace('#^https://(www\.)?#', '', $sl)) ?></a></span></div><?php endforeach; ?></div></div>
  <div class="col-lg-7"><?php if (S('address')): ?><iframe class="map" src="https://maps.google.com/maps?q=<?= urlencode(S('address')) ?>&output=embed" loading="lazy" title="Map"></iframe><?php endif; ?></div></div></div></section>
