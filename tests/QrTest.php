<?php
use App\Services\QrCode;
use App\Services\IdVerify;
use App\Core\Filters;

test('QR matrix: size per version, finder patterns, too-long text refused', function () {
    $m = QrCode::matrix('STI26-1216'); T::eq(21, count($m), 'version 1 = 21x21');
    foreach ([[0, 0], [14, 0], [0, 14]] as [$x, $y]) { T::ok($m[$y][$x] && $m[$y + 6][$x + 6] && $m[$y + 3][$x + 3] && !$m[$y + 1][$x + 1], "finder at $x,$y"); }
    T::eq(33, count(QrCode::matrix(str_repeat('a', 60))), '60 bytes -> version 4');
    T::eq(57, count(QrCode::matrix(str_repeat('a', 213))), '213 bytes -> version 10');
    T::throws(fn() => QrCode::matrix(str_repeat('a', 214)), 'too long');
    $svg = QrCode::svg('x', 2, '"><script>');
    T::ok(str_starts_with($svg, '<svg') && !str_contains($svg, '<script>'), 'svg + escaped title');
    // (decoding with a real QR reader is checked separately with OpenCV — all versions 1-10 decode)
});

test('ID card signature: verify URL, tamper detection, scanner input parsing', function () {
    $GLOBALS['TCMS_SETTINGS'] = ($GLOBALS['TCMS_SETTINGS'] ?? []) + ['qr_secret' => str_repeat('k', 48)];
    $u = IdVerify::url('STI26-1216');
    T::ok(str_contains($u, 'verify.php?id=STI26-1216&k='), $u);
    [$no, $k] = IdVerify::parse($u); T::eq('STI26-1216', $no); T::ok(IdVerify::check($no, $k), 'valid signature');
    T::ok(!IdVerify::check('STI26-1217', $k), 'other ID with copied signature = fake');
    T::ok(!IdVerify::check($no, 'aaaaaaaaaaaa') && !IdVerify::check($no, ''), 'wrong / missing signature');
    T::eq(['STI26-1216', ''], IdVerify::parse('  STI26-1216 '), 'plain ID from USB scanner');
    T::eq(['STI26-1216scriptx', ''], IdVerify::parse('STI26-1216<script>x'), 'tags stripped');
    T::ok(strlen($u) <= 213, 'fits in a QR code');
});

test('Fee-status filter builds safe HAVING clauses', function () {
    T::eq(['overdue>0', []], Filters::fromArray(['fee' => 'overdue'])->feeHaving());
    T::eq(['1=1', []], Filters::fromArray(['fee' => "overdue' OR 1"])->feeHaving(), 'unknown value ignored');
    [$h, $p] = Filters::fromArray(['fee' => 'week'])->feeHaving(); T::ok(str_contains($h, 'next_due<=?') && count($p) === 1);
    T::ok(str_contains(Filters::fromArray(['fee' => 'paid', 'gender' => 'Female'])->query(), 'fee=paid'), 'kept in links');
    T::ok(str_contains(Filters::fromArray(['fee' => 'overdue'])->describe(), 'Fee: Overdue'));
    T::ok(!str_contains(Filters::fromArray([])->describe([], false), 'Status'), 'status hidden on non-student reports');
});
