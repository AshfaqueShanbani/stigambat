<?php
namespace App\Security;

/** HTTP security headers + session hardening. */
final class Headers
{
    public static function csp(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://connect.facebook.net https://www.googletagmanager.com",
            "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://fonts.googleapis.com",
            "font-src 'self' data: https://cdnjs.cloudflare.com https://fonts.gstatic.com",
            "img-src 'self' data: blob: https:",
            "frame-src 'self' https://www.facebook.com https://web.facebook.com https://maps.google.com https://www.google.com",
            "connect-src 'self' https://www.google-analytics.com https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com", "media-src 'self' blob:", "worker-src 'self' blob:",
            "object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'self'",
        ]);
    }

    public static function send(): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) return;
        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=()');   // camera: ID-card QR scanner
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Content-Security-Policy: ' . self::csp());
        if (self::https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    public static function https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    /**
     * Session guard: logs out after 2 hours idle, when the browser fingerprint changes (stolen cookie),
     * and rotates the session id every 30 minutes.
     */
    public static function guardSession(int $idle = 7200): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['uid'])) return;
        $fp = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        $now = time();
        $expired = isset($_SESSION['_seen']) && $now - (int)$_SESSION['_seen'] > $idle;
        $hijack = isset($_SESSION['_fp']) && !hash_equals((string)$_SESSION['_fp'], $fp);
        if ($expired || $hijack) {
            if ($hijack) Firewall::log('session_hijack', 9, 'session', 'fingerprint changed for user #' . (int)$_SESSION['uid'], 'blocked');
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['flash'][] = ['warning', $hijack ? 'Your session was closed for security. Please sign in again.' : 'You were logged out after 2 hours without activity.'];
            return;
        }
        $_SESSION['_fp'] = $fp;
        $_SESSION['_seen'] = $now;
        if ($now - (int)($_SESSION['_rot'] ?? 0) > 1800) { session_regenerate_id(true); $_SESSION['_rot'] = $now; }
    }
}
