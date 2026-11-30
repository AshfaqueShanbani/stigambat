<?php
namespace App\Services;

/**
 * Simple, safe formatting for website pages written by staff (no HTML allowed, so no script injection possible).
 *   ## Heading      ### Small heading      - list item      1. numbered      > quote
 *   **bold**   *italic*   [link text](https://...)   ![photo text](https://... or /uploads/...)
 *   Empty line = new paragraph.
 */
final class Markup
{
    public static function render(?string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim((string)$text));
        if ($text === '') return '';
        $out = '';
        foreach (preg_split('/\n{2,}/', $text) as $block) {
            $lines = explode("\n", trim($block));
            if (preg_match('/^(#{2,3})\s+(.+)$/', $lines[0], $m) && count($lines) === 1) { $t = strlen($m[1]) === 2 ? 'h2' : 'h3'; $out .= "<$t>" . self::inline($m[2]) . "</$t>\n"; continue; }
            if (self::all($lines, '/^[-*]\s+/')) { $out .= '<ul>' . implode('', array_map(fn($l) => '<li>' . self::inline(preg_replace('/^[-*]\s+/', '', $l)) . '</li>', $lines)) . "</ul>\n"; continue; }
            if (self::all($lines, '/^\d+[.)]\s+/')) { $out .= '<ol>' . implode('', array_map(fn($l) => '<li>' . self::inline(preg_replace('/^\d+[.)]\s+/', '', $l)) . '</li>', $lines)) . "</ol>\n"; continue; }
            if (self::all($lines, '/^>\s?/')) { $out .= '<blockquote>' . implode('<br>', array_map(fn($l) => self::inline(preg_replace('/^>\s?/', '', $l)), $lines)) . "</blockquote>\n"; continue; }
            $html = []; foreach ($lines as $l) {                         // a heading on the first line of a block, rest = paragraph
                if (preg_match('/^(#{2,3})\s+(.+)$/', $l, $m)) { $t = strlen($m[1]) === 2 ? 'h2' : 'h3'; $out .= "<$t>" . self::inline($m[2]) . "</$t>\n"; continue; }
                $html[] = self::inline($l);
            }
            if ($html) $out .= '<p>' . implode('<br>', $html) . "</p>\n";
        }
        return $out;
    }

    private static function all(array $lines, string $re): bool { foreach ($lines as $l) if (!preg_match($re, $l)) return false; return true; }

    private static function safeUrl(string $u): ?string
    {
        $u = html_entity_decode($u, ENT_QUOTES, 'UTF-8');
        if (preg_match('#^(https?://|mailto:|tel:|/(?!/))[^\s"<>]*$#i', $u)) return htmlspecialchars($u, ENT_QUOTES, 'UTF-8');
        return null;
    }

    /** text is escaped FIRST, then the few formatting codes are turned into tags */
    public static function inline(string $s): string
    {
        $s = htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $s = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/', function ($m) { $u = self::safeUrl($m[2]); return $u ? '<img src="' . $u . '" alt="' . $m[1] . '" loading="lazy" class="img-fluid rounded">' : $m[0]; }, $s);
        $s = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
            $u = self::safeUrl($m[2]); if (!$u) return $m[1];
            $ext = preg_match('#^https?://#i', html_entity_decode($u)) && !str_contains($u, (string)($_SERVER['HTTP_HOST'] ?? '#none#'));
            return '<a href="' . $u . '"' . ($ext ? ' target="_blank" rel="noopener"' : '') . '>' . $m[1] . '</a>';
        }, $s);
        $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
        return (string)preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/', '<em>$1</em>', $s);
    }

    /** plain text (for meta descriptions) */
    public static function plain(?string $text): string
    {
        $t = preg_replace(['/!\[[^\]]*\]\([^)]*\)/', '/\[([^\]]+)\]\([^)]*\)/', '/^#{2,3}\s+/m', '/^[-*>]\s+|^\d+[.)]\s+/m', '/\*\*|\*/'], ['', '$1', '', '', ''], (string)$text);
        return trim((string)preg_replace('/\s+/', ' ', (string)$t));
    }
}
