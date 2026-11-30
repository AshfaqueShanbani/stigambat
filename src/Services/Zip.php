<?php
namespace App\Services;

/** Minimal ZIP builder (deflate when zlib is present, otherwise stored). Enough for .xlsx files. */
final class Zip
{
    /** @param array<string,string> $files path => content */
    public static function make(array $files): string
    {
        $data = ''; $central = ''; $n = 0;
        [$dosTime, $dosDate] = self::dosTime(time());
        foreach ($files as $name => $content) {
            $content = (string)$content; $crc = crc32($content); $len = strlen($content);
            $method = 0; $body = $content;
            if (function_exists('gzdeflate') && $len > 64) { $c = gzdeflate($content, 6); if ($c !== false && strlen($c) < $len) { $method = 8; $body = $c; } }
            $clen = strlen($body); $offset = strlen($data);
            $data .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $clen, $len, strlen($name), 0) . $name . $body;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $clen, $len, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
            $n++;
        }
        return $data . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($central), strlen($data), 0);
    }

    /** Read back a ZIP built by make() — used by the unit tests. @return array<string,string> */
    public static function read(string $bin): array
    {
        $eocd = strrpos($bin, pack('V', 0x06054b50));
        if ($eocd === false) throw new \RuntimeException('Not a zip file');
        $e = unpack('Vsig/vd1/vd2/ventries/vtotal/Vsize/Voffset', substr($bin, $eocd, 22));
        $out = []; $p = $e['offset'];
        for ($i = 0; $i < $e['total']; $i++) {
            $h = unpack('Vsig/vver/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/velen/vclen/vdisk/vattr/Vext/Voffset', substr($bin, $p, 46));
            $name = substr($bin, $p + 46, $h['nlen']);
            $l = unpack('Vsig/vver/vflag/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/velen', substr($bin, $h['offset'], 30));
            $raw = substr($bin, $h['offset'] + 30 + $l['nlen'] + $l['elen'], $h['csize']);
            $content = $h['method'] === 8 ? gzinflate($raw) : $raw;
            if (crc32((string)$content) !== $h['crc']) throw new \RuntimeException("CRC mismatch in $name");
            $out[$name] = (string)$content;
            $p += 46 + $h['nlen'] + $h['elen'] + $h['clen'];
        }
        return $out;
    }

    private static function dosTime(int $t): array
    {
        $d = getdate($t);
        return [($d['hours'] << 11) | ($d['minutes'] << 5) | intdiv($d['seconds'], 2), (max(1980, $d['year']) - 1980 << 9) | ($d['mon'] << 5) | $d['mday']];
    }
}
