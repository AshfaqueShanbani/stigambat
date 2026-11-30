<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\View;
use App\Services\Seo;

/** Public website (front controller routes): home, course page, history, sitemap.xml, robots.txt */
final class SiteController extends Controller
{
    private function show(string $tpl, array $data, array $seo): void
    {
        require_once ROOT . '/inc/public.php';            // public-site helpers must exist before the page content renders
        echo View::render('site/layout', ['content' => View::render($tpl, $data), 'seo' => $seo, 'active' => $data['active'] ?? '']);
    }

    public static function courses(): array
    {
        $rows = qa("SELECT c.*, cat.name cat_name, (SELECT GROUP_CONCAT(s.name ORDER BY s.id SEPARATOR ', ') FROM course_shift cs JOIN shifts s ON s.id=cs.shift_id WHERE cs.course_id=c.id) shifts
                    FROM courses c LEFT JOIN categories cat ON cat.id=c.category_id WHERE c.status='active' ORDER BY c.admission_open DESC, c.name");
        foreach ($rows as &$c) { $c['open'] = course_admission_open($c); $c['url'] = Seo::courseUrl($c); } unset($c);
        return $rows;
    }

    public function home(): void
    {
        $courses = self::courses();
        $cats = []; foreach ($courses as $c) $cats[$c['category_id'] ? 'c' . $c['category_id'] : 'other'] = $c['cat_name'] ?: 'Other Courses';
        $nTrainers = 0; try { $nTrainers = (int)qv("SELECT COUNT(*) FROM trainers"); } catch (\Throwable $e) {}
        $list = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'itemListElement' => array_map(fn($c, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => $c['url'], 'name' => $c['name']], $courses, array_keys($courses))];
        $this->show('site/home', [
            'active' => 'home', 'courses' => $courses, 'cats' => $cats,
            'ann' => qa("SELECT * FROM announcements WHERE show_on_site=1 ORDER BY id DESC LIMIT 5"),
            'stories' => qa("SELECT * FROM stories WHERE published=1 ORDER BY id DESC LIMIT 6"),
            'gal' => qa("SELECT * FROM gallery ORDER BY id DESC LIMIT 12"),
            'nStudents' => (int)qv("SELECT COUNT(*) FROM students"), 'nTrainers' => $nTrainers, 'history' => array_slice(Seo::history(), -4),
        ], Seo::withMeta('home', ['title' => S('site_name', 'Technical College') . (S('tagline') ? ' — ' . S('tagline') : ''), 'url' => site_url(), 'jsonld' => [Seo::organization(), $list]]));
    }

    public function course(): void
    {
        $c = q1("SELECT c.*, cat.name cat_name, (SELECT GROUP_CONCAT(s.name ORDER BY s.id SEPARATOR ', ') FROM course_shift cs JOIN shifts s ON s.id=cs.shift_id WHERE cs.course_id=c.id) shifts
                 FROM courses c LEFT JOIN categories cat ON cat.id=c.category_id WHERE c.id=? AND c.status='active'", [(int)($_GET['id'] ?? 0)]);
        if (!$c) { $this->notFound(); return; }
        $c['open'] = course_admission_open($c); $c['url'] = Seo::courseUrl($c);
        brand_course((int)$c['id']);
        $others = array_values(array_filter(self::courses(), fn($x) => (int)$x['id'] !== (int)$c['id']));
        $crumbs = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => site_url()], ['@type' => 'ListItem', 'position' => 2, 'name' => 'Courses', 'item' => site_url() . '#courses'], ['@type' => 'ListItem', 'position' => 3, 'name' => $c['name'], 'item' => $c['url']]]];
        $this->show('site/course', ['c' => $c, 'others' => array_slice($others, 0, 3)], Seo::withMeta('course:' . (int)$c['id'], [
            'title' => $c['name'] . ' course in ' . (S('city') ?: 'Gambat') . ' — ' . S('site_name'), 'url' => $c['url'], 'type' => 'article',
            'description' => $c['description'] ?: $c['name'] . ' course' . ($c['duration'] ? ' (' . $c['duration'] . ')' : '') . ' at ' . S('site_name') . '. Fee in easy installments. Apply online.',
            'image' => $c['image'] ? site_url() . 'uploads/' . $c['image'] : null, 'jsonld' => [Seo::course($c), $crumbs, Seo::organization()]]));
    }

    public function history(): void
    {
        $this->show('site/history', ['active' => 'history', 'events' => Seo::history(), 'fb' => Seo::socials()], Seo::withMeta('history', [
            'title' => 'Our History & Facebook Updates — ' . S('site_name'), 'url' => site_url() . 'history',
            'description' => 'The story of ' . S('site_name') . (S('founded_year') ? ' since ' . S('founded_year') : '') . ': milestones, achievements and latest news from our Facebook page.']));
    }

    /** Custom page made in Admin > SEO & Pages  (/page/<slug>) */
    public function customPage(): void
    {
        $slug = is_string($_GET['slug'] ?? null) ? strtolower($_GET['slug']) : '';
        $p = preg_match('/^[a-z0-9-]{1,80}$/', $slug) ? \App\Models\Page::bySlug($slug) : null;
        if (!$p) { $this->notFound(); return; }
        $url = \App\Models\Page::url($p);
        $crumbs = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => site_url()], ['@type' => 'ListItem', 'position' => 2, 'name' => $p['title'], 'item' => $url]]];
        $this->show('site/page', ['p' => $p, 'active' => 'page:' . $p['slug']], ['title' => ($p['meta_title'] ?: $p['title']) . ' — ' . S('site_name'), 'url' => $url, 'type' => 'article',
            'description' => $p['meta_description'] ?: \App\Services\Markup::plain($p['content']), 'keywords' => $p['keywords'] ?: null,
            'image' => $p['image'] ? site_url() . 'uploads/' . $p['image'] : null, 'jsonld' => [['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => $p['title'], 'url' => $url,
                'dateModified' => date('c', strtotime($p['updated_at'] ?: $p['created_at'])), 'isPartOf' => ['@type' => 'WebSite', 'name' => S('site_name'), 'url' => site_url()]], $crumbs, Seo::organization()]]);
    }

    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $u = [[site_url(), 'daily', '1.0'], [site_url() . 'history', 'weekly', '0.7'], [site_url() . 'apply.php', 'weekly', '0.8']];
        foreach (self::courses() as $c) if (empty(\App\Models\Page::meta('course:' . $c['id'])['noindex'])) $u[] = [$c['url'], 'weekly', '0.9'];
        foreach (\App\Models\Page::all(true) as $p) $u[] = [\App\Models\Page::url($p), 'monthly', '0.6'];
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($u as [$loc, $freq, $pr]) echo '<url><loc>' . htmlspecialchars($loc, ENT_XML1) . "</loc><lastmod>" . date('Y-m-d') . "</lastmod><changefreq>$freq</changefreq><priority>$pr</priority></url>";
        echo '</urlset>';
    }

    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nAllow: /\nDisallow: /app/\nDisallow: /api/\nDisallow: /login.php\nDisallow: /storage/\nDisallow: /cron/\n\nSitemap: " . site_url() . "sitemap.xml\n";
    }

    public function notFound(): void
    {
        http_response_code(404);
        $this->show('site/notfound', [], ['title' => 'Page not found — ' . S('site_name'), 'noindex' => true]);
    }
}
