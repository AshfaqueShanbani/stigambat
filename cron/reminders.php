<?php
// Daily cron:  php /path/cron/reminders.php     or     curl "https://yoursite/cron/reminders.php?key=CRON_KEY"
define('NO_SESSION', 1); define('NO_CSRF', 1);
require_once __DIR__ . '/../inc/bootstrap.php';
if (PHP_SAPI !== 'cli' && !hash_equals((string)S('cron_key'), (string)($_GET['key'] ?? ''))) { http_response_code(403); die('Forbidden'); }
$r = run_reminders(300); echo json_encode($r) . "\n";
