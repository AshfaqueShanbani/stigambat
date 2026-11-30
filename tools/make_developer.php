<?php
// Create / reset a Developer account from the command line (cPanel Terminal or SSH):
//   php tools/make_developer.php <username> "<Full Name>" [password]
// Without a password a strong one is generated and printed once.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('NO_SESSION', 1);
require dirname(__DIR__) . '/inc/bootstrap.php';
[$_, $un, $name, $pw] = $argv + [null, '', '', ''];
if (!preg_match('/^[A-Za-z0-9_.@-]{3,50}$/', (string)$un) || $name === '') { fwrite(STDERR, "Usage: php tools/make_developer.php <username> \"<Full Name>\" [password]\n"); exit(1); }
if ($pw === '') $pw = App\Controllers\DeveloperController::password();
if (strlen($pw) < 10) { fwrite(STDERR, "Password must be at least 10 characters.\n"); exit(1); }
$rid = developer_role_id();
$id = (int)qv("SELECT id FROM users WHERE username=?", [$un]);
if ($id) ex("UPDATE users SET role_id=?, full_name=?, password=?, status='active' WHERE id=?", [$rid, $name, password_hash($pw, PASSWORD_DEFAULT), $id]);
else $id = (int)ex("INSERT INTO users (username,full_name,role_id,password,status) VALUES (?,?,?,?, 'active')", [$un, $name, $rid, password_hash($pw, PASSWORD_DEFAULT)]);
ex("DELETE FROM login_attempts WHERE username=?", [$un]);
audit('dev_cli', "developer account #$id $un");
echo "Developer account ready.\n  Username: $un\n  Password: $pw\n";
