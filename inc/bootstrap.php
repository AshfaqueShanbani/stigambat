<?php
define('ROOT', dirname(__DIR__));
mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Karachi');
require_once __DIR__ . '/perms.php';

// ── MVC autoloader: App\Core\Router -> src/Core/Router.php ────────────────────
spl_autoload_register(static function (string $cls): void {
    if (strncmp($cls, 'App\\', 4) !== 0) return;
    $f = ROOT . '/src/' . str_replace('\\', '/', substr($cls, 4)) . '.php';
    if (is_file($f)) require $f;
});
// Errors are logged for the Developer (Developer Console > Errors) and NEVER shown to visitors / staff
if (!defined('TESTING')) App\Core\ErrorHandler::register();


// ── Base URL (auto-detected, works in a sub-folder or at domain root) ─────────
$__doc = rtrim(str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
$__root = str_replace('\\', '/', ROOT);
$__base = null;
if ($__doc !== '' && stripos($__root, $__doc) === 0) $__base = rtrim(substr($__root, strlen($__doc)), '/') . '/';
else {   // DOCUMENT_ROOT does not match (symlinks, alias, Windows drive letters): work it out from the running script
    $__sf = str_replace('\\', '/', (string)realpath($_SERVER['SCRIPT_FILENAME'] ?? '')); $__sn = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if ($__sf !== '' && stripos($__sf, $__root) === 0) { $__rel = substr($__sf, strlen($__root)); if ($__rel !== '' && str_ends_with($__sn, $__rel)) $__base = rtrim(substr($__sn, 0, -strlen($__rel)), '/') . '/'; }
}
define('BASE_URL', $__base ?: '/');

if (!defined('NO_SESSION')) {
    session_name('tcms_sid');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => App\Security\Headers::https()]);
    ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1');
    session_start();
}

// End-to-end tests only (php -S built-in server + TCMS_E2E_DB env): use the throw-away test database. Never active on Apache / cPanel.
if (PHP_SAPI === 'cli-server' && ($__e2e = getenv('TCMS_E2E_DB')) && preg_match('/^\w*test\w*$/', $__e2e)) {
    define('DB_HOST', '127.0.0.1'); define('DB_USER', 'root'); define('DB_PASS', ''); define('DB_NAME', $__e2e); define('DB_PREFIX', ''); define('ADMIN_EMAIL', '');
    if (!empty($_SERVER['HTTP_X_E2E_IP']) && filter_var($_SERVER['HTTP_X_E2E_IP'], FILTER_VALIDATE_IP)) $_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_X_E2E_IP'];
    define('TCMS_E2E', 1);
}
$__cfg = ROOT . '/config/config.php';
if (!is_file($__cfg)) {
    if (!defined('INSTALLING')) { header('Location: ' . BASE_URL . 'install.php'); exit; }
} elseif (!defined('DB_HOST')) { require_once $__cfg; }

// ── Database helpers ──────────────────────────────────────────────────────────
// Table prefix: set define('DB_PREFIX','tcms_') in config/config.php, or leave it out and it is auto-detected
// (if the database has tcms_settings but no settings table, the prefix tcms_ is used automatically).
const TCMS_TABLES = ['role_permissions','roles','users','settings','categories','shifts','course_shift','courses','batch_trainers','batches','trainers',
    'applications','students','fee_installments','payment_allocations','payments','reminder_log','tax_filings','assignments','submissions',
    'test_questions','test_attempts','tests','gallery','stories','announcements','email_log','audit_log','login_attempts','complaints','institutes','expenses'];
function db(bool $reset = false): mysqli {
    static $c = null;
    if ($reset && $c) { try { @$c->close(); } catch (Throwable $e) {} $c = null; }
    if ($c) return $c;
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try { $c = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME); }
    catch (Throwable $e) { if (defined('TESTING')) throw $e; throw new RuntimeException('Database connection failed (' . $e->getCode() . ')'); }
    $c->set_charset('utf8mb4');
    $c->query("SET time_zone = '+05:00'");
    if (!defined('DB_PREFIX')) {
        $pre = '';
        if (!$c->query("SHOW TABLES LIKE 'settings'")->num_rows && $c->query("SHOW TABLES LIKE 'tcms\\_settings'")->num_rows) $pre = 'tcms_';
        define('DB_PREFIX', $pre);
    }
    return $c;
}
function tbl(string $t): string { db(); return DB_PREFIX . $t; }
function sqlp(string $sql): string {                  // adds the table prefix to every known table name
    db(); if (DB_PREFIX === '') return $sql;
    static $re = null; $re ??= '/\b(FROM|JOIN|INTO|UPDATE|TABLE(?:\s+IF\s+NOT\s+EXISTS)?|REFERENCES)(\s+)`?(' . implode('|', TCMS_TABLES) . ')`?(?=[\s(,;]|$)/i';
    return preg_replace($re, '$1$2' . DB_PREFIX . '$3', $sql);
}
function db_run(string $sql, array $p, bool $rows) {
    for ($try = 0; ; $try++) {
        try {
            $st = db()->prepare(sqlp($sql));
            if ($p) { $t = ''; foreach ($p as $v) $t .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'); $st->bind_param($t, ...$p); }
            $st->execute();
            if ($rows) { $r = $st->get_result()->fetch_all(MYSQLI_ASSOC); $st->close(); return $r; }
            $id = db()->insert_id; $aff = $st->affected_rows; $st->close(); return $id ?: $aff;
        } catch (mysqli_sql_exception $e) {
            // 2006 "MySQL server has gone away" / 2013 "Lost connection" (e.g. after a slow SMTP call): reconnect once and retry
            if ($try === 0 && in_array($e->getCode(), [2006, 2013], true)) { db(true); continue; }
            throw $e;
        }
    }
}
function ex(string $sql, array $p = []) { return db_run($sql, $p, false); }      // execute, returns insert_id (or affected rows)
function qa(string $sql, array $p = []): array { return db_run($sql, $p, true); } // all rows
function q1(string $sql, array $p = []): ?array { $r = qa($sql, $p); return $r[0] ?? null; }
function qv(string $sql, array $p = []) { $r = q1($sql, $p); return $r ? array_values($r)[0] : null; }

// ── Settings ──────────────────────────────────────────────────────────────────
function S(string $k, $d = '') {
    $all = &$GLOBALS['TCMS_SETTINGS'];        // request cache, kept up to date by set_setting()
    if ($all === null) { $all = []; try { foreach (qa("SELECT k,v FROM settings") as $r) $all[$r['k']] = $r['v']; } catch (Throwable $e) { $all = null; return $d; } }
    if (!empty($GLOBALS['TCMS_BRAND'][$k])) return $GLOBALS['TCMS_BRAND'][$k];   // active institute (name / logo / address ...) overrides the main one
    return (isset($all[$k]) && $all[$k] !== '') ? $all[$k] : $d;
}

// ── Institutes (e.g. main college + medical wing, each with its own name / logo / address) ─────────────
// A course can belong to an institute. Receipts, ID cards, admission forms, emails and the student / trainer
// portal then show that institute's name and logo. Course without institute = main institute (Settings).
function inst_ready(): bool {
    static $r = null; if ($r !== null) return $r;
    if (S('inst_ready') === '1') return $r = true;
    try {
        $c = db();
        $c->query("CREATE TABLE IF NOT EXISTS `" . tbl('institutes') . "` (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, short_name VARCHAR(60) NULL, tagline VARCHAR(200) NULL,
            address VARCHAR(255) NULL, phone VARCHAR(60) NULL, email VARCHAR(120) NULL, ntn VARCHAR(40) NULL, logo VARCHAR(200) NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!$c->query("SHOW COLUMNS FROM `" . tbl('courses') . "` LIKE 'institute_id'")->num_rows) $c->query("ALTER TABLE `" . tbl('courses') . "` ADD COLUMN institute_id INT NULL");
        set_setting('inst_ready', '1'); return $r = true;
    } catch (Throwable $e) { return $r = false; }
}
function institutes(): array { return inst_ready() ? qa("SELECT * FROM institutes ORDER BY name") : []; }
function inst_row(int $id): ?array { static $c = []; if (!$id || !inst_ready()) return null; return $c[$id] ??= q1("SELECT * FROM institutes WHERE id=?", [$id]); }
/** Map of settings an institute overrides (empty fields fall back to the main institute) */
function brand_map(?array $i): array {
    if (!$i) return [];
    return array_filter(['site_name' => $i['name'], 'site_short' => ($i['short_name'] ?: $i['name']), 'tagline' => $i['tagline'], 'address' => $i['address'], 'phone' => $i['phone'],
        'email' => $i['email'], 'ntn' => $i['ntn'], 'logo' => $i['logo']], fn($v) => $v !== null && $v !== '');
}
function brand_course_map(int $courseId): array {
    if (!$courseId || !inst_ready()) return [];
    return brand_map(inst_row((int)qv("SELECT institute_id FROM courses WHERE id=?", [$courseId])));
}
/** Switch branding for what is rendered next. Returns the previous brand so it can be restored: brand_use($prev). */
function brand_use(array $map): array { $prev = $GLOBALS['TCMS_BRAND'] ?? []; $GLOBALS['TCMS_BRAND'] = $map; return $prev; }
function brand_course(int $courseId): array { return brand_use(brand_course_map($courseId)); }
function brand_student(int $studentId): array { return brand_course((int)qv("SELECT course_id FROM students WHERE id=?", [$studentId])); }
// ── Daily expenses table (created automatically the first time it is needed) ──
function exp_ready(): bool {
    static $r = null; if ($r !== null) return $r;
    if (S('exp_ready') === '1') return $r = true;
    try {
        db()->query("CREATE TABLE IF NOT EXISTS `" . tbl('expenses') . "` (id INT AUTO_INCREMENT PRIMARY KEY, spent_on DATE NOT NULL, category VARCHAR(60) NULL, title VARCHAR(200) NOT NULL, title_sd VARCHAR(255) NULL,
            amount DECIMAL(12,2) NOT NULL, paid_by VARCHAR(120) NOT NULL, method VARCHAR(30) NULL, institute_id INT NULL, remarks VARCHAR(255) NULL, created_by INT NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, KEY k_spent (spent_on)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        set_setting('exp_ready', '1'); return $r = true;
    } catch (Throwable $e) { return $r = false; }
}
function inst_name(?int $id): string { return $id && ($i = inst_row($id)) ? $i['name'] : S('site_name', 'Main institute'); }
function set_setting(string $k, $v): void {
    ex("INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)", [$k, (string)$v]);
    if (isset($GLOBALS['TCMS_SETTINGS'])) $GLOBALS['TCMS_SETTINGS'][$k] = (string)$v;
}

// ── Small helpers ─────────────────────────────────────────────────────────────
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url(string $p = ''): string { return BASE_URL . ltrim($p, '/'); }
function redirect(string $to): void { header('Location: ' . (preg_match('#^(https?:)?//#', $to) ? $to : url($to))); exit; }
function money($n): string { $n = (float)$n; return number_format($n, floor($n) == $n ? 0 : 2); }
function cur(): string { return S('currency', 'PKR'); }
function dfmt($d, $f = 'd M Y'): string { return $d ? date($f, strtotime($d)) : '—'; }
function ip(): string { $ip = (string)($_SERVER['REMOTE_ADDR'] ?? ''); return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0'; }
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flashes(): string {
    $o = ''; foreach ($_SESSION['flash'] ?? [] as [$t, $m]) $o .= "<div class='alert alert-" . e($t) . " alert-dismissible fade show'>" . $m . "<button class='btn-close' data-bs-dismiss='alert'></button></div>";
    unset($_SESSION['flash']); return $o;
}
function audit(string $action, string $detail = ''): void {
    try { ex("INSERT INTO audit_log (user_id,action,detail,ip) VALUES (?,?,?,?)", [me()['id'] ?? null, $action, mb_substr($detail, 0, 250), ip()]); } catch (Throwable $e) {}
}
function post(string $k, $d = '') { return isset($_POST[$k]) ? trim((string)$_POST[$k]) : $d; }
function nul($v) { $v = trim((string)$v); return $v === '' ? null : $v; }

// ── CSRF (checked automatically on every POST) ────────────────────────────────
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(24)); }
function csrf(): string { return "<input type='hidden' name='_csrf' value='" . csrf_token() . "'>"; }
// ── Security: headers, session guard, firewall (logs + blocks attackers) ──────
if (PHP_SAPI !== 'cli' && !defined('TESTING')) {
    App\Security\Headers::send();
    if (!defined('NO_SESSION')) App\Security\Headers::guardSession();
    App\Security\Firewall::protect();
}
if (!defined('NO_CSRF') && !defined('NO_SESSION') && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { http_response_code(413); die('The file you uploaded is bigger than the server allows (post_max_size = ' . ini_get('post_max_size') . '). Go back and choose a smaller file, or raise the limit in cPanel > MultiPHP INI Editor.'); }
    if (!is_string($_POST['_csrf'] ?? null) || !hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'])) { App\Security\Firewall::log('csrf', 4, 'post._csrf', 'missing or wrong token'); http_response_code(419); die('Session expired or invalid request. Go back, refresh the page and try again.'); }
}

// ── Authentication & rights ───────────────────────────────────────────────────
function me(): ?array {
    static $u = false, $for = null;
    $uid = $_SESSION['uid'] ?? null;
    if ($u !== false && $for === $uid) return $u;
    $u = null; $for = $uid;
    if (!empty($_SESSION['uid'])) {
        $u = q1("SELECT u.*, r.slug role_slug, r.name role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.status='active'", [(int)$_SESSION['uid']]);
        if (!$u) unset($_SESSION['uid']);
    }
    return $u;
}
function my_perms(): array {
    static $p = null, $for = null;
    $u = me(); $key = $u['id'] ?? 0;
    if ($p !== null && $for === $key) return $p;
    $for = $key; if (!$u) return $p = [];
    if (in_array($u['role_slug'], ['admin', 'developer'], true)) return $p = array_keys(all_perms());
    return $p = array_column(qa("SELECT perm FROM role_permissions WHERE role_id=?", [(int)$u['role_id']]), 'perm');
}
function is_admin(): bool { $u = me(); return $u && in_array($u['role_slug'], ['admin', 'developer'], true); }   // developer has every admin right
/** Developer = owner of the software: everything an admin can do + Developer Console (errors, all accounts, system, maintenance) */
function is_dev(): bool { $u = me(); return $u && $u['role_slug'] === 'developer'; }
/** Creates the Developer role the first time it is needed; returns its id */
function developer_role_id(): int {
    $id = (int)qv("SELECT id FROM roles WHERE slug='developer'");
    if (!$id) $id = (int)ex("INSERT INTO roles (slug,name,is_system) VALUES ('developer','Developer',1)");
    return $id;
}
function can(string ...$perms): bool { if (is_admin()) return true; $mp = my_perms(); foreach ($perms as $p) if (in_array($p, $mp, true)) return true; return false; }  // any of
function need_login(): array { $u = me(); if (!$u) { $_SESSION['back'] = $_SERVER['REQUEST_URI'] ?? ''; redirect('login.php'); } return $u; }
function need(string ...$perms): array {
    $u = need_login();
    if (!can(...$perms)) { http_response_code(403); page_start('Access denied'); echo "<div class='alert alert-danger'>You do not have the right to open this page. Ask the administrator.</div>"; page_end(); exit; }
    return $u;
}
function my_student(): ?array { $u = me(); return $u ? q1("SELECT * FROM students WHERE user_id=?", [(int)$u['id']]) : null; }
function home_page(): string {
    if (can('dashboard.view')) return 'app/dashboard.php';
    if (can('fees.pending')) return 'app/pending.php';
    if (can('trainer.portal')) return 'app/trainer.php';
    if (can('student.portal')) return 'app/student.php';
    if (can('students.view')) return 'app/students.php';
    return 'app/profile.php';
}

// ── Uploads ───────────────────────────────────────────────────────────────────
// Public images -> /uploads/<sub>/ ; private documents -> /storage/<sub>/ (served through app/download.php)
function upload_err(string $key): ?string {
    $f = $_FILES[$key] ?? null; if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    return match ($f['error']) { UPLOAD_ERR_OK => null, UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File is bigger than the server limit (' . ini_get('upload_max_filesize') . '). Raise upload_max_filesize in cPanel > MultiPHP INI Editor (or php.ini on XAMPP).',
        UPLOAD_ERR_PARTIAL => 'Upload was interrupted. Please try again.', UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Server could not save the upload (temp folder / disk problem).', default => 'Upload failed.' };
}
function save_image(string $key, string $sub, int $maxW = 1200, bool $png = false, ?float $ratio = null): ?string {
    // Big phone photos are accepted and shrunk automatically (they are also compressed in the browser before upload).
    $f = $_FILES[$key] ?? null; if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($m = upload_err($key)) throw new RuntimeException($m);
    $max = max(15, (float)S('max_image_mb', 15)) * 1048576;
    if ($f['size'] > $max) throw new RuntimeException('Image too large (' . round($f['size'] / 1048576, 1) . ' MB). Maximum allowed is ' . round($max / 1048576) . ' MB.');
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) throw new RuntimeException('Only JPG, PNG, GIF or WEBP images are allowed.');
    $dir = ROOT . "/uploads/$sub"; if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(8)) . ($png ? '.png' : '.jpg');
    if (!function_exists('imagecreatetruecolor')) {
        if (!in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) throw new RuntimeException('Server cannot process this image type.');
        $name = bin2hex(random_bytes(8)) . ($info[2] === IMAGETYPE_PNG ? '.png' : '.jpg');
        move_uploaded_file($f['tmp_name'], "$dir/$name"); return "$sub/$name";
    }
    @ini_set('memory_limit', '512M');                 // 12-48 MP phone photos need a lot of memory in GD
    $src = match ($info[2]) { IMAGETYPE_JPEG => @imagecreatefromjpeg($f['tmp_name']), IMAGETYPE_PNG => @imagecreatefrompng($f['tmp_name']),
        IMAGETYPE_GIF => @imagecreatefromgif($f['tmp_name']), IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($f['tmp_name']) : false };
    if (!$src) throw new RuntimeException('Could not read the image. Try another photo or a screenshot of it.');
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {   // fix sideways mobile photos
        $o = (int)(@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
        if ($o === 3) $src = imagerotate($src, 180, 0); elseif ($o === 6) $src = imagerotate($src, -90, 0); elseif ($o === 8) $src = imagerotate($src, 90, 0);
    }
    [$w, $h] = [imagesx($src), imagesy($src)]; $sx = 0; $sy = 0;
    if ($ratio) {                                     // centre-crop to width/height ratio (e.g. 0.8 = passport photo)
        if ($w / $h > $ratio) { $nw = (int)round($h * $ratio); $sx = (int)(($w - $nw) / 2); $w = $nw; }
        else { $nh = (int)round($w / $ratio); $sy = (int)max(0, ($h - $nh) * 0.35); $h = $nh; }
    }
    $tw = min($w, $maxW); $th = (int)round($h * $tw / $w);
    if ($tw !== imagesx($src) || $th !== imagesy($src) || $sx || $sy) {
        $dst = imagecreatetruecolor($tw, $th); imagealphablending($dst, false); imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $tw, $th, $w, $h); imagedestroy($src); $src = $dst;
    }
    if ($png) { imagesavealpha($src, true); imagepng($src, "$dir/$name", 7); }
    else { $bg = imagecreatetruecolor(imagesx($src), imagesy($src)); imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
        imagecopy($bg, $src, 0, 0, 0, 0, imagesx($src), imagesy($src)); imageinterlace($bg, true); imagejpeg($bg, "$dir/$name", 85); imagedestroy($bg); }
    imagedestroy($src);
    return "$sub/$name";
}
function save_doc(string $key, string $sub): ?string {
    $f = $_FILES[$key] ?? null; if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($m = upload_err($key)) throw new RuntimeException($m);
    if ($f['size'] > (float)S('max_doc_mb', 5) * 1048576) throw new RuntimeException('File too large. Maximum allowed is ' . S('max_doc_mb', 5) . ' MB.');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $allowed = array_filter(array_map('trim', explode(',', strtolower(S('doc_ext', 'pdf,doc,docx,xls,xlsx,ppt,pptx,zip,txt,jpg,jpeg,png')))));
    if (preg_match('/\.(php\d?|phtml|phar|pht|cgi|pl|py|asp|aspx|jsp|sh|exe|htaccess|svg|html?)(\.|$)/i', $f['name'])) { App\Security\Firewall::log('upload', 7, $key, mb_substr($f['name'], 0, 120), 'blocked'); throw new RuntimeException('This file type is not allowed.'); }
    if (!in_array($ext, $allowed, true) || in_array($ext, ['php', 'phtml', 'phar', 'exe', 'sh', 'js', 'html', 'htm', 'svg'], true)) throw new RuntimeException('File type not allowed. Allowed: ' . implode(', ', $allowed));
    $dir = ROOT . "/storage/$sub"; if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    if (!is_uploaded_file($f['tmp_name']) || !move_uploaded_file($f['tmp_name'], "$dir/$name")) throw new RuntimeException('Upload failed.');
    return "$sub/$name|" . mb_substr(preg_replace('/[^\w .()-]/u', '_', $f['name']), 0, 80);
}
function img(?string $rel, string $fallback = ''): string { return $rel ? BASE_URL . 'uploads/' . $rel : $fallback; }
const POWERED_BY = 'Powered by Techlancepvt.com  |  info@techlancepvt.com  |  03011188861';
function powered_by_html(): string { return "<div class='powered'>Powered by <b>Techlancepvt.com</b> &nbsp;|&nbsp; info@techlancepvt.com &nbsp;|&nbsp; 03011188861</div>"; }
function logo_url(): string { return S('logo') ? img(S('logo')) : ''; }
function delete_upload(?string $rel): void {
    if (!$rel || str_contains($rel, '..')) return;
    $f = realpath(ROOT . '/uploads/' . $rel); $base = realpath(ROOT . '/uploads');
    if ($f && $base && str_starts_with($f, $base . DIRECTORY_SEPARATOR) && is_file($f)) @unlink($f);
}

require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/fees.php';
require_once __DIR__ . '/mail.php';

// ── One-time database upgrade: admission / tuition fee split (runs once, then only a settings flag is checked) ──
if (!defined('TESTING') && defined('DB_HOST') && S('feekind_ready') !== '1') fee_kind_ready();

// ── Maintenance mode (Developer Console > Tools): everyone except the Developer sees a "back soon" page ──
if (PHP_SAPI !== 'cli' && !defined('TESTING') && !defined('NO_SESSION') && S('maintenance') === '1') {
    $__s = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (!in_array($__s, ['login.php', 'logout.php'], true) && !is_dev()) {
        http_response_code(503); header('Retry-After: 1800'); header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Back soon</title>'
           . '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:520px;margin:14vh auto;padding:28px;text-align:center;background:#fff;border-radius:14px;box-shadow:0 6px 30px rgba(0,0,0,.08)">'
           . '<div style="font-size:44px">🛠️</div><h2 style="color:#1b3a5c">We will be back soon</h2><p>' . e(S('maintenance_msg', 'The system is being updated. Please try again after a few minutes.')) . '</p>'
           . '<p style="color:#7f8c8d">' . e(S('site_name')) . (S('phone') ? ' · ' . e(S('phone')) : '') . '</p></div>';
        exit;
    }
}

// End-to-end tests only: simulate a crash to prove users never see error details
if (defined('TCMS_E2E') && !empty($_SERVER['HTTP_X_E2E_FAIL'])) { trigger_error('E2E test warning', E_USER_WARNING); throw new RuntimeException('E2E test failure password=hunter2 in ' . __FILE__); }
