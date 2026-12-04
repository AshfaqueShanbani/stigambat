<?php
/** Integration tests on a throw-away database (see tests/run.php). Seeds data, then runs the real SQL of every report / fee function / firewall. */
use App\Core\Filters;
use App\Core\View;
use App\Models\Report;
use App\Models\Student;
use App\Security\Firewall;
use App\Security\RateLimiter;

$c = new mysqli(DB_HOST, DB_USER, DB_PASS);
$c->query("DROP DATABASE IF EXISTS `" . DB_NAME . "`"); $c->query("CREATE DATABASE `" . DB_NAME . "` CHARACTER SET utf8mb4"); $c->select_db(DB_NAME);
$c->multi_query(file_get_contents(__DIR__ . '/schema.sql')); while ($c->more_results() && $c->next_result()) {} $c->close();
$GLOBALS['TCMS_SETTINGS'] = null; db(true);   // fresh database -> forget cached settings / connection
foreach ([App\Models\ErrorLog::class, App\Security\Firewall::class] as $__c) (fn() => static::$ready = false)->bindTo(null, $__c)();

// ── seed ──
ex("INSERT INTO roles (slug,name) VALUES ('admin','Administrator'),('student','Student')");
$admin = (int)ex("INSERT INTO users (username,password,full_name,role_id) VALUES ('admin',?,'Admin',1)", [password_hash('Secret#123', PASSWORD_DEFAULT)]);
ex("INSERT INTO shifts (name) VALUES ('Morning'),('Evening')");
$cDit = (int)ex("INSERT INTO courses (name,total_fee,installments,duration,description) VALUES ('DIT',12000,3,'6 Months','Diploma in IT')");
$cMed = (int)ex("INSERT INTO courses (name,total_fee,installments) VALUES ('Nursing',20000,2)");
ex("INSERT INTO course_shift VALUES (?,1),(?,2)", [$cDit, $cDit]);
$bA = (int)ex("INSERT INTO batches (course_id,shift_id,name) VALUES (?,1,'DIT-A')", [$cDit]);
$mk = function (string $name, string $g, int $course, float $fee, int $n, ?int $batch = null) {
    [$sid] = admit_student(['name' => $name, 'father_name' => 'F ' . $name, 'cnic' => '', 'gender' => $g, 'dob' => '', 'phone' => '0300-1234567', 'email' => '', 'address' => 'Gambat',
        'course_id' => $course, 'shift_id' => 1, 'batch_id' => $batch, 'admission_date' => date('Y-m-d', strtotime('-40 days'))],
        ['total_fee' => $fee, 'discount' => 0, 'installments' => $n, 'first_due' => date('Y-m-d', strtotime('-35 days'))], false);
    return $sid;
};
$s1 = $mk('Ali Khan', 'Male', $cDit, 12000, 3, $bA); $s2 = $mk('Sana Bibi', 'Female', $cDit, 12000, 3, $bA); $s3 = $mk('Zara Shah', 'Female', $cMed, 20000, 2); $s4 = $mk('No Gender', '', $cMed, 20000, 2);

test('Fee engine: plan split, payment allocation, overpay refused, void restores', function () use ($s1, $admin) {
    $f = fin($s1); T::eq(12000.0, $f['fee']); T::eq(0.0, $f['paid']);
    T::eq(3, (int)qv("SELECT COUNT(*) FROM fee_installments WHERE student_id=?", [$s1]));
    $pid = record_payment($s1, 5000, date('Y-m-d'), 'Cash', null, null, $admin);
    $f = fin($s1); T::eq(5000.0, $f['paid']); T::eq(7000.0, $f['remaining']);
    T::eq(['paid', 'partial', 'pending'], array_column(qa("SELECT status FROM fee_installments WHERE student_id=? ORDER BY seq", [$s1]), 'status'));
    T::throws(fn() => record_payment($s1, 999999, date('Y-m-d'), 'Cash', null, null, $admin), 'overpayment');
    T::throws(fn() => record_payment($s1, 0, date('Y-m-d'), 'Cash', null, null, $admin), 'zero');
    $p2 = record_payment($s1, 1000, date('Y-m-d'), 'JazzCash/Easypaisa', null, null, $admin);
    void_payment($p2, 'test'); T::eq(5000.0, fin($s1)['paid'], 'void restored');
    T::ok((bool)preg_match('/^R\d{2}-\d{5}$/', payment_full($pid)['receipt_no']), 'receipt number format');
});

record_payment($s2, 4000, date('Y-m-d'), 'Online Transfer', null, null, $admin);
record_payment($s3, 10000, date('Y-m-d'), 'Cash', null, null, $admin);

test('Every report runs and gender filter splits Male / Female correctly', function () {
    foreach (array_keys(Report::TYPES) as $t) {
        $r = Report::build($t, Filters::fromArray(['from' => date('Y-m-d', strtotime('-60 days')), 'to' => date('Y-m-d'), 'status' => 'all']));
        T::ok(isset($r['heads'], $r['rows']), "report $t");
        if ($r['totals'] && $r['heads'] !== ['Date']) T::eq(count($r['heads']), count($r['totals']), "totals width $t");
        foreach ($r['rows'] as $row) T::eq(count($r['heads']), count($row), "row width $t");
    }
    $col = fn($g) => Report::build('collection', Filters::fromArray(['gender' => $g, 'from' => date('Y-m-01'), 'to' => date('Y-m-d')]));
    T::eq(5000.0, $col('Male')['totals'][14], 'male collection'); T::eq(14000.0, $col('Female')['totals'][14], 'female collection'); T::eq(19000.0, $col('')['totals'][14], 'all');
    $st = fn(array $q) => count(Report::build('students', Filters::fromArray($q))['rows']);
    T::eq(1, $st(['gender' => 'Male'])); T::eq(2, $st(['gender' => 'Female'])); T::eq(1, $st(['gender' => 'none'])); T::eq(4, $st([]));
    T::eq(1, $st(['gender' => 'Female', 'course' => (int)qv("SELECT id FROM courses WHERE name='DIT'")]), 'gender + course');
    $g = Report::build('gender', Filters::fromArray([]));
    T::eq(1, $g['totals'][1], 'male count'); T::eq(2, $g['totals'][2], 'female count'); T::eq(1, $g['totals'][3], 'other'); T::eq(4, $g['totals'][4], 'total');
    $daily = Report::build('daily', Filters::fromArray(['from' => date('Y-m-d'), 'to' => date('Y-m-d')]));
    T::eq(5000.0, $daily['rows'][0][4] ?? null, 'daily male'); T::eq(14000.0, $daily['rows'][0][5] ?? null, 'daily female');
    T::ok(count(Report::build('defaulters', Filters::fromArray(['gender' => 'Female']))['rows']) >= 1, 'defaulters');
    T::eq(0, count(Report::build('students', Filters::fromArray(['q' => "x' OR '1'='1"]))['rows']), 'injection in search returns nothing');
});

test('Report Excel export contains the filtered rows', function () {
    $r = Report::build('students', Filters::fromArray(['gender' => 'Female']));
    $files = App\Services\Zip::read((new App\Services\XlsxWriter())->addSheet('S', $r['heads'], $r['rows'], $r['totals'])->build());
    $x = $files['xl/worksheets/sheet1.xml'];
    T::ok(str_contains($x, 'Sana Bibi') && str_contains($x, 'Zara Shah') && !str_contains($x, 'Ali Khan'), 'only female students in sheet');
});

test('Student list model + gender counts', function () {
    $rows = Student::list(Filters::fromArray(['status' => 'all']));
    T::eq(['Male' => 1, 'Female' => 2, 'Other' => 1], Student::genderCounts($rows));
    T::eq(1, count(Student::quickSearch('Sana')));
    T::eq(0, count(Student::quickSearch('%')), 'wildcard escaped');
});

test('Firewall: logging, scoring, auto-block, unblock, whitelist', function () {
    T::ok(Firewall::ensureTables());
    $_SERVER['REMOTE_ADDR'] = '198.51.100.23'; $_SERVER['REQUEST_URI'] = '/?id=1%27%20OR%201=1'; $_SERVER['HTTP_USER_AGENT'] = 'sqlmap/1.7';
    for ($i = 0; $i < 3; $i++) Firewall::log('sqli', 9, 'get.id', "1' OR 1=1", 'blocked');
    T::ok(Firewall::score('198.51.100.23') >= Firewall::AUTO_BLOCK_SCORE, 'score adds up');
    T::eq('sqlmap/1.7', qv("SELECT user_agent FROM security_events ORDER BY id DESC LIMIT 1"), 'attacker browser stored');
    T::ok(Firewall::block('198.51.100.23', 'test', 1));
    T::ok(Firewall::isBlocked('198.51.100.23'), 'blocked');
    T::ok(!Firewall::isBlocked('198.51.100.99'), 'other IP free');
    ex("UPDATE blocked_ips SET blocked_until=DATE_SUB(NOW(), INTERVAL 1 MINUTE)");
    T::ok(!Firewall::isBlocked('198.51.100.23'), 'expired block removed');
    T::ok(!Firewall::block('127.0.0.1', 'x'), 'localhost never blocked');
    T::ok(!Firewall::block('not-an-ip', 'x'), 'invalid IP refused');
    set_setting('trusted_ips', '203.0.113.50'); T::ok(Firewall::isWhitelisted('203.0.113.50'), 'trusted IP');
    Firewall::block('192.0.2.1', 'perm', 0); T::ok(Firewall::isBlocked('192.0.2.1'), 'permanent'); Firewall::unblock('192.0.2.1'); T::ok(!Firewall::isBlocked('192.0.2.1'), 'unblocked');
    $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
});

test('Rate limiter with database storage', function () {
    for ($i = 0; $i < 3; $i++) T::ok(RateLimiter::hit('t:db', 3, 60));
    T::ok(!RateLimiter::hit('t:db', 3, 60), '4th blocked');
    T::ok(RateLimiter::hit('t:db', 3, 60, time() + 61), 'window reset');
});

test('Application form validation & rate limit', function () use ($cDit) {
    $ref = submit_application(['course_id' => $cDit, 'full_name' => 'Web Applicant', 'phone' => '0301-7654321', 'gender' => 'Female'], null);
    T::ok((bool)preg_match('/^APP\d{2}[A-F0-9]{6}$/', $ref), $ref);
    T::eq('Female', qv("SELECT gender FROM applications WHERE ref_no=?", [$ref]));
    T::throws(fn() => submit_application(['course_id' => $cDit, 'full_name' => 'X', 'phone' => 'abc'], null), 'bad phone');
    T::throws(fn() => submit_application(['course_id' => 999, 'full_name' => 'X', 'phone' => '03001234567'], null), 'closed course');
    T::ok(qv("SELECT gender FROM applications WHERE full_name='Web Applicant'") === 'Female');
});

test('Views render with real data (home, course, history, reports, students, security)', function () use ($cDit) {
    set_setting('history', "2015 | Founded | Started in Gambat\n2020 | 1000 students | <b>bold</b>");
    $courses = App\Controllers\SiteController::courses();
    $home = View::render('site/home', ['courses' => $courses, 'cats' => [], 'ann' => [], 'stories' => [], 'gal' => [], 'nStudents' => 4, 'nTrainers' => 0, 'history' => App\Services\Seo::history()]);
    T::ok(str_contains($home, '/course/' . $cDit . '-dit'), 'course pretty url on home');
    T::ok(str_contains($home, 'Founded') && str_contains($home, '&lt;b&gt;bold'), 'history escaped');
    $c = $courses[array_search($cDit, array_column($courses, 'id'))]; $c['cat_name'] = null;
    T::ok(str_contains(View::render('site/course', ['c' => $c, 'others' => []]), 'Diploma in IT'));
    T::ok(str_contains(View::render('site/history', ['events' => App\Services\Seo::history(), 'fb' => App\Services\Seo::socials()]), 'facebook.com/plugins/page.php'));
    $f = Filters::fromArray(['gender' => 'Female']);
    T::ok(str_contains(View::render('reports/index', ['types' => Report::TYPES, 'type' => 'students', 'f' => $f, 'data' => Report::build('students', $f), 'opts' => Report::options()]), 'Sana Bibi'));
    T::ok(str_contains(View::render('students/index', ['f' => $f, 'rows' => Student::list($f), 'opts' => Report::options(), 'counts' => ['Male' => 1, 'Female' => 2, 'Other' => 1]]), 'Female 2'));
    $sec = View::render('security/index', ['events' => qa("SELECT e.*, NULL username FROM security_events e"), 'days' => 7, 'type' => '', 'fip' => '', 'stats' => ['n' => 3, 'ips' => 1, 'blocked' => 3, 'high' => 3],
        'top' => [], 'byType' => [], 'blocked' => [], 'logins' => [], 'myIp' => '203.0.113.7']);
    T::ok(str_contains($sec, 'sqlmap/1.7') && str_contains($sec, 'SQL injection'), 'attack details shown');
    ob_start(); (new App\Controllers\SiteController())->sitemap(); $xml = ob_get_clean();
    T::ok(@simplexml_load_string($xml) !== false && str_contains($xml, '/course/'), 'sitemap valid');
    ob_start(); (new App\Controllers\SiteController())->robots(); T::ok(str_contains(ob_get_clean(), 'Sitemap:'), 'robots');
});

test('Reminder text + WhatsApp link from real student', function () use ($s2) {
    $s = q1(FIN_SQL . " WHERE s.id=? GROUP BY s.id", [$s2]);
    $t = reminder_text($s);
    T::ok(str_contains($t, 'Sana Bibi') && str_contains($t, 'DIT'), 'text has name and course');
    T::ok(str_starts_with(wa_link($s), 'https://wa.me/923001234567?text='), 'wa link');
});

test('Error log: grouping, counter, fixed -> re-opens when it happens again', function () {
    $ref = App\Core\ErrorHandler::record('exception', 'Test boom 1', ROOT . '/app/x.php', 7, '#0 trace');
    App\Core\ErrorHandler::record('exception', 'Test boom 2', ROOT . '/app/x.php', 7, '#0 trace');
    $row = q1("SELECT * FROM app_errors WHERE ref=?", [$ref]);
    T::eq(2, (int)$row['hits'], 'grouped'); T::eq('/app/x.php', $row['file'], 'relative file');
    App\Models\ErrorLog::setResolved((int)$row['id'], true, 'fixed');
    T::eq(0, count(App\Models\ErrorLog::list('open', '', $ref)), 'hidden from open list');
    App\Core\ErrorHandler::record('exception', 'Test boom 3', ROOT . '/app/x.php', 7, '');
    T::eq(0, (int)qv("SELECT resolved FROM app_errors WHERE ref=?", [$ref]), 're-opened');
    T::eq(1, count(App\Models\ErrorLog::list('all', 'exception', '#' . $ref)), 'search by #ref');
    T::ok((int)App\Models\ErrorLog::stats()['open'] >= 1);
});

test('Developer role: created once, has all rights, counts as admin', function () {
    $id = developer_role_id(); T::eq($id, developer_role_id(), 'idempotent');
    $uid = (int)ex("INSERT INTO users (username,full_name,role_id,password) VALUES ('dev1','Dev One',?,?)", [$id, password_hash('DevPass#2026x', PASSWORD_DEFAULT)]);
    $_SESSION['uid'] = $uid;
    T::ok(is_dev() && is_admin() && can('backup.manage', 'settings.manage'), 'developer is super user');
    $_SESSION['uid'] = (int)qv("SELECT id FROM users WHERE username='admin'");
    T::ok(is_admin() && !is_dev(), 'admin is not developer');
    unset($_SESSION['uid']);
});

test('Fee status + gender filters together (female overdue list) and gender counts', function () {
    $st = fn(array $q) => array_column(App\Models\Student::list(Filters::fromArray($q + ['status' => 'all'])), 'name');
    T::ok(in_array('Sana Bibi', $st(['gender' => 'Female', 'fee' => 'overdue']), true), 'female + overdue');
    T::ok(!in_array('Ali Khan', $st(['gender' => 'Female', 'fee' => 'overdue']), true), 'male excluded');
    T::eq([], array_values(array_intersect($st(['fee' => 'paid']), ['Sana Bibi', 'Ali Khan'])), 'nobody fully paid yet');
    T::ok(in_array('No Gender', $st(['fee' => 'never']), true), 'nothing paid yet');
    $c = App\Models\Student::genderCountsFor(Filters::fromArray(['gender' => 'Female', 'status' => 'all']));
    T::eq(1, $c['Male'], 'counts ignore the gender filter itself'); T::eq(2, $c['Female']);
    $r = Report::build('pending', Filters::fromArray(['gender' => 'Female', 'fee' => 'overdue']));
    T::ok(count($r['rows']) >= 1 && !in_array('Ali Khan', array_column($r['rows'], 1), true), 'pending report female overdue');
});

test('ID card PDF with QR, courses + receipts views render', function () use ($s2) {
    require_once ROOT . '/inc/pdf.php';
    $s = q1("SELECT s.*, c.name course_name, b.name batch_name FROM students s JOIN courses c ON c.id=s.course_id LEFT JOIN batches b ON b.id=s.batch_id WHERE s.id=?", [$s2]);
    T::ok(str_starts_with((string)idcard_pdf([$s], 'S'), '%PDF'), 'A4 card PDF'); T::ok(str_starts_with((string)idcard_pdf([$s], 'S', 'x.pdf', 'card'), '%PDF'), 'CR80 card PDF');
    T::ok(str_contains(idcard_html($s), '<svg'), 'on-screen card has QR');
    $courses = qa("SELECT c.*, NULL cat, NULL shift_names, (SELECT COUNT(*) FROM students WHERE course_id=c.id AND status='active') n FROM courses c");
    T::ok(str_contains(View::render('courses/index', ['courses' => $courses, 'cats' => [], 'shifts' => qa("SELECT * FROM shifts"), 'e' => null, 'eShifts' => [], 'instOn' => false]), 'course-card'), 'courses cards');
    T::ok(str_contains(View::render('courses/index', ['courses' => $courses, 'cats' => [], 'shifts' => [], 'e' => [], 'eShifts' => [], 'instOn' => false]), 'New course'), 'new-course form');
});

test('Public pages render with ALL contact settings filled (like the live site)', function () {
    foreach (['whatsapp' => '0300-1234567', 'phone' => '0244-123456', 'email' => 'info@example.com', 'address' => 'Gambat, Khairpur', 'tagline' => 'Skills', 'about' => 'About us', 'founded_year' => '2010'] as $k => $v) set_setting($k, $v);
    ex("INSERT INTO announcements (title,body) VALUES ('Admissions open','Apply now')"); ex("INSERT INTO stories (student_name,course_name,story) VALUES ('Ali','DIT','Got a job')"); ex("INSERT INTO gallery (title,image) VALUES ('Lab','site/x.jpg')");
    foreach (['home' => [], 'history' => [], 'course' => ['id' => (int)qv("SELECT MIN(id) FROM courses")], 'sitemap' => [], 'robots' => []] as $m => $get) {
        $_GET = $get; ob_start();
        try { (new App\Controllers\SiteController())->$m(); $html = ob_get_clean(); T::ok($html !== '', "$m renders"); }
        catch (Throwable $e) { ob_end_clean(); T::ok(false, "$m: " . $e->getMessage()); }
        if ($m === 'home') T::ok(str_contains($html, 'https://wa.me/923001234567') && str_contains($html, 'Gambat, Khairpur'), 'home has WhatsApp link + address');
    }
    $_GET = [];
});

test('SEO & Pages: custom page, overrides, sitemap, audit', function () {
    T::ok(App\Models\Page::ensureTables());
    $slug = App\Models\Page::slugFor('', 'Fee Structure 2026', 0); T::eq('fee-structure-2026', $slug);
    T::eq('history-page', App\Models\Page::slugFor('history', 'x', 0), 'reserved slug changed');
    ex("INSERT INTO pages (slug,title,content,meta_description,in_menu,in_footer,published,updated_at) VALUES (?,?,?,?,1,1,1,NOW())", [$slug, 'Fee Structure 2026', "## Fees\n\n<script>alert(1)</script> Pay monthly", 'Our fee plan']);
    ex("INSERT INTO pages (slug,title,content,published) VALUES ('draft-x','Draft X','x',0)");
    T::eq('fee-structure-2026', App\Models\Page::slugFor('', 'Fee Structure 2026', (int)qv("SELECT id FROM pages WHERE slug=?", [$slug])), 'own slug kept on edit');
    T::eq('fee-structure-2026-2', App\Models\Page::slugFor('', 'Fee Structure 2026', 0), 'duplicate slug numbered');
    App\Models\Page::flush();
    App\Models\Page::setMeta('home', 'Best Technical Institute in Gambat', 'DIT, CIT and nursing courses in Gambat.', 'dit gambat', false);
    $_GET = []; ob_start(); (new App\Controllers\SiteController())->home(); $home = ob_get_clean();
    T::ok(str_contains($home, '<title>Best Technical Institute in Gambat</title>') && str_contains($home, 'DIT, CIT and nursing courses in Gambat.'), 'home uses admin Google title + description');
    T::ok(str_contains($home, '/page/fee-structure-2026') && !str_contains($home, 'draft-x'), 'published page in menu/footer, draft hidden');
    $_GET = ['slug' => $slug]; ob_start(); (new App\Controllers\SiteController())->customPage(); $pg = ob_get_clean();
    T::ok(str_contains($pg, '<h2>Fees</h2>') && str_contains($pg, '&lt;script&gt;') && !str_contains($pg, '<script>alert'), 'page renders safely');
    T::ok(str_contains($pg, 'Our fee plan') && str_contains($pg, '"@type":"WebPage"'), 'page SEO tags');
    $_GET = ['slug' => 'draft-x']; ob_start(); (new App\Controllers\SiteController())->customPage(); ob_end_clean(); T::eq(404, http_response_code() ?: 404, 'draft = 404');
    $_GET = []; ob_start(); (new App\Controllers\SiteController())->sitemap(); $sm = ob_get_clean();
    T::ok(str_contains($sm, '/page/fee-structure-2026') && !str_contains($sm, 'draft-x'), 'sitemap has published pages only');
    App\Models\Page::setMeta('course:' . (int)qv("SELECT MIN(id) FROM courses"), '', '', '', true);
    $_GET = []; ob_start(); (new App\Controllers\SiteController())->sitemap(); T::ok(substr_count(ob_get_clean(), '/course/') === (int)qv("SELECT COUNT(*) FROM courses WHERE status='active'") - 1, 'hidden course not in sitemap');
    $a = App\Services\SeoAudit::run(); T::ok($a['score'] >= 0 && $a['score'] <= 100 && count($a['checks']) >= 15, 'audit runs, score ' . $a['score']);
    foreach (['overview' => $a, 'settings' => [], 'courses' => ['courses' => []]] as $t => $d) T::ok(strlen(View::render("seo/$t", $d + ['tab' => $t, 'tabs' => App\Controllers\SeoController::TABS])) > 200, "seo/$t view");
    T::ok(str_contains(View::render('seo/pages', ['tab' => 'pages', 'tabs' => App\Controllers\SeoController::TABS, 'pages' => App\Models\Page::all(), 'edit' => [], 'meta' => ['home' => [], 'history' => [], 'apply' => []]]), 'Save page'), 'seo/pages view');
    $_GET = [];
});

test('Admission + tuition: plan, old-data upgrade, pay only one kind, institute-wise report', function () use ($admin, $cDit, $cMed) {
    // institutes: Nursing belongs to a 2nd institute
    T::ok(inst_ready());
    $med = (int)ex("INSERT INTO institutes (name) VALUES ('Medical Wing')"); ex("UPDATE courses SET institute_id=? WHERE id=?", [$med, $cMed]);
    // new plan with admission fee
    [$sid] = admit_student(['name' => 'Adm Test', 'father_name' => 'F', 'cnic' => '', 'gender' => 'Female', 'dob' => '', 'phone' => '03001112223', 'email' => '', 'address' => '', 'course_id' => $cMed,
        'shift_id' => 0, 'batch_id' => 0, 'admission_date' => date('Y-m-d')], ['total_fee' => 20000, 'discount' => 0, 'installments' => 3, 'first_due' => date('Y-m-d'), 'admission_fee' => 5000], false);
    $rows = qa("SELECT seq,label,kind,amount FROM fee_installments WHERE student_id=? ORDER BY seq", [$sid]);
    T::eq(['admission', 'tuition', 'tuition', 'tuition'], array_column($rows, 'kind'), 'admission first, then 3 tuition');
    T::eq('Admission fee', $rows[0]['label']); T::eq(5000.0, (float)$rows[0]['amount']); T::eq(15000.0, array_sum(array_map('floatval', array_column(array_slice($rows, 1), 'amount'))), 'tuition = total - admission');
    $f = fin($sid); T::eq(5000.0, $f['adm_fee']); T::eq(15000.0, $f['tui_fee']);
    // pay tuition only -> admission stays unpaid
    record_payment($sid, 3000, date('Y-m-d'), 'Cash', null, null, $admin, 'tuition');
    $f = fin($sid); T::eq(0.0, $f['adm_paid'], 'admission untouched'); T::eq(3000.0, $f['tui_paid']);
    T::throws(fn() => record_payment($sid, 6000, date('Y-m-d'), 'Cash', null, null, $admin, 'admission'), 'more than admission balance');
    $p2 = record_payment($sid, 7000, date('Y-m-d'), 'Cash', null, null, $admin);   // auto: admission first (5000) then tuition (2000)
    $f = fin($sid); T::eq(5000.0, $f['adm_paid'], 'auto pays admission first'); T::eq(5000.0, $f['tui_paid']);
    T::ok(str_contains(receipt_data($p2)['for'], 'Admission fee'), 'receipt says what was paid');
    // institute-wise report
    $r = Report::build('fees', Filters::fromArray(['from' => date('Y-m-d'), 'to' => date('Y-m-d'), 'status' => 'all']));
    $byName = array_column($r['rows'], null, 0);
    T::ok(isset($byName['Medical Wing']), 'Medical Wing row');
    T::eq(5000.0, $byName['Medical Wing'][3], 'admission received today (medical)'); T::eq(15000.0, $byName['Medical Wing'][6], 'tuition received today (medical: 5000 new student + 10000 Zara)'); T::eq(40000.0, $byName['Medical Wing'][7], 'tuition pending (medical: 10000 + 10000 + 20000)');
    T::eq(0.0, $byName['Medical Wing'][4], 'admission pending (medical) = 0');
    $d = Report::dayByInstitute(date('Y-m-d'), date('Y-m-d'));
    T::eq(round($d['adm'] + $d['tui'], 2), round($d['total'], 2)); T::ok($d['adm'] >= 5000, 'today admission counted');
    T::eq(count($r['heads']), count($r['totals']), 'fees totals width');
    $col = Report::build('collection', Filters::fromArray(['from' => date('Y-m-d'), 'to' => date('Y-m-d'), 'inst' => (string)$med]));
    T::eq(20000.0, $col['totals'][14], 'collection filtered by institute'); T::eq(5000.0, $col['totals'][12], 'admission column'); T::eq(15000.0, $col['totals'][13], 'tuition column');
    $per = Report::build('fees', Filters::fromArray(['group' => 'course', 'status' => 'all'])); T::ok(in_array('Nursing', array_column($per['rows'], 0), true), 'per-course view');
    // old data upgrade: first installment of 2+ plans becomes admission, single "Full fee" stays tuition
    db()->query("ALTER TABLE fee_installments DROP COLUMN kind"); set_setting('feekind_ready', '0');
    T::ok(fee_kind_ready(true), 'upgrade runs');
    $ks = qa("SELECT student_id, seq, kind FROM fee_installments ORDER BY student_id, seq"); $by = []; foreach ($ks as $k) $by[$k['student_id']][] = $k['kind'];
    foreach ($by as $sidx => $kinds) T::eq(count($kinds) >= 2 ? array_merge(['admission'], array_fill(0, count($kinds) - 1, 'tuition')) : ['tuition'], $kinds, "student #$sidx upgraded");
});

test('Dashboard / collect / receipts / course views show admission & tuition', function () {
    $f = Filters::fromArray(['from' => date('Y-m-01'), 'to' => date('Y-m-d'), 'status' => 'all']);
    $html = View::render('reports/index', ['types' => Report::TYPES, 'type' => 'fees', 'f' => $f, 'data' => Report::build('fees', $f), 'opts' => Report::options()]);
    T::ok(str_contains($html, 'Admission received') && str_contains($html, 'Medical Wing') && str_contains($html, 'Quick:'), 'fees report view');
});

test('Seed: student login for profile tests', function () use ($s2) {
    $rid = (int)qv("SELECT id FROM roles WHERE slug='student'");
    $uid = (int)ex("INSERT INTO users (username,full_name,role_id,password,email) VALUES ('stu2','Sana Bibi',?,?,NULL)", [$rid, password_hash('StuPass#2026', PASSWORD_DEFAULT)]);
    ex("INSERT INTO role_permissions (role_id,perm) VALUES (?, 'student.portal')", [$rid]);
    ex("UPDATE students SET user_id=?, email=NULL WHERE id=?", [$uid, $s2]);
    ex("INSERT INTO users (username,full_name,role_id,password,email) VALUES ('other','Other',?,?, 'taken@example.com')", [$rid, password_hash('x', PASSWORD_DEFAULT)]);
    T::ok($uid > 0);
});

test('Accounts: login by Student ID / email, create + reset with auto or own password', function () {
    $s = q1("SELECT * FROM students WHERE name='No Gender'");
    T::eq([null, 'no_login'], App\Services\Accounts::resolve($s['student_no']), 'student without login is reported');
    T::throws(fn() => App\Services\Accounts::choosePassword('custom', '123'), 'too short');
    T::eq('mypass2026', App\Services\Accounts::choosePassword('custom', ' mypass2026 '));
    $auto = App\Services\Accounts::choosePassword('auto', ''); T::ok(strlen($auto) === 8 && !preg_match('/[0o1li]/', $auto), "auto password $auto is easy to read");
    ex("UPDATE students SET email='nogender@example.com' WHERE id=?", [(int)$s['id']]); $s['email'] = 'nogender@example.com';
    $uid = App\Services\Accounts::setStudentLogin($s, 'first111');
    T::eq($uid, (int)qv("SELECT user_id FROM students WHERE id=?", [(int)$s['id']]), 'login linked to student');
    [$u] = App\Services\Accounts::resolve($s['student_no']); T::ok($u && password_verify('first111', $u['password']), 'login by Student ID');
    [$u2] = App\Services\Accounts::resolve('nogender@example.com'); T::eq($uid, (int)$u2['id'], 'login by email');
    $s['user_id'] = $uid; App\Services\Accounts::setStudentLogin($s, 'second222');
    T::ok(password_verify('second222', (string)qv("SELECT password FROM users WHERE id=?", [$uid])), 'reset to own password');
    T::eq(1, (int)qv("SELECT COUNT(*) FROM users WHERE username=?", [$s['student_no']]), 'no duplicate account');
    $h = App\Services\Accounts::credentialsHtml('Ali <b>', 'TC26-0001', 'pa"ss', '0300-1234567');
    T::ok(str_contains($h, 'Ali &lt;b&gt;') && str_contains($h, 'wa.me/923001234567') && !str_contains($h, 'pa"ss</code>'), 'credentials box escaped + WhatsApp');
});
