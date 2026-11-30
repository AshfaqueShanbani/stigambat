<?php
namespace App\Security;

/**
 * Fixed-window rate limiter. Storage is the rate_limits table, or an in-memory array (unit tests).
 *   RateLimiter::hit('login:' . ip(), 10, 900)  -> false when more than 10 hits in 15 minutes.
 */
final class RateLimiter
{
    /** @var array<string, array{0:int,1:int}>|null  in-memory store for tests */
    public static ?array $memory = null;

    /** Count one hit. Returns true while still within the limit. */
    public static function hit(string $key, int $max, int $windowSec, ?int $now = null): bool
    {
        $now ??= time(); $key = mb_substr($key, 0, 120);
        if (self::$memory !== null) {
            [$hits, $reset] = self::$memory[$key] ?? [0, $now + $windowSec];
            if ($reset <= $now) { $hits = 0; $reset = $now + $windowSec; }
            self::$memory[$key] = [++$hits, $reset];
            return $hits <= $max;
        }
        if (!Firewall::ensureTables()) return true;
        try {
            ex("INSERT INTO rate_limits (k,hits,reset_at) VALUES (?,1,?) ON DUPLICATE KEY UPDATE hits=IF(reset_at<=?,1,hits+1), reset_at=IF(reset_at<=?,VALUES(reset_at),reset_at)",
               [$key, $now + $windowSec, $now, $now]);
            if (mt_rand(1, 50) === 1) ex("DELETE FROM rate_limits WHERE reset_at < ?", [$now]);
            return (int)qv("SELECT hits FROM rate_limits WHERE k=?", [$key]) <= $max;
        } catch (\Throwable $e) { return true; }
    }

    public static function clear(string $key): void
    {
        if (self::$memory !== null) { unset(self::$memory[$key]); return; }
        try { ex("DELETE FROM rate_limits WHERE k=?", [$key]); } catch (\Throwable $e) {}
    }
}
