<?php
namespace App\Models;

/**
 * Website pages (made by staff in "SEO & Pages") + SEO overrides for built-in pages and courses.
 *   pages     : custom pages shown at /page/<slug>
 *   seo_meta  : k = 'home' | 'history' | 'apply' | 'course:12'  → own Google title / description / keywords
 */
final class Page
{
    public const BUILTIN = ['home' => 'Home page', 'history' => 'Our History page', 'apply' => 'Apply Online page'];
    public const RESERVED = ['course', 'history', 'page', 'app', 'api', 'apply', 'login', 'logout', 'verify', 'sitemap', 'robots', 'index', 'admin', 'uploads', 'assets'];
    private static bool $ready = false;
    private static array $metaCache = [];
    private static ?array $linkCache = null;

    /** forget cached pages / SEO texts (after a change) */
    public static function flush(): void { self::$metaCache = []; self::$linkCache = null; }

    public static function ensureTables(): bool
    {
        if (self::$ready) return true;
        try {
            if (S('pages_ready') !== '1') {
                db()->query("CREATE TABLE IF NOT EXISTS `" . tbl('pages') . "` (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE, title VARCHAR(150) NOT NULL, content MEDIUMTEXT NULL,
                    meta_title VARCHAR(80) NULL, meta_description VARCHAR(200) NULL, keywords VARCHAR(255) NULL, image VARCHAR(200) NULL, in_menu TINYINT NOT NULL DEFAULT 0, in_footer TINYINT NOT NULL DEFAULT 1,
                    published TINYINT NOT NULL DEFAULT 1, sort_order INT NOT NULL DEFAULT 0, updated_by INT NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                db()->query("CREATE TABLE IF NOT EXISTS `" . tbl('seo_meta') . "` (k VARCHAR(40) NOT NULL PRIMARY KEY, title VARCHAR(80) NULL, description VARCHAR(200) NULL, keywords VARCHAR(255) NULL,
                    noindex TINYINT NOT NULL DEFAULT 0, updated_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                set_setting('pages_ready', '1');
            }
            return self::$ready = true;
        } catch (\Throwable $e) { return false; }
    }

    public static function all(bool $onlyPublished = false): array
    {
        if (!self::ensureTables()) return [];
        return qa("SELECT * FROM pages" . ($onlyPublished ? " WHERE published=1" : '') . " ORDER BY sort_order, title");
    }

    /** published pages for the website menu / footer */
    public static function links(string $where): array
    {
        self::$linkCache ??= self::all(true);
        return array_values(array_filter(self::$linkCache, fn($p) => $where === 'menu' ? (int)$p['in_menu'] : (int)$p['in_footer']));
    }

    public static function find(int $id): ?array { return self::ensureTables() ? q1("SELECT * FROM pages WHERE id=?", [$id]) : null; }
    public static function bySlug(string $slug): ?array { return self::ensureTables() ? q1("SELECT * FROM pages WHERE slug=? AND published=1", [$slug]) : null; }

    public static function slugFor(string $want, string $title, int $id): string
    {
        $s = \App\Services\Seo::slug($want !== '' ? $want : $title);
        if (in_array($s, self::RESERVED, true)) $s .= '-page';
        $base = $s; $i = 2;
        while (qv("SELECT 1 FROM pages WHERE slug=? AND id<>?", [$s, $id])) $s = $base . '-' . $i++;
        return $s;
    }

    public static function url(array $p): string { return site_url() . 'page/' . $p['slug']; }

    /** SEO override row for a built-in page / course (empty array when none) */
    public static function meta(string $k): array
    {
        if (!self::ensureTables()) return [];
        return self::$metaCache[$k] ??= (q1("SELECT * FROM seo_meta WHERE k=?", [$k]) ?: []);
    }

    public static function setMeta(string $k, string $title, string $desc, string $kw, bool $noindex): void
    {
        self::ensureTables();
        ex("INSERT INTO seo_meta (k,title,description,keywords,noindex,updated_at) VALUES (?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE title=VALUES(title), description=VALUES(description), keywords=VALUES(keywords), noindex=VALUES(noindex), updated_at=NOW()",
           [$k, nul(mb_substr($title, 0, 80)), nul(mb_substr($desc, 0, 200)), nul(mb_substr($kw, 0, 255)), $noindex ? 1 : 0]);
        self::flush();
    }
}
