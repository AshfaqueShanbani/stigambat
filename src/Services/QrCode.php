<?php
namespace App\Services;

/**
 * QR code generator (pure PHP, no extensions). Byte mode, error correction level M, versions 1–10 (up to 213 bytes).
 * Based on the public ISO/IEC 18004 algorithm (same structure as Project Nayuki's reference implementation).
 *   $m = QrCode::matrix('https://...');   // bool[y][x], true = dark
 *   echo QrCode::svg('https://...', 4);   // inline SVG for web pages
 */
final class QrCode
{
    private const ECC_PER_BLOCK = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];   // level M, index = version
    private const BLOCKS = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];
    private const MASK = 0;

    private int $size; private array $mod = []; private array $fn = [];

    /** @return bool[][] */
    public static function matrix(string $text): array
    {
        $data = array_values(unpack('C*', $text) ?: []);
        for ($ver = 1; $ver <= 10; $ver++) {
            $cap = self::dataCodewords($ver) * 8;
            $bits = 4 + ($ver < 10 ? 8 : 16) + 8 * count($data);
            if ($bits <= $cap) break;
        }
        if ($ver > 10) throw new \InvalidArgumentException('Text too long for QR code (max 213 bytes).');
        return (new self())->build($ver, $data);
    }

    private function build(int $ver, array $data): array
    {
        // ── data bits ──
        $bb = [];
        $put = static function (int $val, int $len) use (&$bb) { for ($i = $len - 1; $i >= 0; $i--) $bb[] = ($val >> $i) & 1; };
        $put(4, 4); $put(count($data), $ver < 10 ? 8 : 16);
        foreach ($data as $b) $put($b, 8);
        $cap = self::dataCodewords($ver) * 8;
        $put(0, min(4, $cap - count($bb)));
        $put(0, (8 - count($bb) % 8) % 8);
        for ($pad = 0xEC; count($bb) < $cap; $pad ^= 0xEC ^ 0x11) $put($pad, 8);
        $cw = []; foreach (array_chunk($bb, 8) as $byte) { $v = 0; foreach ($byte as $bit) $v = ($v << 1) | $bit; $cw[] = $v; }

        // ── error correction + interleave ──
        $nb = self::BLOCKS[$ver]; $ecl = self::ECC_PER_BLOCK[$ver];
        $raw = intdiv(self::rawModules($ver), 8);
        $numShort = $nb - $raw % $nb; $shortLen = intdiv($raw, $nb);
        $div = self::rsDivisor($ecl); $blocks = []; $k = 0;
        for ($i = 0; $i < $nb; $i++) {
            $len = $shortLen - $ecl + ($i < $numShort ? 0 : 1);
            $dat = array_slice($cw, $k, $len); $k += $len;
            $ecc = self::rsRemainder($dat, $div);
            if ($i < $numShort) $dat[] = 0;
            $blocks[] = array_merge($dat, $ecc);
        }
        $final = [];
        for ($i = 0, $n = count($blocks[0]); $i < $n; $i++)
            foreach ($blocks as $j => $blk) if ($i !== $shortLen - $ecl || $j >= $numShort) $final[] = $blk[$i];

        // ── modules ──
        $this->size = $ver * 4 + 17;
        $this->mod = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->fn = $this->mod;
        $this->functionPatterns($ver);
        $this->codewords($final);
        $this->applyMask(self::MASK);
        $this->formatBits(self::MASK);
        return $this->mod;
    }

    private function set(int $x, int $y, bool $dark): void { $this->mod[$y][$x] = $dark; $this->fn[$y][$x] = true; }

    private function functionPatterns(int $ver): void
    {
        $s = $this->size;
        for ($i = 0; $i < $s; $i++) { $this->set(6, $i, $i % 2 === 0); $this->set($i, 6, $i % 2 === 0); }
        foreach ([[3, 3], [$s - 4, 3], [3, $s - 4]] as [$cx, $cy])
            for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx; $y = $cy + $dy; $d = max(abs($dx), abs($dy));
                if ($x >= 0 && $x < $s && $y >= 0 && $y < $s) $this->set($x, $y, $d !== 2 && $d !== 4);
            }
        $al = self::alignPositions($ver); $n = count($al);
        for ($i = 0; $i < $n; $i++) for ($j = 0; $j < $n; $j++) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $this->set($al[$i] + $dx, $al[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
        }
        $this->formatBits(0);
        if ($ver >= 7) {
            $rem = $ver; for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            $bits = ($ver << 12) | $rem;
            for ($i = 0; $i < 18; $i++) { $b = (($bits >> $i) & 1) === 1; $a = $s - 11 + $i % 3; $c = intdiv($i, 3); $this->set($a, $c, $b); $this->set($c, $a, $b); }
        }
    }

    private function formatBits(int $mask): void
    {
        $data = (0 << 3) | $mask;                       // level M = 00
        $rem = $data; for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412; $s = $this->size;
        $g = static fn($i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) $this->set(8, $i, $g($i));
        $this->set(8, 7, $g(6)); $this->set(8, 8, $g(7)); $this->set(7, 8, $g(8));
        for ($i = 9; $i < 15; $i++) $this->set(14 - $i, 8, $g($i));
        for ($i = 0; $i < 8; $i++) $this->set($s - 1 - $i, 8, $g($i));
        for ($i = 8; $i < 15; $i++) $this->set(8, $s - 15 + $i, $g($i));
        $this->set(8, $s - 8, true);
    }

    private function codewords(array $data): void
    {
        $s = $this->size; $i = 0; $total = count($data) * 8;
        for ($right = $s - 1; $right >= 1; $right -= 2) {
            if ($right === 6) $right = 5;
            for ($v = 0; $v < $s; $v++) for ($j = 0; $j < 2; $j++) {
                $x = $right - $j; $up = (($right + 1) & 2) === 0; $y = $up ? $s - 1 - $v : $v;
                if (!$this->fn[$y][$x] && $i < $total) { $this->mod[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1; $i++; }
            }
        }
    }

    private function applyMask(int $m): void
    {
        for ($y = 0; $y < $this->size; $y++) for ($x = 0; $x < $this->size; $x++) {
            if ($this->fn[$y][$x]) continue;
            $inv = match ($m) { 0 => ($x + $y) % 2 === 0, 1 => $y % 2 === 0, 2 => $x % 3 === 0, 3 => ($x + $y) % 3 === 0,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0, 5 => $x * $y % 2 + $x * $y % 3 === 0, 6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0, default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0 };
            if ($inv) $this->mod[$y][$x] = !$this->mod[$y][$x];
        }
    }

    private static function alignPositions(int $ver): array
    {
        if ($ver === 1) return [];
        $n = intdiv($ver, 7) + 2; $step = (int)(ceil(($ver * 4 + 4) / ($n * 2 - 2)) * 2);
        $r = []; for ($i = 0, $pos = $ver * 4 + 10; $i < $n - 1; $i++, $pos -= $step) array_unshift($r, $pos);
        array_unshift($r, 6);
        return $r;
    }

    private static function rawModules(int $ver): int
    {
        $r = (16 * $ver + 128) * $ver + 64;
        if ($ver >= 2) { $n = intdiv($ver, 7) + 2; $r -= (25 * $n - 10) * $n - 55; if ($ver >= 7) $r -= 36; }
        return $r;
    }

    private static function dataCodewords(int $ver): int { return intdiv(self::rawModules($ver), 8) - self::ECC_PER_BLOCK[$ver] * self::BLOCKS[$ver]; }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0; for ($i = 7; $i >= 0; $i--) { $z = ($z << 1) ^ (($z >> 7) * 0x11D); $z ^= (($y >> $i) & 1) * $x; }
        return $z & 0xFF;
    }

    private static function rsDivisor(int $deg): array
    {
        $r = array_fill(0, $deg, 0); $r[$deg - 1] = 1; $root = 1;
        for ($i = 0; $i < $deg; $i++) {
            for ($j = 0; $j < $deg; $j++) { $r[$j] = self::gfMul($r[$j], $root); if ($j + 1 < $deg) $r[$j] ^= $r[$j + 1]; }
            $root = self::gfMul($root, 0x02);
        }
        return $r;
    }

    private static function rsRemainder(array $data, array $div): array
    {
        $r = array_fill(0, count($div), 0);
        foreach ($data as $b) {
            $f = $b ^ array_shift($r); $r[] = 0;
            foreach ($div as $i => $d) $r[$i] ^= self::gfMul($d, $f);
        }
        return $r;
    }

    /** Inline SVG (crisp at any size). $quiet = white border in modules. */
    public static function svg(string $text, int $quiet = 2, string $title = 'QR code'): string
    {
        $m = self::matrix($text); $n = count($m); $w = $n + 2 * $quiet; $p = '';
        foreach ($m as $y => $row) foreach ($row as $x => $on) if ($on) $p .= 'M' . ($x + $quiet) . ' ' . ($y + $quiet) . 'h1v1h-1z';
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $w . '" shape-rendering="crispEdges" role="img" aria-label="' . htmlspecialchars($title, ENT_QUOTES) . '">'
             . '<rect width="100%" height="100%" fill="#fff"/><path d="' . $p . '" fill="#000"/></svg>';
    }
}
