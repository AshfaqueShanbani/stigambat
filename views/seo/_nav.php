<div class="report-tabs mb-3"><?php foreach ($tabs as $k => [$l, $ic]): ?><a class="btn btn-sm <?= $k === $tab ? 'btn-navy' : 'btn-outline-secondary' ?>" href="?tab=<?= e($k) ?>"><i class="bi <?= e($ic) ?>"></i> <?= e($l) ?></a><?php endforeach; ?>
<a class="btn btn-sm btn-outline-success" href="<?= e(site_url()) ?>sitemap.xml" target="_blank"><i class="bi bi-diagram-3"></i> sitemap.xml</a><a class="btn btn-sm btn-outline-secondary" href="<?= e(site_url()) ?>" target="_blank"><i class="bi bi-box-arrow-up-right"></i> View website</a></div>
<script>
/* live Google preview + letter counters: <input data-count="160" data-prev="#id .t"> */
document.addEventListener('input',function(e){var el=e.target;if(el.dataset.count){var n=el.value.length,m=+el.dataset.count,c=el.parentNode.querySelector('.cnt');if(c){c.textContent=n+' / '+m;c.className='cnt small '+(n===0?'text-muted':(n>m?'text-danger':'text-success'))}}
 if(el.dataset.prev){var t=document.querySelector(el.dataset.prev);if(t)t.textContent=el.value||el.placeholder}});
document.addEventListener('DOMContentLoaded',function(){document.querySelectorAll('[data-count],[data-prev]').forEach(function(el){el.dispatchEvent(new Event('input',{bubbles:true}))})});
</script>
