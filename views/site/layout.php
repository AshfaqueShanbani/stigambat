<?php
/** Public layout: shared header / footer from inc/public.php + SEO head tags. Vars: $content, $seo, $active */
require_once ROOT . '/inc/public.php';
pub_start($seo['title'] ?? 'Home', $active ?? '', \App\Services\Seo::head($seo));
echo $content;
pub_end("<script>document.querySelectorAll('#cf button').forEach(function(b){b.addEventListener('click',function(){document.querySelectorAll('#cf button').forEach(function(x){x.classList.remove('active')});b.classList.add('active');var f=b.dataset.f;document.querySelectorAll('.course-item').forEach(function(i){i.style.display=(f==='all'||i.dataset.cat===f)?'':'none'})})});</script>");
