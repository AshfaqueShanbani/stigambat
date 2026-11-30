<?php
namespace App\Services;

use App\Models\Page;

/** Checks everything Google looks at and says, in simple words, what to fix. */
final class SeoAudit
{
    /** @return array{score:int, checks:list<array{0:string,1:string,2:string,3:string}>}  [label, ok|warn|bad, advice, link] */
    public static function run(): array
    {
        $c = [];
        $add = function (string $label, string $st, string $tip, string $link = '') use (&$c) { $c[] = [$label, $st, $tip, $link]; };
        $len = static fn($s) => mb_strlen(trim((string)$s));

        $d = S('seo_description');
        $add('Google description of the institute', $len($d) >= 70 && $len($d) <= 165 ? 'ok' : ($len($d) ? 'warn' : 'bad'),
            $len($d) ? "It is {$len($d)} letters. Best is 70–160 letters, with the city name and main courses." : 'Write 1–2 sentences: who you are, which courses, which city. Google shows this under your name.', '?tab=settings');
        $add('Keywords', $len(S('seo_keywords')) ? 'ok' : 'warn', 'Words people type in Google, e.g. "computer course Gambat, DIT Khairpur".', '?tab=settings');
        $add('City / area name', $len(S('city')) ? 'ok' : 'bad', 'Local search ("course near me", "institute in Gambat") needs your city in every title.', '?tab=settings');
        $add('Address + phone on website', S('address') && S('phone') ? 'ok' : 'bad', 'Google Maps / local results need the full address and phone.', 'settings.php');
        $add('Logo', S('logo') ? 'ok' : 'bad', 'Shown in Google results and when the link is shared on WhatsApp / Facebook.', 'settings.php');
        $add('Banner / share image', S('hero') ? 'ok' : 'warn', 'Upload a website banner (Settings) — it becomes the picture when your link is shared.', 'settings.php');
        $add('About text', $len(S('about')) >= 150 ? 'ok' : 'warn', 'Write at least 150 letters about the institute (Settings > About). Google ranks pages with real text.', 'settings.php');
        $add('Facebook page linked', Seo::socials() ? 'ok' : 'warn', 'Linking your Facebook page tells Google it belongs to you.', '?tab=settings');
        $add('History timeline', Seo::history() ? 'ok' : 'warn', 'Add milestones (year | title | details). More real content = better ranking.', '?tab=settings');
        $add('Google Search Console connected', $len(S('google_verification')) ? 'ok' : 'bad', 'Most important step: connect the site to Google Search Console and submit the sitemap (see the steps below).', '?tab=settings');
        $add('Google Analytics (visitor counting)', preg_match('/^G-[A-Z0-9]{4,15}$/', (string)S('ga_id')) ? 'ok' : 'warn', 'Optional — shows how many people visit and from where.', '?tab=settings');
        $su = (string)S('site_url');
        $add('Secure https:// address', str_starts_with($su, 'https://') || \App\Security\Headers::https() ? 'ok' : 'bad', 'Google prefers https. Install the free SSL in cPanel, then put https://... in Settings > Website URL.', 'settings.php');
        $add('Website URL in Settings', $su !== '' ? 'ok' : 'warn', 'Set Settings > Website URL (e.g. https://stigambat.com/) so all Google links use the right address.', 'settings.php');

        $courses = qa("SELECT id, name, description, image FROM courses WHERE status='active'");
        $short = array_filter($courses, fn($x) => $len($x['description']) < 120);
        $noImg = array_filter($courses, fn($x) => !$x['image']);
        $add('Course descriptions', !$courses ? 'warn' : (!$short ? 'ok' : (count($short) < count($courses) ? 'warn' : 'bad')),
            $short ? count($short) . ' of ' . count($courses) . ' courses have a very short description (under 120 letters): ' . implode(', ', array_slice(array_column($short, 'name'), 0, 5)) . (count($short) > 5 ? '…' : '') . '. Each course page can rank on Google — describe what students learn, duration, jobs after the course.' : 'All courses have a good description.', '?tab=courses');
        $add('Course pictures', !$noImg ? 'ok' : 'warn', $noImg ? count($noImg) . ' courses have no picture (Courses > Edit > image).' : 'All courses have a picture.', 'courses.php');
        $pages = Page::all(true);
        $add('Extra pages (Fee structure, Admission policy, FAQ …)', count($pages) >= 2 ? 'ok' : 'warn', count($pages) . ' pages published. Each useful page is one more chance to appear on Google.', '?tab=pages');
        $noDesc = array_filter($pages, fn($p) => !$len($p['meta_description']) && $len(Markup::plain($p['content'])) < 60);
        if ($pages) $add('Pages have a description', $noDesc ? 'warn' : 'ok', $noDesc ? 'Add a Google description to: ' . implode(', ', array_column($noDesc, 'title')) : 'All pages OK.', '?tab=pages');
        $gal = (int)qv("SELECT COUNT(*) FROM gallery"); $st = (int)qv("SELECT COUNT(*) FROM stories WHERE published=1");
        $add('Gallery photos & success stories', $gal >= 4 && $st >= 1 ? 'ok' : 'warn', "Gallery: $gal photos, success stories: $st. Real photos and stories build trust with Google and parents.", 'content.php');

        $pts = ['ok' => 1, 'warn' => 0.5, 'bad' => 0];
        $score = (int)round(array_sum(array_map(fn($x) => $pts[$x[1]], $c)) * 100 / max(1, count($c)));
        usort($c, fn($a, $b) => array_search($a[1], ['bad', 'warn', 'ok']) <=> array_search($b[1], ['bad', 'warn', 'ok']));
        return ['score' => $score, 'checks' => $c];
    }
}
