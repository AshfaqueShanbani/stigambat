<?php /** History page: admin-written timeline (Settings > Website & SEO) + live Facebook page posts. Vars: $events, $fb */ ?>
<section class="page-head"><div class="container"><h1>Our History</h1><p><?= e(S('site_name')) ?><?= S('founded_year') ? ' — serving students since ' . e(S('founded_year')) : '' ?></p></div></section>
<section class="sec pt-4"><div class="container"><div class="row g-4">
<div class="col-lg-7">
  <?php if (S('about')): ?><div class="form-card mb-4"><h2 class="h4">Who we are</h2><p class="mb-0"><?= nl2br(e(S('about'))) ?></p></div><?php endif; ?>
  <?php if ($events): ?><div class="form-card"><h2 class="h4 mb-3">Milestones</h2><div class="timeline"><?php foreach ($events as $h): ?>
    <div class="tl-item"><span class="tl-year"><?= e($h['year']) ?></span><b><?= e($h['title']) ?></b><?php if ($h['text']): ?><p><?= nl2br(e($h['text'])) ?></p><?php endif; ?></div><?php endforeach; ?></div></div>
  <?php else: ?><div class="empty-box">Our history timeline will be added soon. Meanwhile see our latest updates on Facebook.</div><?php endif; ?>
</div>
<div class="col-lg-5"><div class="side-card"><h2 class="h5"><i class="bi bi-facebook text-primary"></i> Latest from Facebook</h2>
  <?php foreach ($fb as $u): if (!str_contains($u, 'facebook.com')) continue; ?>
  <div class="fb-wrap mb-3"><iframe title="Facebook page" loading="lazy" src="https://www.facebook.com/plugins/page.php?href=<?= rawurlencode($u) ?>&tabs=timeline&width=500&height=600&small_header=true&adapt_container_width=true&hide_cover=false&show_facepile=false" width="500" height="600" style="border:none;overflow:hidden;width:100%" scrolling="no" allowfullscreen="true" allow="encrypted-media"></iframe>
  <a class="small" href="<?= e($u) ?>" target="_blank" rel="noopener">Open on Facebook <i class="bi bi-box-arrow-up-right"></i></a></div><?php endforeach; ?>
</div></div>
</div></div></section>
