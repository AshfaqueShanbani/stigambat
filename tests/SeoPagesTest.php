<?php
use App\Services\Markup;

test('Page formatting: headings, lists, bold, links, paragraphs', function () {
    $h = Markup::render("## Fees\n\nPay **monthly**, *easy*.\nSecond line\n\n- One\n- Two\n\n1. First\n2. Second\n\n> Note\n\n[Apply](/apply.php) and [Google](https://google.com)");
    foreach (['<h2>Fees</h2>', '<strong>monthly</strong>', '<em>easy</em>', 'Pay <strong>monthly</strong>, <em>easy</em>.<br>Second line', '<ul><li>One</li><li>Two</li></ul>', '<ol><li>First</li><li>Second</li></ol>', '<blockquote>Note</blockquote>', '<a href="/apply.php">Apply</a>', 'href="https://google.com" target="_blank" rel="noopener"'] as $x)
        T::ok(str_contains($h, $x), "renders $x");
    T::eq('', Markup::render('   '));
    T::eq('Fees Pay monthly. One Apply', Markup::plain("## Fees\n\nPay **monthly**.\n\n- One\n\n[Apply](/apply.php)"));
});

test('Page formatting is XSS-safe (no HTML / scripts / javascript: links)', function () {
    foreach (['<script>alert(1)</script>', '<img src=x onerror=alert(1)>', '[click](javascript:alert(1))', '![x](javascript:alert(1))', '[x](//evil.com)', '[x](data:text/html,<script>)',
              '<iframe src="https://evil">', '**<b onmouseover=alert(1)>x</b>**', '[a" onclick="alert(1)](https://x.com)', '![a" onerror="alert(1)](https://x.com/a.png)'] as $bad) {
        $h = Markup::render($bad);
        T::ok(!preg_match('/<(script|iframe|b )|\son\w+\s*=\s*"|href="(javascript|data|\/\/)|src="(javascript|x")/i', $h), "unsafe output for: $bad => $h");
    }
});
