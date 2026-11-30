<?php
use App\Core\Filters;
use App\Core\Router;
use App\Services\Export;
use App\Services\Seo;
use App\Services\WhatsApp;
use App\Services\XlsxWriter;
use App\Services\Zip;

test('Excel (.xlsx) file is a valid package with all parts', function () {
    $bin = (new XlsxWriter())->addSheet('Students', ['ID', 'Name', 'Gender', 'Fee'], [['TC26-0001', 'Ali', 'Male', 5000.0], ['TC26-0002', 'سنڌي نالو', 'Female', 2500.5]], ['TOTAL', '', '', 7500.5], ['Institute', 'Students'])->build();
    T::eq("PK\x03\x04", substr($bin, 0, 4), 'zip signature');
    $files = Zip::read($bin);
    foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml', 'docProps/core.xml'] as $f) T::ok(isset($files[$f]), "part $f");
    foreach ($files as $name => $xml) { $d = new DOMDocument(); T::ok(@$d->loadXML($xml) !== false, "well-formed XML: $name"); }
    $sheet = $files['xl/worksheets/sheet1.xml'];
    T::ok(str_contains($sheet, 'سنڌي نالو'), 'unicode kept');
    T::ok(str_contains($sheet, '<v>2500.5</v>'), 'numbers stay numeric');
    T::ok(str_contains($sheet, '<autoFilter ref="A4:D6"/>'), 'auto-filter on header..last data row');
    T::ok(str_contains($sheet, 'state="frozen"'), 'header frozen');
});

test('Excel: escaping, formula-injection guard, many columns, empty sheet', function () {
    $x = (new XlsxWriter())->addSheet('A/B:C*', ['H'], [['=HYPERLINK("http://evil")'], ['<b>&"x"</b>'], ["bad\x01char"]]);
    $f = Zip::read($x->build()); $s = $f['xl/worksheets/sheet1.xml'];
    T::ok(!str_contains($s, '<f>') && str_contains($s, 't="inlineStr"><is><t xml:space="preserve">=HYPERLINK'), 'formula stored as plain text');
    T::ok(str_contains($s, '&lt;b&gt;&amp;&quot;x&quot;&lt;/b&gt;'), 'xml escaped');
    T::ok(!str_contains($s, "\x01"), 'control chars removed');
    T::ok(str_contains($f['xl/workbook.xml'], 'name="A B C "'), 'invalid sheet-name chars replaced');
    T::eq('A', XlsxWriter::col(0)); T::eq('Z', XlsxWriter::col(25)); T::eq('AA', XlsxWriter::col(26)); T::eq('AZ', XlsxWriter::col(51)); T::eq('BA', XlsxWriter::col(52));
    T::ok(isset(Zip::read((new XlsxWriter())->build())['xl/worksheets/sheet1.xml']), 'empty workbook still valid');
    $big = array_fill(0, 3000, ['x', 1.5, 2]); T::ok(strlen((new XlsxWriter())->addSheet('Big', ['a', 'b', 'c'], $big)->build()) > 1000, '3000 rows');
});

test('CSV rows are protected against formula injection', function () {
    T::eq(["'=1+1", '+92 300 1234567', "'@SUM(A1)", "'+cmd|' /C calc'!A0", '-500', 'ok', 5.5], Export::safeRow(['=1+1', '+92 300 1234567', '@SUM(A1)', "+cmd|' /C calc'!A0", '-500', 'ok', 5.5]));
});

test('WhatsApp number normalisation (Pakistan formats, two numbers in one field)', function () {
    foreach (['0300-1234567' => '923001234567', '03001234567' => '923001234567', '+92 300 1234567' => '923001234567', '0092-300-1234567' => '923001234567',
              '3001234567' => '923001234567', '923001234567' => '923001234567', '0300-1234567 / 0333-7654321' => '923001234567', 'abc / 0333 7654321' => '923337654321',
              '021-34567890' => '', '' => '', '12345' => '', '+44 7911 123456' => '447911123456'] as $in => $out) T::eq($out, WhatsApp::number($in), "number($in)");
    T::eq('923001234567', intl_phone('0300 1234567'), 'legacy intl_phone() uses the same rules');
});

test('WhatsApp link encodes the message (new lines, Urdu, symbols)', function () {
    $l = WhatsApp::link('0300-1234567', "Line 1\r\nفیس & 50% #2");
    T::ok(str_starts_with($l, 'https://wa.me/923001234567?text='), $l);
    T::ok(str_contains($l, 'Line%201%0AL') === false && str_contains($l, '%0A'), 'newline encoded as %0A');
    T::eq("Line 1\nفیس & 50% #2", rawurldecode(substr($l, strpos($l, 'text=') + 5)), 'round trip');
    T::eq('', WhatsApp::link('021-1234567', 'x'), 'landline -> no link');
});

test('Filters whitelist every value (no SQL / junk gets through)', function () {
    $f = Filters::fromArray(['from' => "2026-01-01' OR 1=1", 'to' => '2026-02-30', 'course' => '3 OR 1=1', 'gender' => "Female' --", 'status' => 'x', 'method' => 'Bitcoin', 'q' => '<b>Ali</b>', 'inst' => '2abc', 'batch' => ['x']]);
    T::eq(date('Y-m-01'), $f->from, 'bad date -> default'); T::eq(date('Y-m-d'), $f->to, 'impossible date -> default');
    T::eq(3, $f->course); T::eq('', $f->gender); T::eq('active', $f->status); T::eq('', $f->method); T::eq('Ali', $f->q); T::eq('2', $f->inst); T::eq(0, $f->batch, 'array rejected');
    $g = Filters::fromArray(['gender' => 'Female', 'course' => 4, 'status' => 'all', 'q' => "50%_x"]);
    [$w, $p] = $g->studentWhere();
    T::ok(str_contains($w, 's.gender=?') && str_contains($w, 's.course_id=?') && !str_contains($w, 's.status'), $w);
    T::eq(['Female' === $p[1] ? 4 : 4, 'Female'], [$p[0], $p[1]], 'params in order');
    T::ok(in_array('%50\%\_x%', $p, true), 'LIKE wildcards escaped');
    [$w2] = Filters::fromArray(['gender' => 'none'])->studentWhere();
    T::ok(str_contains($w2, "s.gender IS NULL"), 'not-set gender');
    $s = Filters::fromArray(['from' => '2026-05-01', 'to' => '2026-01-01']); T::ok($s->from <= $s->to, 'from/to swapped');
    T::ok(str_contains(Filters::fromArray(['gender' => 'Male'])->describe(), 'Gender: Male'));
});

test('Router resolves routes and falls back to 404', function () {
    $r = (new Router())->add('', 'A', 'home')->add('Course', 'A', 'course')->add('404', 'A', 'nf');
    T::eq(['A', 'course'], $r->resolve('/course/'));
    T::eq(['A', 'home'], $r->resolve(''));
    T::eq(null, $r->resolve('../../etc'));
});

test('SEO: slugs, descriptions, JSON-LD cannot break out of <script>', function () {
    T::eq('dit-diploma-in-it-6-months', Seo::slug('DIT (Diploma in IT) — 6 Months'));
    T::eq('course', Seo::slug('کمپیوٹر'));
    T::ok(mb_strlen(Seo::description(str_repeat('word ', 100))) <= 160);
    $j = Seo::jsonLd(['name' => '</script><script>alert(1)</script>']);
    T::ok(substr_count($j, '</script>') === 1, 'only the closing tag');
    $h = Seo::head(['title' => 'A "quoted" <title>', 'description' => 'D', 'url' => 'https://x.pk/']);
    foreach (['<link rel="canonical" href="https://x.pk/">', 'og:title', 'twitter:card', 'application/ld+json', 'A &quot;quoted&quot; &lt;title&gt;'] as $x) T::ok(str_contains($h, $x), $x);
    T::ok(json_decode(strip_tags(Seo::jsonLd(Seo::organization())), true)['@type'] === 'EducationalOrganization');
    T::ok(in_array('https://www.facebook.com/SachalTechnicalInstitute', Seo::socials(), true), 'default facebook link');
});

test('Report catalogue: every report has a label and date reports are marked', function () {
    T::ok(isset(App\Models\Report::TYPES['gender']), 'gender summary report exists');
    foreach (App\Models\Report::DATED as $d) T::ok(isset(App\Models\Report::TYPES[$d]), $d);
    T::eq(7.5, App\Models\Report::sum([[1, 2.5], [1, 5.0], [1, 'x']], 1));
});
