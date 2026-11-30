<?php
namespace App\Services;

/**
 * WhatsApp helpers (click-to-chat; free, no API account needed).
 * Fixes: picks the FIRST valid mobile when a field holds two numbers ("0300-1234567 / 0333-7654321"),
 * accepts +92 / 0092 / 03xx / 3xx formats, and builds links that work on phone, WhatsApp Desktop and WhatsApp Web.
 */
final class WhatsApp
{
    /** Returns 923001234567, or '' when no usable mobile number is found */
    public static function number(?string $raw): string
    {
        $raw = (string)$raw;
        if (trim($raw) === '') return '';
        foreach (preg_split('~[/,;|]|\s{2,}|\bor\b~i', $raw) ?: [] as $part) {
            $d = preg_replace('/\D/', '', $part) ?? '';
            if (str_starts_with($d, '0092')) $d = substr($d, 2);
            if (str_starts_with($d, '03') && strlen($d) === 11) $d = '92' . substr($d, 1);
            elseif (str_starts_with($d, '3') && strlen($d) === 10) $d = '92' . $d;
            if (preg_match('/^923\d{9}$/', $d)) return $d;                                     // Pakistani mobile
            if (strlen($d) >= 11 && strlen($d) <= 15 && !str_starts_with($d, '0') && !str_starts_with($d, '92')) return $d;   // other country
        }
        return '';
    }

    /** https://wa.me/923001234567?text=... (works everywhere; empty string when the number is not usable) */
    public static function link(?string $phone, string $text = ''): string
    {
        $n = self::number($phone);
        if ($n === '') return '';
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        return 'https://wa.me/' . $n . ($text !== '' ? '?text=' . rawurlencode($text) : '');
    }

    /** Payment confirmation message for a receipt */
    public static function receiptText(array $r, float $remaining): string
    {
        $c = cur();
        return "Assalam-o-Alaikum {$r['student_name']},\n"
            . "Fee received with thanks — " . S('site_name') . "\n"
            . "Receipt No: {$r['receipt_no']}\n"
            . "Student ID: {$r['student_no']}\n"
            . "Amount: $c " . money($r['amount']) . " (" . dfmt($r['paid_on']) . ")\n"
            . ($remaining > 0 ? "Remaining balance: $c " . money($remaining) : "Your fee is fully paid. Shukriya!")
            . (S('phone') ? "\nContact: " . S('phone') : '');
    }
}
