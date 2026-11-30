<?php
/**
 * Test runner (no Composer needed):   php tests/run.php
 * Integration tests (real MySQL/MariaDB) run when TEST_DB_HOST is set, e.g.
 *   TEST_DB_HOST=127.0.0.1 TEST_DB_USER=root TEST_DB_PASS= TEST_DB_NAME=stigambat_test php tests/run.php
 * The test database is wiped and rebuilt — never point it at the live database.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('TESTING', 1); define('NO_SESSION', 1);
$_SERVER += ['REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '203.0.113.7', 'HTTP_HOST' => 'test.local', 'DOCUMENT_ROOT' => dirname(__DIR__), 'SCRIPT_FILENAME' => dirname(__DIR__) . '/index.php', 'SCRIPT_NAME' => '/index.php'];

if ($h = getenv('TEST_DB_HOST')) {
    define('DB_HOST', $h); define('DB_USER', getenv('TEST_DB_USER') ?: 'root'); define('DB_PASS', getenv('TEST_DB_PASS') ?: '');
    define('DB_NAME', getenv('TEST_DB_NAME') ?: 'stigambat_test'); define('DB_PREFIX', ''); define('ADMIN_EMAIL', 'test@example.com');
    if (!preg_match('/test/i', DB_NAME)) { fwrite(STDERR, "Refusing: TEST_DB_NAME must contain 'test'.\n"); exit(2); }
} else {
    define('DB_HOST', '127.0.0.1:1'); define('DB_USER', 'none'); define('DB_PASS', ''); define('DB_NAME', 'none'); define('DB_PREFIX', ''); define('ADMIN_EMAIL', '');
}
require dirname(__DIR__) . '/inc/bootstrap.php';

final class T
{
    public static int $pass = 0; public static array $fail = []; public static int $skip = 0; public static string $cur = '';
    public static function ok(bool $c, string $msg = ''): void { if ($c) self::$pass++; else self::$fail[] = self::$cur . ($msg !== '' ? " — $msg" : ''); }
    public static function eq($exp, $act, string $msg = ''): void { self::ok($exp === $act, $msg . ' expected ' . var_export($exp, true) . ', got ' . var_export($act, true)); }
    public static function throws(callable $f, string $msg = ''): void { try { $f(); self::ok(false, $msg . ' (no exception)'); } catch (Throwable $e) { self::ok(true); } }
}
function test(string $name, callable $fn): void
{
    T::$cur = $name;
    try { $fn(); } catch (Throwable $e) { T::$fail[] = "$name — " . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(); }
}

foreach (glob(__DIR__ . '/*Test.php') as $f) require $f;
if (getenv('TEST_DB_HOST')) require __DIR__ . '/integration/DatabaseTests.php'; else { T::$skip++; echo "(integration tests skipped: TEST_DB_HOST not set)\n"; }

echo "\n" . T::$pass . " assertions passed, " . count(T::$fail) . " failed" . (T::$skip ? ', ' . T::$skip . ' suite(s) skipped' : '') . "\n";
foreach (T::$fail as $f) echo "  ✗ $f\n";
exit(T::$fail ? 1 : 0);
