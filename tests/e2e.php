<?php
/**
 * End-to-end HTTP tests against the PHP built-in server (run tests/run.php with TEST_DB_* first — it seeds the test database).
 *   TCMS_E2E_DB=stigambat_test php -S 127.0.0.1:8765 -t .      (in one terminal)
 *   php tests/e2e.php http://127.0.0.1:8765/                    (in another)
 */
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/src/Services/Zip.php';
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8765/', '/') . '/';
$pass = 0; $fail = [];
$ok = function (bool $c, string $m) use (&$pass, &$fail) { $c ? $pass++ : $fail[] = $m; };
$jar = tempnam(sys_get_temp_dir(), 'jar');
function req(string $url, array $o = []): array {
    global $jar;
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEJAR => $o['jar'] ?? $jar, CURLOPT_COOKIEFILE => $o['jar'] ?? $jar, CURLOPT_USERAGENT => $o['ua'] ?? 'Mozilla/5.0 (E2E test) Chrome/130',
        CURLOPT_HTTPHEADER => array_merge(['X-E2E-IP: ' . ($o['ip'] ?? '203.0.113.10')], $o['headers'] ?? [])]);
    if (isset($o['post'])) { curl_setopt($c, CURLOPT_POST, true); curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($o['post'])); }
    $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE); $hs = curl_getinfo($c, CURLINFO_HEADER_SIZE); curl_close($c);
    return ['code' => $code, 'head' => substr((string)$r, 0, $hs), 'body' => substr((string)$r, $hs)];
}
$csrf = fn(string $html) => preg_match('/name=.?_csrf.? value=.?([a-f0-9]{48})/', $html, $m) ? $m[1] : '';

// ── public site + SEO ──
$h = req($base);
$ok($h['code'] === 200, "home 200 (got {$h['code']})");
foreach (['rel="canonical"', 'application/ld+json', 'EducationalOrganization', 'og:title', '/course/'] as $x) $ok(str_contains($h['body'], $x), "home has $x");
foreach (['Content-Security-Policy', 'X-Frame-Options: SAMEORIGIN', 'X-Content-Type-Options: nosniff', 'Referrer-Policy'] as $x) $ok(stripos($h['head'], $x) !== false, "header $x");
$ok(stripos($h['head'], 'X-Powered-By') === false, 'X-Powered-By hidden');
$s = req($base . 'index.php?r=sitemap'); $ok($s['code'] === 200 && @simplexml_load_string($s['body']) !== false, 'sitemap.xml valid');
$ok(str_contains(req($base . 'index.php?r=robots')['body'], 'Disallow: /app/'), 'robots.txt');
$cp = req($base . 'index.php?r=course&id=1'); $ok($cp['code'] === 200 && str_contains($cp['body'], '"@type":"Course"'), 'course page with Course schema');
$ok(req($base . 'index.php?r=course&id=99999')['code'] === 404, 'missing course 404');
$ok(req($base . 'index.php?r=nothing')['code'] === 404, 'unknown route 404');
$hi = req($base . 'index.php?r=history'); $ok($hi['code'] === 200 && str_contains($hi['body'], 'facebook.com/plugins/page.php'), 'history page + facebook embed');
$ok(req($base . 'apply.php')['code'] === 200, 'apply page');

// ── firewall ──
$atk = '198.51.100.77';
$r1 = req($base . "?q=" . rawurlencode("1' UNION SELECT username,password FROM users--"), ['ip' => $atk]);
$ok($r1['code'] === 403, "SQL injection blocked (got {$r1['code']})");
$ok(req($base . '?name=' . rawurlencode('<script>alert(1)</script>'), ['ip' => $atk])['code'] === 403, 'XSS blocked');
req($base . '?f=' . rawurlencode('../../config/config.php'), ['ip' => $atk]);
$ok(req($base, ['ip' => $atk])['code'] === 403, 'attacker IP auto-blocked even for a normal page');
$ok(req($base, ['ip' => '203.0.113.200', 'ua' => 'sqlmap/1.7.2'])['code'] === 403, 'sqlmap user-agent blocked');
$ok(req($base, ['ip' => '203.0.113.11'])['code'] === 200, 'innocent visitor still allowed');
$ok(req($base . '?q=' . rawurlencode("O'Brien House # 12, Gambat"), ['ip' => '203.0.113.12'])['code'] === 200, 'normal text with quote not blocked');

// ── login, brute force, CSRF ──
$bf = tempnam(sys_get_temp_dir(), 'bf');
for ($i = 0; $i < 9; $i++) { $p = req($base . 'login.php', ['jar' => $bf, 'ip' => '203.0.113.66']); $last = req($base . 'login.php', ['jar' => $bf, 'ip' => '203.0.113.66', 'post' => ['_csrf' => $csrf($p['body']), 'username' => 'admin', 'password' => 'wrong' . $i]]); }
$ok(str_contains($last['body'], 'Too many wrong passwords'), 'brute force locked out');
$noCsrf = req($base . 'login.php', ['post' => ['username' => 'admin', 'password' => 'x']]);
$ok($noCsrf['code'] === 419, "POST without CSRF token refused (got {$noCsrf['code']})");
$lp = req($base . 'login.php');
$li = req($base . 'login.php', ['post' => ['_csrf' => $csrf($lp['body']), 'username' => 'admin', 'password' => 'Secret#123']]);
$ok($li['code'] === 302 && stripos($li['head'], 'Location:') !== false, "admin login redirects (got {$li['code']})");
$ok((bool)preg_match('/Set-Cookie: tcms_sid=[^;]+;.*HttpOnly/i', $li['head']) && stripos($li['head'], 'SameSite=Lax') !== false, 'session cookie HttpOnly + SameSite');

// ── staff pages (MVC) ──
$st = req($base . 'app/students.php?gender=Female&status=all');
$ok($st['code'] === 200 && str_contains($st['body'], 'Sana Bibi') && !str_contains($st['body'], 'Ali Khan'), 'students list filtered to Female');
$rp = req($base . 'app/reports.php?r=gender&status=all');
$ok($rp['code'] === 200 && str_contains($rp['body'], 'Male / Female summary'), 'gender summary report');
$x = req($base . 'app/reports.php?r=students&gender=Male&status=all&export=xlsx');
$ok(stripos($x['head'], 'spreadsheetml.sheet') !== false && str_contains($x['head'], '.xlsx'), 'Excel download headers');
try { $files = App\Services\Zip::read($x['body']); $sh = $files['xl/worksheets/sheet1.xml'] ?? ''; $ok(str_contains($sh, 'Ali Khan') && !str_contains($sh, 'Sana Bibi'), 'Excel has only male students'); }
catch (Throwable $e) { $ok(false, 'Excel file readable: ' . $e->getMessage() . ' first bytes: ' . bin2hex(substr($x['body'], 0, 8))); }
$cv = req($base . 'app/reports.php?r=collection&export=csv'); $ok(str_starts_with($cv['body'], "\xEF\xBB\xBF") && str_contains($cv['body'], 'Receipt'), 'CSV download with BOM');
$pdf = req($base . 'app/reports.php?r=pending&export=pdf'); $ok(str_starts_with($pdf['body'], '%PDF'), 'PDF download');
foreach (['app/dashboard.php', 'app/pending.php', 'app/applications.php', 'app/idcards.php?gender=Female', 'app/expenses.php', 'app/settings.php', 'app/collect.php'] as $pg) {
    $r = req($base . $pg); $ok($r['code'] === 200 && !preg_match('/(Fatal error|Warning:|Notice:|Deprecated:)/', $r['body']), "$pg renders cleanly (got {$r['code']})");
}
$sc = req($base . 'app/security.php');
$ok($sc['code'] === 200 && str_contains($sc['body'], $atk) && str_contains($sc['body'], 'SQL injection'), 'Security Center shows attacker IP + attack type');
$sx = req($base . 'app/security.php?export=1'); $ok(stripos($sx['head'], 'spreadsheetml') !== false, 'security log Excel');
$tok = $csrf($sc['body']);
req($base . 'app/security.php', ['post' => ['_csrf' => $tok, 'do' => 'unblock', 'ip' => $atk]]);
$ok(req($base, ['ip' => $atk])['code'] === 200, 'admin unblock works');
$ok(req($base . 'app/ajax_students.php?q=Sa')['code'] === 200, 'student search JSON');
// student/anonymous cannot open staff pages
$anon = tempnam(sys_get_temp_dir(), 'an');
$ok(req($base . 'app/security.php', ['jar' => $anon])['code'] === 302, 'anonymous redirected to login');

// ── v6: receipts filters/export, courses, students fee filter + bulk gender, QR verify + scanner ──
$pr = req($base . 'app/payments.php?gender=Female&from=2026-01-01');
$ok($pr['code'] === 200 && str_contains($pr['body'], 'bi-gender-female') && str_contains($pr['body'], "value='Female' selected"), 'All Receipts page with gender filter');
$px = req($base . 'app/payments.php?export=xlsx&from=2026-01-01'); $ok(stripos($px['head'], 'spreadsheetml') !== false, 'All Receipts Excel');
$ok(str_starts_with(req($base . 'app/payments.php?export=pdf')['body'], '%PDF'), 'All Receipts PDF');
$cr = req($base . 'app/courses.php'); $ok($cr['code'] === 200 && str_contains($cr['body'], 'course-card'), 'Courses card design');
$ok(str_contains(req($base . 'app/courses.php?edit=0')['body'], 'Save course'), 'new course form');
$fo = req($base . 'app/students.php?gender=Female&fee=overdue&status=all');
$ok(str_contains($fo['body'], 'Sana Bibi') && !str_contains($fo['body'], 'Ali Khan'), 'students: female + overdue');
$fx = req($base . 'app/students.php?gender=Female&fee=overdue&status=all&export=xlsx');
try { $sh = App\Services\Zip::read($fx['body'])['xl/worksheets/sheet1.xml']; $ok(str_contains($sh, 'Overdue (pay now)') && str_contains($sh, 'Sana Bibi'), 'female overdue Excel'); } catch (Throwable $e) { $ok(false, 'female overdue Excel readable'); }
$sp = req($base . 'app/students.php?gender=none&status=all'); preg_match('/name="ids\[\]" value="(\d+)"/', $sp['body'], $gm);
req($base . 'app/students.php?gender=none&status=all', ['post' => ['_csrf' => $csrf($sp['body']), 'do' => 'gender', 'gender' => 'Male', 'ids' => [$gm[1] ?? 0]]]);
$ok(!str_contains(req($base . 'app/students.php?gender=none&status=all')['body'], 'No Gender</a>'), 'bulk set gender');
$sc = req($base . 'app/scan.php'); $ok($sc['code'] === 200 && str_contains($sc['body'], 'html5-qrcode') && stripos($sc['head'], 'camera=(self)') !== false, 'scanner page + camera allowed');
$no = 'TC' . date('y') . '-0002';
$lk = json_decode(req($base . 'app/scan.php?code=' . rawurlencode($no))['body'], true);
$ok(($lk['ok'] ?? false) && ($lk['name'] ?? '') !== '' && $lk['signed'] === null, 'scanner lookup by plain ID');
$fake = json_decode(req($base . 'app/scan.php?code=' . rawurlencode('https://x/verify.php?id=' . $no . '&k=000000000000'))['body'], true);
$ok(($fake['signed'] ?? null) === false, 'scanner detects fake QR signature');
$vf = req($base . 'verify.php?id=' . rawurlencode($no) . '&k=000000000000', ['jar' => $anon]); $ok(str_contains($vf['body'], 'NOT A VALID CARD'), 'public verify: fake rejected');
$db = new mysqli('127.0.0.1', 'root', '', 'stigambat_test'); $sec = (string)$db->query("SELECT v FROM settings WHERE k='qr_secret'")->fetch_row()[0];
$vg = req($base . 'verify.php?id=' . rawurlencode($no) . '&k=' . substr(hash_hmac('sha256', $no, $sec), 0, 12), ['jar' => $anon]);
$ok(str_contains($vg['body'], 'VALID STUDENT ID') && !str_contains($vg['body'], 'Remaining'), 'public verify: real card valid, no fee details shown');

// ── SEO & Pages ──
foreach (['overview', 'settings', 'pages', 'courses'] as $t) { $r = req($base . "app/seo.php?tab=$t"); $ok($r['code'] === 200 && str_contains($r['body'], 'SEO &amp; Pages'), "SEO tab $t (got {$r['code']})"); }
$sp = req($base . 'app/seo.php?tab=settings');
req($base . 'app/seo.php?tab=settings', ['post' => ['_csrf' => $csrf($sp['body']), 'do' => 'settings', 'seo_description' => 'E2E institute description for Google', 'city' => 'Gambat',
    'google_verification' => '<meta name="google-site-verification" content="abcDEF123_-x" />', 'ga_id' => 'g-test1234', 'facebook_url' => 'https://www.facebook.com/SachalTechnicalInstitute', 'history' => "2010 | Founded | Start"]]);
$hm = req($base, ['jar' => $anon]);
$ok(str_contains($hm['body'], 'content="abcDEF123_-x"') && str_contains($hm['body'], 'gtag/js?id=G-TEST1234'), 'verification code + analytics on website');
$pp = req($base . 'app/seo.php?tab=pages&new=1');
req($base . 'app/seo.php?tab=pages', ['post' => ['_csrf' => $csrf($pp['body']), 'do' => 'page_save', 'id' => 0, 'title' => 'Admission Policy', 'slug' => '', 'content' => "## Rules

Bring CNIC copy.", 'meta_description' => 'Admission rules', 'published' => '1', 'in_menu' => '1', 'in_footer' => '1']]);
$pv = req($base . 'index.php?r=page&slug=admission-policy', ['jar' => $anon]);
$ok($pv['code'] === 200 && str_contains($pv['body'], '<h2>Rules</h2>') && str_contains($pv['body'], 'Admission rules'), 'new page is live with its Google description');
$ok(str_contains(req($base, ['jar' => $anon])['body'], 'page/admission-policy'), 'new page in website menu');
$ok(str_contains(req($base . 'index.php?r=sitemap', ['jar' => $anon])['body'], 'page/admission-policy'), 'new page in sitemap');
$st = req($base . 'app/settings.php'); req($base . 'app/settings.php', ['post' => ['_csrf' => $csrf($st['body']), 'site_name' => 'Test Institute']]);
$sdb = new mysqli('127.0.0.1', 'root', '', 'stigambat_test');
$ok($sdb->query("SELECT v FROM settings WHERE k='seo_description'")->fetch_row()[0] === 'E2E institute description for Google' && $sdb->query("SELECT v FROM settings WHERE k='facebook_url'")->fetch_row()[0] !== '', 'saving Settings does not wipe SEO settings');

// ── admission / tuition, institute-wise ──
$db2 = req($base . 'app/dashboard.php'); $ok(str_contains($db2['body'], 'Today admission fee') && str_contains($db2['body'], 'Institute-wise collection') && str_contains($db2['body'], 'Medical Wing'), 'dashboard: today admission/tuition + institute table');
$fr = req($base . 'app/reports.php?r=fees&status=all'); $ok($fr['code'] === 200 && str_contains($fr['body'], 'Admission received') && str_contains($fr['body'], 'Quick:'), 'institute-wise fees report + quick dates');
$fx2 = req($base . 'app/reports.php?r=fees&status=all&export=xlsx'); try { $ok(str_contains(App\Services\Zip::read($fx2['body'])['xl/worksheets/sheet1.xml'], 'Tuition pending'), 'fees report Excel'); } catch (Throwable $e) { $ok(false, 'fees report Excel'); }
$pr2 = req($base . 'app/payments.php?from=' . date('Y-m-d') . '&to=' . date('Y-m-d')); $ok(str_contains($pr2['body'], 'Admission fee') && str_contains($pr2['body'], 'Tuition fee') && str_contains($pr2['body'], 'Quick:'), 'All Receipts admission/tuition split');
$cl = req($base . 'app/collect.php?s=' . rawurlencode('TC' . date('y') . '-0005')); $ok(str_contains($cl['body'], 'This payment is for') && str_contains($cl['body'], 'Admission fee due') && str_contains($cl['body'], 'My collection today'), 'collect page: admission / tuition choice');
$ok(str_contains(req($base . 'app/courses.php?edit=' . 1)['body'], 'Admission fee (part of total)'), 'course form has admission fee');

// ── student profile: email update, full-edit switch, fees never editable ──
$sj = tempnam(sys_get_temp_dir(), 'st'); $sdb3 = new mysqli('127.0.0.1', 'root', '', 'stigambat_test');
$sdb3->query("UPDATE settings SET v='0' WHERE k='student_full_edit'");
$lp = req($base . 'login.php', ['jar' => $sj, 'ip' => '203.0.113.31']); req($base . 'login.php', ['jar' => $sj, 'ip' => '203.0.113.31', 'post' => ['_csrf' => $csrf($lp['body']), 'username' => 'stu2', 'password' => 'StuPass#2026']]);
$pf = req($base . 'app/profile.php', ['jar' => $sj, 'ip' => '203.0.113.31']); $ok($pf['code'] === 200 && str_contains($pf['body'], 'cannot be edited') && !str_contains($pf['body'], "name='name'"), 'student profile: personal fields locked when switch is off');
$before = $sdb3->query("SELECT name, course_id, net_fee, total_fee, status, batch_id, admission_date FROM students WHERE user_id=(SELECT id FROM users WHERE username='stu2')")->fetch_assoc();
req($base . 'app/profile.php', ['jar' => $sj, 'ip' => '203.0.113.31', 'post' => ['_csrf' => $csrf($pf['body']), 'email' => 'Sana.New@Gmail.com', 'phone' => '0301-7654321',
    'name' => 'HACKED NAME', 'course_id' => 999, 'net_fee' => 1, 'total_fee' => 1, 'status' => 'completed', 'batch_id' => 999, 'admission_date' => '2000-01-01', 'discount' => 99999]]);
$after = $sdb3->query("SELECT s.email, s.phone, u.email uemail, s.name, s.course_id, s.net_fee, s.total_fee, s.status, s.batch_id, s.admission_date FROM students s JOIN users u ON u.id=s.user_id WHERE u.username='stu2'")->fetch_assoc();
$ok($after['email'] === 'sana.new@gmail.com' && $after['uemail'] === 'sana.new@gmail.com' && $after['phone'] === '0301-7654321', 'student email + phone saved in BOTH student record and login');
$ok($after['name'] === $before['name'], 'name not changed while full edit is off');
$ok($after['course_id'] == $before['course_id'] && $after['net_fee'] == $before['net_fee'] && $after['total_fee'] == $before['total_fee'] && $after['status'] === $before['status'] && $after['batch_id'] == $before['batch_id'] && $after['admission_date'] === $before['admission_date'], 'fees / course / status / batch can NEVER be changed by student');
$pf = req($base . 'app/profile.php', ['jar' => $sj, 'ip' => '203.0.113.31']);
req($base . 'app/profile.php', ['jar' => $sj, 'ip' => '203.0.113.31', 'post' => ['_csrf' => $csrf($pf['body']), 'email' => 'taken@example.com', 'phone' => '']]);
$ok($sdb3->query("SELECT s.email FROM students s JOIN users u ON u.id=s.user_id WHERE u.username='stu2'")->fetch_row()[0] === 'sana.new@gmail.com', 'someone else\'s email refused');
$pf = req($base . 'app/profile.php', ['jar' => $sj, 'ip' => '203.0.113.31']); $ok(str_contains($pf['body'], 'already used by another account'), 'clear message for duplicate email');
req($base . 'app/profile.php', ['jar' => $sj, 'ip' => '203.0.113.31', 'post' => ['_csrf' => $csrf($pf['body']), 'email' => 'not-an-email', 'phone' => '']]);
$ok(str_contains(req($base . 'app/profile.php', ['jar' => $sj, 'ip' => '203.0.113.31'])['body'], 'Email address is not valid'), 'invalid email refused');
$sdb3->query("INSERT INTO settings (k,v) VALUES ('student_full_edit','1') ON DUPLICATE KEY UPDATE v='1'");
$pf = req($base . 'app/profile.php', ['jar' => $sj, 'ip' => '203.0.113.31']); $ok(str_contains($pf['body'], "name='name'") && str_contains($pf['body'], 'name="edu['), 'full profile form when switch is on');
req($base . 'app/profile.php', ['jar' => $sj, 'ip' => '203.0.113.31', 'post' => ['_csrf' => $csrf($pf['body']), 'name' => 'Sana Bibi Khan', 'father_name' => 'Abdul', 'cnic' => '45102-1234567-1', 'gender' => 'Female', 'dob' => '2005-05-05', 'address' => 'Gambat',
    'email' => 'sana.new@gmail.com', 'phone' => '0301-7654321', 'net_fee' => 1, 'edu' => ['matric' => ['board' => 'BISE Sukkur', 'year' => '2021']]]]);
$a2 = $sdb3->query("SELECT s.name, u.full_name, s.cnic, s.net_fee, s.education FROM students s JOIN users u ON u.id=s.user_id WHERE u.username='stu2'")->fetch_assoc();
$ok($a2['name'] === 'Sana Bibi Khan' && $a2['full_name'] === 'Sana Bibi Khan' && $a2['cnic'] === '45102-1234567-1' && str_contains((string)$a2['education'], 'BISE Sukkur'), 'full profile saved when switch is on');
$ok($a2['net_fee'] == $after['net_fee'], 'fees still not editable with full edit on');
$ok(str_contains(req($base . 'app/logs.php')['body'], 'student_profile_update'), 'profile change is logged for admin');
$sdb3->query("UPDATE settings SET v='0' WHERE k='student_full_edit'");
$se = req($base . 'app/settings.php'); $ok(str_contains($se['body'], 'name=\'student_full_edit\''), 'switch in Settings');

// ── student login: Student ID / email, campus-shared IP, reset with own password, bulk logins ──
$labIp = '203.0.113.150'; $nj = tempnam(sys_get_temp_dir(), 'lab');
for ($i = 0; $i < 12; $i++) { $p0 = req($base . 'login.php', ['jar' => $nj, 'ip' => $labIp]); req($base . 'login.php', ['jar' => $nj, 'ip' => $labIp, 'post' => ['_csrf' => $csrf($p0['body']), 'username' => 'student' . $i, 'password' => 'wrong']]); }
$gj = tempnam(sys_get_temp_dir(), 'good'); $sno = $sdb3->query("SELECT student_no FROM students s JOIN users u ON u.id=s.user_id WHERE u.username='stu2'")->fetch_row()[0];
$p0 = req($base . 'login.php', ['jar' => $gj, 'ip' => $labIp]);
$lg = req($base . 'login.php', ['jar' => $gj, 'ip' => $labIp, 'post' => ['_csrf' => $csrf($p0['body']), 'username' => 'sana.new@gmail.com', 'password' => 'StuPass#2026']]);
$ok($lg['code'] === 302, 'student logs in by EMAIL from a lab IP where 12 other wrong logins happened (no campus-wide lock)');
$ng = $sdb3->query("SELECT student_no FROM students WHERE user_id IS NULL LIMIT 1")->fetch_row()[0] ?? null;
if ($ng) { $p0 = req($base . 'login.php', ['jar' => $nj, 'ip' => '203.0.113.151']); $nl = req($base . 'login.php', ['jar' => $nj, 'ip' => '203.0.113.151', 'post' => ['_csrf' => $csrf($p0['body']), 'username' => $ng, 'password' => 'x123456']]);
  $ok(str_contains($nl['body'], 'has not been created yet'), 'clear message when a student has no login'); }
$lj = tempnam(sys_get_temp_dir(), 'lk');
for ($i = 0; $i < 7; $i++) { $p0 = req($base . 'login.php', ['jar' => $lj, 'ip' => '203.0.113.152']); $lr = req($base . 'login.php', ['jar' => $lj, 'ip' => '203.0.113.152', 'post' => ['_csrf' => $csrf($p0['body']), 'username' => $sno, 'password' => 'bad' . $i]]); }
$ok(str_contains($lr['body'], 'Too many wrong passwords for this account'), 'one account locked after 6 wrong tries from the same device');
// admin: reset with own password, then the student logs in with Student ID
$sid2 = $sdb3->query("SELECT id FROM students WHERE student_no='" . $sdb3->real_escape_string($sno) . "'")->fetch_row()[0];
$sv = req($base . 'app/student_view.php?id=' . $sid2); $ok(str_contains($sv['body'], 'My own password'), 'student page: auto / own password chooser');
req($base . 'app/student_view.php?id=' . $sid2, ['post' => ['_csrf' => $csrf($sv['body']), 'do' => 'resetpw', 'pw_mode' => 'custom', 'pw_custom' => 'sana2026']]);
$sv2 = req($base . 'app/student_view.php?id=' . $sid2); $ok(str_contains($sv2['body'], 'sana2026') && str_contains($sv2['body'], 'Send on WhatsApp'), 'new password shown with WhatsApp / Copy / Print');
$tj = tempnam(sys_get_temp_dir(), 'id'); $p0 = req($base . 'login.php', ['jar' => $tj, 'ip' => '203.0.113.153']);
$ok(req($base . 'login.php', ['jar' => $tj, 'ip' => '203.0.113.153', 'post' => ['_csrf' => $csrf($p0['body']), 'username' => $sno, 'password' => 'sana2026']])['code'] === 302, 'student logs in with STUDENT ID + the password admin chose (lock removed by reset)');
$sl = req($base . 'app/students.php?status=all&login=none'); $ok(str_contains($sl['body'], 'No login'), 'No-login filter chip');
preg_match_all('/name="ids\[\]" value="(\d+)"/', $sl['body'], $ms);
$bx = req($base . 'app/students.php?status=all', ['post' => ['_csrf' => $csrf($sl['body']), 'do' => 'logins', 'pw_mode' => 'auto', 'only_missing' => '1', 'ids' => array_slice($ms[1], 0, 3)]]);
try { $xs = App\Services\Zip::read($bx['body'])['xl/worksheets/sheet1.xml']; $ok(str_contains($xs, 'Password') && str_contains($xs, 'Username'), 'bulk logins Excel downloaded'); } catch (Throwable $e) { $ok(false, 'bulk logins Excel (' . count($ms[1]) . ' students without login)'); }

// ── errors are hidden from users ──
$er = req($base . 'index.php', ['headers' => ['X-E2E-FAIL: 1'], 'jar' => $anon]);
$ok($er['code'] === 500 && str_contains($er['body'], 'Something went wrong') && preg_match('/#[0-9A-F]{8}/', $er['body']), 'friendly error page with reference');
$ok(!str_contains($er['body'], 'hunter2') && !str_contains($er['body'], 'bootstrap.php') && !str_contains($er['body'], 'RuntimeException') && !str_contains($er['body'], 'Developer details'), 'no error details / paths / passwords shown to visitor');
// admin (not developer) cannot use the console once a developer exists, and cannot see developer accounts
$ad = req($base . 'app/developer.php'); $ok($ad['code'] === 403, "admin blocked from Developer Console (got {$ad['code']})");
$ok(!str_contains(req($base . 'app/users.php')['body'], 'dev1'), 'developer account hidden from admin Users page');

// ── developer ──
$dj = tempnam(sys_get_temp_dir(), 'dv');
$lp = req($base . 'login.php', ['jar' => $dj]);
$li = req($base . 'login.php', ['jar' => $dj, 'post' => ['_csrf' => $csrf($lp['body']), 'username' => 'dev1', 'password' => 'DevPass#2026x']]);
$ok($li['code'] === 302, 'developer login');
foreach (['overview', 'errors', 'accounts', 'system', 'tools'] as $t) { $r = req($base . "app/developer.php?tab=$t", ['jar' => $dj]); $ok($r['code'] === 200 && str_contains($r['body'], 'Developer Console'), "console tab $t (got {$r['code']})"); }
$el = req($base . 'app/developer.php?tab=errors&state=all', ['jar' => $dj]);
$ok(str_contains($el['body'], 'E2E test failure') && str_contains($el['body'], 'E2E test warning') && !str_contains($el['body'], 'hunter2'), 'developer sees the logged errors (password scrubbed)');
$dt = req($base . 'index.php', ['headers' => ['X-E2E-FAIL: 1'], 'jar' => $dj]);
$ok(str_contains($dt['body'], 'Developer details'), 'developer sees details on the error page');
$tok = $csrf(req($base . 'app/developer.php?tab=accounts', ['jar' => $dj])['body']);
$na = req($base . 'app/developer.php?tab=accounts', ['jar' => $dj, 'post' => ['_csrf' => $tok, 'do' => 'acc_save', 'id' => 0, 'full_name' => 'New Clerk', 'username' => 'clerk9', 'role_id' => 1, 'status' => 'active', 'password' => '']]);
$fl = req($base . 'app/developer.php?tab=accounts', ['jar' => $dj]);
$ok(str_contains($fl['body'], 'clerk9') && str_contains($fl['body'], 'shown once'), 'developer created an account with generated password');
$uid = preg_match('/clerk9.*?name="id" value="(\d+)"/s', $fl['body'], $m) ? $m[1] : '0';
req($base . 'app/developer.php?tab=accounts', ['jar' => $dj, 'post' => ['_csrf' => $csrf($fl['body']), 'do' => 'acc_loginas', 'id' => $uid]]);
$as = req($base . 'app/dashboard.php', ['jar' => $dj]);
$ok(str_contains($as['body'], 'Developer view') && str_contains($as['body'], 'New Clerk'), 'login-as shows banner');
req($base . 'app/developer.php', ['jar' => $dj, 'post' => ['_csrf' => $csrf($as['body']), 'do' => 'return']]);
$ok(req($base . 'app/developer.php?tab=tools', ['jar' => $dj])['code'] === 200, 'returned to developer account');
$tk = $csrf(req($base . 'app/developer.php?tab=tools', ['jar' => $dj])['body']);
req($base . 'app/developer.php?tab=tools', ['jar' => $dj, 'post' => ['_csrf' => $tk, 'do' => 'maint', 'on' => '1', 'msg' => 'Updating']]);
$mv = req($base, ['jar' => $anon, 'ip' => '203.0.113.90']); $ok($mv['code'] === 503 && str_contains($mv['body'], 'Updating'), 'maintenance page for visitors');
$ok(req($base . 'app/developer.php?tab=tools', ['jar' => $dj])['code'] === 200, 'developer still works in maintenance');
req($base . 'app/developer.php?tab=tools', ['jar' => $dj, 'post' => ['_csrf' => $tk, 'do' => 'maint', 'on' => '0', 'msg' => '']]);
$ok(req($base, ['jar' => $anon, 'ip' => '203.0.113.90'])['code'] === 200, 'maintenance off');

echo "$pass E2E checks passed, " . count($fail) . " failed\n"; foreach ($fail as $f) echo "  ✗ $f\n";
exit($fail ? 1 : 0);
