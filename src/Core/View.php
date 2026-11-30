<?php
namespace App\Core;

/** Renders PHP templates from /views. Every template gets its $data keys as variables. Always escape output with e(). */
final class View
{
    public static function path(string $tpl): string
    {
        if (!preg_match('#^[a-z0-9_/-]+$#i', $tpl) || str_contains($tpl, '..')) throw new \InvalidArgumentException('Bad template name');
        $f = \dirname(__DIR__, 2) . '/views/' . $tpl . '.php';
        if (!is_file($f)) throw new \RuntimeException("View not found: $tpl");
        return $f;
    }

    public static function render(string $tpl, array $__vars = []): string
    {
        $__file = self::path($tpl);
        unset($__vars['__file'], $__vars['__vars'], $__vars['tpl']);
        extract($__vars, EXTR_SKIP);
        unset($__vars);
        ob_start();
        try { include $__file; } catch (\Throwable $e) { ob_end_clean(); throw $e; }
        return (string)ob_get_clean();
    }
}
