<?php
use App\Core\ErrorHandler;

test('Error handler: levels, password scrubbing, relative paths', function () {
    T::eq('warning', ErrorHandler::levelName(E_WARNING)); T::eq('deprecated', ErrorHandler::levelName(E_DEPRECATED)); T::eq('fatal', ErrorHandler::levelName(E_ERROR)); T::eq('notice', ErrorHandler::levelName(E_USER_NOTICE));
    $s = ErrorHandler::scrub("Access denied for user 'x'@'localhost' (using password: YES) password=hunter2 pwd: abc");
    T::ok(!str_contains($s, 'hunter2') && !str_contains($s, 'abc'), $s);
    T::ok(mb_strlen(ErrorHandler::scrub(str_repeat('x', 5000))) === 2000, 'message length capped');
    $t = ErrorHandler::trace([['file' => ROOT . '/app/x.php', 'line' => 5, 'function' => 'f']]);
    T::ok(str_contains($t, '/app/x.php:5 f()') && !str_contains($t, ROOT), 'trace has no server path');
});

test('Error handler: same error gets the same reference; DB down -> file log', function () {
    $a = ErrorHandler::record('warning', 'Undefined index 12', ROOT . '/app/a.php', 10, '');
    $b = ErrorHandler::record('warning', 'Undefined index 99', ROOT . '/app/a.php', 10, '');
    T::eq($a, $b, 'numbers ignored when grouping'); T::ok((bool)preg_match('/^[0-9A-F]{8}$/', $a), $a);
    T::ok($a !== ErrorHandler::record('warning', 'Undefined index', ROOT . '/app/a.php', 11, ''), 'other line = other error');
    if (!getenv('TEST_DB_HOST')) { $log = (string)@file_get_contents(sys_get_temp_dir() . '/tcms-test-logs/errors.log'); T::ok(str_contains($log, "#$a"), 'written to storage/logs/errors.log'); }
});

test('Error details are only for a logged-in Developer (page itself is checked in tests/e2e.php)', function () {
    T::ok(!ErrorHandler::viewerIsDeveloper(), 'nobody logged in -> no details');
    T::ok(is_file(App\Core\View::path('developer/errors')) && is_file(App\Core\View::path('developer/_nav')), 'console views exist');
    $p = App\Controllers\DeveloperController::password();
    T::ok(strlen($p) === 12 && preg_match('/\d/', $p) && preg_match('/[A-Za-z]/', $p), "generated password $p");
});
