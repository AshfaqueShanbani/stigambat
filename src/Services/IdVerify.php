<?php
namespace App\Services;

/**
 * Signed QR codes for student ID cards.
 * The QR holds  https://site/verify.php?id=STI26-1216&k=<signature>  — the signature (HMAC with a secret key kept in Settings)
 * means nobody can print a fake card with a made-up ID: a wrong or missing signature shows "NOT VALID".
 */
final class IdVerify
{
    public static function secret(): string
    {
        $k = (string)S('qr_secret');
        if (strlen($k) < 32) { $k = bin2hex(random_bytes(24)); try { set_setting('qr_secret', $k); } catch (\Throwable $e) {} }
        return $k;
    }

    public static function sig(string $studentNo): string { return substr(hash_hmac('sha256', $studentNo, self::secret()), 0, 12); }

    public static function url(string $studentNo): string { return site_url() . 'verify.php?id=' . rawurlencode($studentNo) . '&k=' . self::sig($studentNo); }

    public static function check(string $studentNo, string $k): bool { return $studentNo !== '' && $k !== '' && hash_equals(self::sig($studentNo), $k); }

    /**
     * Read whatever a scanner returns: the full verify URL, "STI26-1216", or "verify.php?id=..&k=..".
     * @return array{0:string,1:string} [studentNo, signature or '']
     */
    public static function parse(string $code): array
    {
        $code = trim($code);
        if (preg_match('~[?&]id=([^&\s]+)(?:&k=([A-Za-z0-9]+))?~', $code, $m)) return [mb_substr(rawurldecode($m[1]), 0, 40), $m[2] ?? ''];
        return [mb_substr(preg_replace('/[^\w\/-]/u', '', $code) ?? '', 0, 40), ''];
    }

    /** Student + fee position for a student number (null if not found) */
    public static function student(string $no): ?array
    {
        if ($no === '') return null;
        $s = q1(FIN_SQL . " WHERE s.student_no=? GROUP BY s.id", [$no]);
        return $s ?: null;
    }
}
