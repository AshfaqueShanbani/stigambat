<?php
// Read-only JSON feed for an external website:  api/public.php?what=courses|gallery|stories|notices|info
define('NO_SESSION', 1);
require_once __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8'); header('Access-Control-Allow-Origin: *');
$abs = fn($p) => $p ? site_url() . 'uploads/' . $p : null;
switch ($_GET['what'] ?? 'courses') {
  case 'courses': $d = array_map(function ($c) use ($abs) { $c['image'] = $abs($c['image']); $c['admission_open'] = course_admission_open($c); unset($c['status']); return $c; },
      qa("SELECT c.id,c.name,c.description,c.duration,c.total_fee,c.installments,c.image,c.admission_open,c.admission_start,c.admission_end,c.status,cat.name category FROM courses c LEFT JOIN categories cat ON cat.id=c.category_id WHERE c.status='active' ORDER BY c.name")); break;
  case 'gallery': $d = array_map(fn($g) => ['title' => $g['title'], 'category' => $g['category'], 'image' => $abs($g['image'])], qa("SELECT * FROM gallery ORDER BY id DESC")); break;
  case 'stories': $d = array_map(fn($s) => ['name' => $s['student_name'], 'course' => $s['course_name'], 'story' => $s['story'], 'photo' => $abs($s['photo'])], qa("SELECT * FROM stories WHERE published=1 ORDER BY id DESC")); break;
  case 'notices': $d = qa("SELECT title, body, created_at FROM announcements WHERE show_on_site=1 ORDER BY id DESC LIMIT 20"); break;
  default: $d = ['name' => S('site_name'), 'tagline' => S('tagline'), 'logo' => $abs(S('logo')), 'phone' => S('phone'), 'email' => S('email'), 'address' => S('address'), 'admissions_open' => S('admissions_open', '1') === '1', 'apply_url' => site_url() . 'apply.php'];
}
echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
