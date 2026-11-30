<?php
namespace App\Services;

/**
 * SEO for the public website: title, description, canonical URL, Open Graph / Twitter cards and
 * schema.org JSON-LD (EducationalOrganization + Course) so Google can show rich results.
 */
final class Seo
{
    public static function slug(string $s): string
    {
        $s = strtolower(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
        return $s !== '' ? mb_substr($s, 0, 60) : 'course';
    }

    public static function courseUrl(array $c): string { return site_url() . 'course/' . (int)$c['id'] . '-' . self::slug((string)$c['name']); }

    public static function description(?string $s, int $len = 160): string
    {
        $s = trim((string)preg_replace('/\s+/', ' ', strip_tags((string)$s)));
        return mb_strlen($s) > $len ? rtrim(mb_substr($s, 0, $len - 1)) . '…' : $s;
    }

    /** Facebook / social profile links from Settings (shown in footer and in JSON-LD sameAs) */
    public static function socials(): array
    {
        return array_values(array_filter(array_map('trim', [S('facebook_url', 'https://www.facebook.com/SachalTechnicalInstitute'), S('facebook_url2', 'https://www.facebook.com/profile.php?id=100067742070572'), S('youtube_url'), S('instagram_url')]),
            static fn($u) => $u !== '' && filter_var($u, FILTER_VALIDATE_URL) && preg_match('#^https://#i', $u)));
    }

    public static function organization(): array
    {
        $o = ['@context' => 'https://schema.org', '@type' => 'EducationalOrganization', 'name' => S('site_name', 'Technical College'), 'url' => site_url()];
        if (S('site_short')) $o['alternateName'] = S('site_short');
        if (S('tagline')) $o['slogan'] = S('tagline');
        if (S('about')) $o['description'] = self::description(S('about'), 300);
        if (S('logo')) $o['logo'] = site_url() . 'uploads/' . S('logo');
        if (S('phone')) $o['telephone'] = S('phone');
        if (S('email')) $o['email'] = S('email');
        if (S('founded_year')) $o['foundingDate'] = S('founded_year');
        if (S('address')) $o['address'] = ['@type' => 'PostalAddress', 'streetAddress' => S('address'), 'addressCountry' => 'PK'];
        if ($s = self::socials()) $o['sameAs'] = $s;
        return $o;
    }

    public static function course(array $c): array
    {
        $o = ['@context' => 'https://schema.org', '@type' => 'Course', 'name' => $c['name'], 'url' => self::courseUrl($c),
              'description' => self::description($c['description'] ?: $c['name'] . ' course at ' . S('site_name'), 300),
              'provider' => ['@type' => 'EducationalOrganization', 'name' => S('site_name'), 'sameAs' => site_url()]];
        if ((float)($c['total_fee'] ?? 0) > 0) $o['offers'] = ['@type' => 'Offer', 'category' => 'Paid', 'price' => (float)$c['total_fee'], 'priceCurrency' => cur() === 'Rs' ? 'PKR' : cur()];
        if (!empty($c['duration'])) $o['hasCourseInstance'] = ['@type' => 'CourseInstance', 'courseMode' => 'onsite', 'courseWorkload' => $c['duration']];
        if (!empty($c['image'])) $o['image'] = site_url() . 'uploads/' . $c['image'];
        return $o;
    }

    /** Safe JSON-LD <script> (closing tags inside text cannot break out) */
    public static function jsonLd(array $data): string
    {
        return '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
    }

    /** All <head> tags. $m = title, description, url, image, type, keywords, noindex, jsonld (list) */
    public static function head(array $m): string
    {
        $site = S('site_name', 'Technical College');
        $title = $m['title'] ?? $site; $desc = self::description($m['description'] ?? (S('seo_description') ?: S('tagline', $site)));
        $url = $m['url'] ?? site_url(); $img = $m['image'] ?? (S('hero') ? site_url() . 'uploads/' . S('hero') : (S('logo') ? site_url() . 'uploads/' . S('logo') : ''));
        $e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $h = "<title>{$e($title)}</title>\n<meta name=\"description\" content=\"{$e($desc)}\">\n<link rel=\"canonical\" href=\"{$e($url)}\">\n";
        $kw = $m['keywords'] ?? S('seo_keywords'); if ($kw) $h .= "<meta name=\"keywords\" content=\"{$e($kw)}\">\n";
        $h .= '<meta name="robots" content="' . (!empty($m['noindex']) ? 'noindex,follow' : 'index,follow,max-image-preview:large') . "\">\n";
        if (S('google_verification')) $h .= "<meta name=\"google-site-verification\" content=\"{$e(S('google_verification'))}\">\n";
        if (S('bing_verification')) $h .= "<meta name=\"msvalidate.01\" content=\"{$e(S('bing_verification'))}\">\n";
        if (preg_match('/^G-[A-Z0-9]{4,15}$/', (string)S('ga_id'))) { $g = S('ga_id');
            $h .= "<script async src=\"https://www.googletagmanager.com/gtag/js?id=$g\"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','$g');</script>\n"; }
        $h .= "<meta property=\"og:type\" content=\"{$e($m['type'] ?? 'website')}\">\n<meta property=\"og:site_name\" content=\"{$e($site)}\">\n<meta property=\"og:title\" content=\"{$e($title)}\">\n"
            . "<meta property=\"og:description\" content=\"{$e($desc)}\">\n<meta property=\"og:url\" content=\"{$e($url)}\">\n<meta property=\"og:locale\" content=\"en_PK\">\n"
            . "<meta name=\"twitter:card\" content=\"summary_large_image\">\n<meta name=\"twitter:title\" content=\"{$e($title)}\">\n<meta name=\"twitter:description\" content=\"{$e($desc)}\">\n";
        if ($img) $h .= "<meta property=\"og:image\" content=\"{$e($img)}\">\n<meta name=\"twitter:image\" content=\"{$e($img)}\">\n";
        $h .= '<meta name="theme-color" content="#1b3a5c">' . "\n";
        foreach ($m['jsonld'] ?? [self::organization()] as $j) $h .= self::jsonLd($j) . "\n";
        return $h;
    }

    /** Apply the admin's own Google title / description / keywords (SEO & Pages) on top of the defaults */
    public static function withMeta(string $key, array $seo): array
    {
        $m = \App\Models\Page::meta($key);
        if (!empty($m['title'])) $seo['title'] = $m['title'];
        if (!empty($m['description'])) $seo['description'] = $m['description'];
        if (!empty($m['keywords'])) $seo['keywords'] = $m['keywords'];
        if (!empty($m['noindex'])) $seo['noindex'] = true;
        return $seo;
    }

    /** History timeline from Settings: one event per line, "2012 | Title | Details" */
    public static function history(): array
    {
        $o = [];
        foreach (preg_split('/\R/', (string)S('history')) ?: [] as $line) {
            $p = array_map('trim', explode('|', $line, 3));
            if (($p[0] ?? '') === '') continue;
            $o[] = ['year' => $p[0], 'title' => $p[1] ?? '', 'text' => $p[2] ?? ''];
        }
        return $o;
    }
}
