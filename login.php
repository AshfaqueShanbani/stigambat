<?php
require_once __DIR__ . '/inc/bootstrap.php';
if (me()) redirect(home_page());
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $un = mb_substr(trim(post('username')), 0, 120); $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $key = mb_substr(mb_strtolower($un), 0, 50);
    ex("DELETE FROM login_attempts WHERE at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
    // Many students share ONE internet IP (computer lab / campus WiFi), so a wrong password must only lock THAT person:
    //   - same ID from the same IP: 6 wrong tries -> wait 15 min
    //   - whole IP: 60 wrong tries in 15 min -> wait (and 120 -> firewall block for 24 h)   - one ID from many IPs: 30 -> wait
    $mine = (int)qv("SELECT COUNT(*) FROM login_attempts WHERE ip=? AND username=? AND at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [ip(), $key]);
    $ipFails = (int)qv("SELECT COUNT(*) FROM login_attempts WHERE ip=? AND at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [ip()]);
    $idFails = (int)qv("SELECT COUNT(*) FROM login_attempts WHERE username=? AND at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [$key]);
    if ($mine >= 6 || $ipFails >= 60 || $idFails >= 30) {
        $err = 'Too many wrong passwords for this account. Please wait 15 minutes, or ask the office to reset your password.';
        App\Security\Firewall::log('bruteforce', 5, 'username', $un, 'blocked');
        if ($ipFails >= 120) App\Security\Firewall::block(ip(), 'Automatic: password guessing (' . $ipFails . ' failed logins)', 24);
    } else {
        [$u, $problem] = App\Services\Accounts::resolve($un);       // username, email or Student ID
        // same work whether or not the account exists (attackers cannot discover valid usernames by timing)
        $ok = password_verify($pw, $u['password'] ?? '$2y$12$gPGew.uoBk/jsj8yQ8HWI.qrlX8elmqzvbzpA1SzJtL2SGTk1MOkq');
        if ($u && $ok && $u['status'] !== 'active') {
            $err = 'Your account is disabled. Please contact the office.';
        } elseif ($u && $ok) {
            session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id']; $_SESSION['_rot'] = time();
            unset($_SESSION['_fp'], $_SESSION['_seen']);
            ex("UPDATE users SET last_login=NOW() WHERE id=?", [(int)$u['id']]);
            ex("DELETE FROM login_attempts WHERE username=? OR username=?", [$key, mb_strtolower($u['username'])]);
            if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) ex("UPDATE users SET password=? WHERE id=?", [password_hash($pw, PASSWORD_DEFAULT), (int)$u['id']]);
            audit('login', $u['username'] . ($un !== $u['username'] ? " (typed $un)" : ''));
            $back = (string)($_SESSION['back'] ?? ''); unset($_SESSION['back']);
            if ($back !== '' && str_starts_with($back, BASE_URL) && !str_starts_with($back, '//') && !str_contains($back, 'login.php') && !preg_match('/[\r\n]/', $back)) { header('Location: ' . $back); exit; }
            redirect(home_page());
        } else {
            ex("INSERT INTO login_attempts (ip,username,at) VALUES (?,?,NOW())", [ip(), $key]);
            if ($ipFails + 1 >= 20) App\Security\Firewall::log('bruteforce', 3, 'username', $un);
            $err = $problem === 'no_login' ? 'Your portal login has not been created yet. Please ask the office to create it (Student ID: ' . $un . ').'
                 : 'Wrong username / Student ID / email or password.' . ($mine + 1 >= 3 ? ' ' . (6 - $mine - 1) . ' tries left.' : '');
        }
    }
}
$name = S('site_name', 'Technical College');
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login — <?= e($name) ?></title>
<?php if (S('favicon')): ?><link rel="icon" href="<?= e(img(S('favicon'))) ?>"><?php endif; ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/app.css"></head>
<body class="login-bg"><div class="login-card">
  <div class="text-center mb-3"><?php if (logo_url()): ?><img src="<?= e(logo_url()) ?>" style="max-height:70px"><?php else: ?><div class="fs-1">🎓</div><?php endif; ?>
    <h5 class="mt-2 fw-bold" style="color:#1b3a5c"><?= e($name) ?></h5><div class="text-muted small">Sign in — Admin · Staff · Trainer · Student</div><div class="text-muted small mt-1">Students: use your <b>Student ID</b> (e.g. <?= e(S('student_prefix', 'TC') . date('y')) ?>-0001) or email.</div></div>
  <?php if ($err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endif; ?>
  <form method="post"><?= csrf() ?>
    <div class="mb-3"><label class="form-label">Student ID, username or email</label><input name="username" class="form-control" required autofocus autocomplete="username" maxlength="120" value="<?= e($_POST['username'] ?? '') ?>"></div>
    <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required autocomplete="current-password"></div>
    <button class="btn btn-navy w-100 py-2">Sign in</button>
  </form>
  <div class="text-center mt-3 small"><a href="<?= BASE_URL ?>index.php">← Back to website</a></div>
</div><div class="login-powered">Powered by <a href="https://techlancepvt.com" target="_blank" rel="noopener">Techlancepvt.com</a> · info@techlancepvt.com · 03011188861</div></body></html>
