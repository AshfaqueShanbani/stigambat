<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Models\Page;
use App\Services\Seo;
use App\Services\SeoAudit;

/** Admin > Website > SEO & Pages : score + checklist, SEO settings, page SEO + custom pages, course SEO. */
final class SeoController extends Controller
{
    public const TABS = ['overview' => ['SEO score', 'bi-graph-up-arrow'], 'settings' => ['SEO settings', 'bi-gear'], 'pages' => ['Pages', 'bi-file-earmark-richtext'], 'courses' => ['Courses SEO', 'bi-journal-bookmark']];
    public const SETTINGS = ['seo_description', 'seo_keywords', 'city', 'founded_year', 'google_verification', 'bing_verification', 'ga_id', 'facebook_url', 'facebook_url2', 'youtube_url', 'instagram_url', 'history'];

    public function index(): void
    {
        $me = need('settings.manage', 'content.manage');
        Page::ensureTables();
        $tab = isset(self::TABS[$this->get('tab')]) ? $this->get('tab') : 'overview';
        if ($this->isPost()) { $this->save($tab, $me); return; }
        $data = ['tab' => $tab, 'tabs' => self::TABS];
        if ($tab === 'overview') $data += SeoAudit::run();
        if ($tab === 'pages') {
            $data['pages'] = Page::all(); $data['meta'] = array_map(fn($k) => Page::meta($k), array_combine(array_keys(Page::BUILTIN), array_keys(Page::BUILTIN)));
            $id = (int)$this->get('id'); $data['edit'] = $this->get('new') !== '' ? [] : ($id ? Page::find($id) : null);
        }
        if ($tab === 'courses') {
            $data['courses'] = qa("SELECT c.id, c.name, c.description, c.image, c.status, c.duration FROM courses c ORDER BY c.status, c.name");
            foreach ($data['courses'] as &$c) { $c['meta'] = Page::meta('course:' . $c['id']); $c['url'] = Seo::courseUrl($c); } unset($c);
        }
        $this->page('SEO & Pages', 'seo/' . $tab, $data);
    }

    private function save(string $tab, array $me): void
    {
        $do = post('do'); $back = 'app/seo.php?tab=' . $tab;
        try {
            if ($do === 'settings') {
                foreach (['facebook_url', 'facebook_url2', 'youtube_url', 'instagram_url'] as $k) if (post($k) !== '' && !preg_match('#^https://[^\s"<>]+$#i', post($k))) throw new \RuntimeException('Link must start with https:// — ' . $k);
                if (post('ga_id') !== '' && !preg_match('/^G-[A-Z0-9]{4,15}$/i', post('ga_id'))) throw new \RuntimeException('Google Analytics ID looks like G-XXXXXXXXXX');
                foreach (self::SETTINGS as $k) {
                    $v = $k === 'history' ? mb_substr(str_replace("\r\n", "\n", (string)($_POST['history'] ?? '')), 0, 8000) : mb_substr(post($k), 0, 400);
                    if (in_array($k, ['google_verification', 'bing_verification'], true)) $v = preg_match('/content="([^"]+)"/', $v, $m) ? $m[1] : preg_replace('/[^\w.\-]/', '', $v);   // accepts the whole <meta> tag too
                    if ($k === 'ga_id') $v = strtoupper($v);
                    set_setting($k, $v);
                }
                audit('seo_settings'); flash('success', 'SEO settings saved.');
            } elseif ($do === 'meta') {
                $k = post('k');
                if (!isset(Page::BUILTIN[$k]) && !preg_match('/^course:\d+$/', $k)) throw new \RuntimeException('Unknown page.');
                Page::setMeta($k, post('title'), post('description'), post('keywords'), post('noindex') === '1');
                if (preg_match('/^course:(\d+)$/', $k, $m) && isset($_POST['course_description'])) ex("UPDATE courses SET description=? WHERE id=?", [nul(mb_substr(post('course_description'), 0, 5000)), (int)$m[1]]);
                audit('seo_meta', $k); flash('success', 'Saved. Google will show the new text after its next visit (a few days).');
                if (str_starts_with($k, 'course:')) $back .= '#c' . substr($k, 7);
            } elseif ($do === 'page_save') {
                $id = (int)post('id'); $title = post('title');
                if ($title === '') throw new \RuntimeException('Page title is required.');
                $slug = Page::slugFor(post('slug'), $title, $id);
                $img = save_image('image', 'pages', 1200);
                $v = [$slug, mb_substr($title, 0, 150), mb_substr((string)($_POST['content'] ?? ''), 0, 60000), nul(mb_substr(post('meta_title'), 0, 80)), nul(mb_substr(post('meta_description'), 0, 200)),
                      nul(mb_substr(post('keywords'), 0, 255)), post('in_menu') === '1' ? 1 : 0, post('in_footer') === '1' ? 1 : 0, post('published') === '1' ? 1 : 0, (int)post('sort_order'), (int)$me['id']];
                if ($id) {
                    if ($img) { $old = Page::find($id); delete_upload($old['image'] ?? null); }
                    ex("UPDATE pages SET slug=?, title=?, content=?, meta_title=?, meta_description=?, keywords=?, in_menu=?, in_footer=?, published=?, sort_order=?, updated_by=?, updated_at=NOW()" . ($img ? ', image=?' : '') . " WHERE id=?", array_merge($v, $img ? [$img] : [], [$id]));
                } else $id = (int)ex("INSERT INTO pages (slug,title,content,meta_title,meta_description,keywords,in_menu,in_footer,published,sort_order,updated_by,updated_at,image) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?)", array_merge($v, [$img]));
                audit('page_save', $slug); flash('success', 'Page saved: <a target="_blank" href="' . e(site_url() . 'page/' . $slug) . '">' . e(site_url() . 'page/' . $slug) . '</a>');
                $back .= '&id=' . $id;
            } elseif ($do === 'page_del') {
                $p = Page::find((int)post('id'));
                if ($p) { delete_upload($p['image']); ex("DELETE FROM pages WHERE id=?", [(int)$p['id']]); audit('page_delete', $p['slug']); flash('success', 'Page deleted.'); }
            } elseif ($do === 'page_starter') {
                $made = 0;
                foreach (self::starters() as [$t, $body]) if (!qv("SELECT 1 FROM pages WHERE title=?", [$t])) { ex("INSERT INTO pages (slug,title,content,in_footer,published,updated_by,updated_at) VALUES (?,?,?,1,0,?,NOW())", [Page::slugFor('', $t, 0), $t, $body, (int)$me['id']]); $made++; }
                flash('success', "$made draft pages created. Edit the text, tick Published and save each one.");
            } else throw new \RuntimeException('Unknown action.');
        } catch (\RuntimeException $e) { flash('danger', e($e->getMessage())); }
        redirect($back);
    }

    /** Ready-made drafts (not published until staff edit and publish them) */
    public static function starters(): array
    {
        $n = S('site_name', 'our institute'); $city = S('city', 'Gambat');
        return [
            ['Admission Procedure', "## How to get admission at $n\n\n1. Choose your course on our website.\n2. Fill the online admission form (2 minutes).\n3. Our office calls you to confirm the timing and fee plan.\n4. Pay the first installment and get your student login and ID card.\n\n## Documents needed\n\n- CNIC / B-Form copy\n- Last result card (Matric / Inter)\n- 2 passport size photos\n\n[Apply online now](/apply.php)"],
            ['Fee Structure', "## Fee structure and installments\n\nAll courses can be paid in easy monthly installments. The fee of every course is shown on its course page.\n\n- First installment at admission\n- Remaining installments every month\n- Receipt is given for every payment\n\nFor scholarships and discounts please visit the office in $city."],
            ['Frequently Asked Questions', "## Do you give a certificate?\n\nYes, every student gets a certificate after completing the course.\n\n## Can I pay the fee in installments?\n\nYes, the fee is paid in easy monthly installments.\n\n## Are there morning and evening classes?\n\nYes. Choose your shift in the admission form.\n\n## Where is the institute?\n\n" . (S('address') ?: $city)],
        ];
    }
}
