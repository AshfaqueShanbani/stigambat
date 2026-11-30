<?php
require_once __DIR__ . '/inc/bootstrap.php';
if (me()) redirect(home_page());
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $un = mb_substr(post('username'), 0, 120); $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    ex("DELETE FROM login_attempts WHERE at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
    $fails = (int)qv("SELECT COUNT(*) FROM login_attempts WHERE ip=? AND at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [ip()]);
    $userFails = (int)qv("SELECT COUNT(*) FROM login_attempts WHERE username=? AND at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [mb_substr($un, 0, 50)]);
    // per IP: 8 tries / 15 min. Per username only for big distributed attacks (30), so an attacker cannot lock the real admin out.
    if ($fails >= 8 || $userFails >= 30 || !App\Security\RateLimiter::hit('login:' . ip(), 20, 900)) {
        $err = 'Too many failed attempts. Please wait 15 minutes and try again.';
        App\Security\Firewall::log('bruteforce', 5, 'username', $un, 'blocked');
        if ($fails >= 15) App\Security\Firewall::block(ip(), 'Automatic: password guessing (' . $fails . ' failed logins)', 24);
    } else {
        $u = $un !== '' ? q1("SELECT * FROM users WHERE (username=? OR email=?) AND status='active' LIMIT 1", [$un, $un]) : null;
        // same work whether or not the user exists (attackers cannot discover valid usernames by timing)
        $ok = password_verify($pw, $u['password'] ?? '$2y$12$gPGew.uoBk/jsj8yQ8HWI.qrlX8elmqzvbzpA1SzJtL2SGTk1MOkq');
        if ($u && $ok) {
            session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id']; $_SESSION['_rot'] = time();
            unset($_SESSION['_fp'], $_SESSION['_seen']);
            ex("UPDATE users SET last_login=NOW() WHERE id=?", [(int)$u['id']]);
            ex("DELETE FROM login_attempts WHERE username=?", [mb_substr($un, 0, 50)]);
            if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) ex("UPDATE users SET password=? WHERE id=?", [password_hash($pw, PASSWORD_DEFAULT), (int)$u['id']]);
            audit('login', $u['username']);
            $back = (string)($_SESSION['back'] ?? ''); unset($_SESSION['back']);
            if ($back !== '' && str_starts_with($back, BASE_URL) && !str_starts_with($back, '//') && !str_contains($back, 'login.php') && !preg_match('/[

]/', $back)) { header('Location: ' . $back); exit; }
            redirect(home_page());
        }
        ex("INSERT INTO login_attempts (ip,username,at) VALUES (?,?,NOW())", [ip(), mb_substr($un, 0, 50)]);
        if ($fails + 1 >= 5) App\Security\Firewall::log('bruteforce', 3, 'username', $un);
        $err = 'Invalid username or password.';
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
    <h5 class="mt-2 fw-bold" style="color:#1b3a5c"><?= e($name) ?></h5><div class="text-muted small">Sign in — Admin · Staff · Trainer · Student</div></div>
  <?php if ($err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endif; ?>
  <form method="post"><?= csrf() ?>
    <div class="mb-3"><label class="form-label">Username or email</label><input name="username" class="form-control" required autofocus autocomplete="username" maxlength="120" value="<?= e($_POST['username'] ?? '') ?>"></div>
    <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required autocomplete="current-password"></div>
    <button class="btn btn-navy w-100 py-2">Sign in</button>
  </form>
  <div class="text-center mt-3 small"><a href="<?= BASE_URL ?>index.php">← Back to website</a></div>
</div><div class="login-powered">Powered by <a href="https://techlancepvt.com" target="_blank" rel="noopener">Techlancepvt.com</a> · info@techlancepvt.com · 03011188861</div></body></html>
