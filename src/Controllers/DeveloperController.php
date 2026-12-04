<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Models\ErrorLog;
use App\Security\Firewall;
use App\Services\Export;

/**
 * Developer Console — only for the Developer role.
 *   Overview · Errors (what is breaking, where, for whom) · Accounts (create / reset / disable / login-as any user)
 *   System (PHP, extensions, database, folders, raw settings) · Tools (maintenance mode, show errors, cache, log cleanup)
 * When no Developer exists yet, the Administrator may open it once to create the first Developer account.
 */
final class DeveloperController extends Controller
{
    public const TABS = ['overview' => ['Overview', 'bi-speedometer'], 'errors' => ['Errors', 'bi-bug-fill'], 'accounts' => ['Accounts', 'bi-people-fill'],
                         'system' => ['System', 'bi-cpu-fill'], 'tools' => ['Tools', 'bi-tools']];
    private const SECRET_KEYS = ['smtp_pass', 'api_key', 'cron_key'];

    public function index(): void
    {
        // stop "login as" — allowed while viewing as another user
        if ($this->isPost() && post('do') === 'return' && !empty($_SESSION['dev_uid'])) {
            $dev = (int)$_SESSION['dev_uid']; $as = (int)($_SESSION['uid'] ?? 0);
            session_regenerate_id(true); $_SESSION['uid'] = $dev; unset($_SESSION['dev_uid'], $_SESSION['_fp']);
            audit('dev_return', "back from user #$as"); flash('info', 'Back to your Developer account.'); redirect('app/developer.php?tab=accounts');
        }
        $me = need_login();
        $devRole = developer_role_id();
        if (!is_dev()) {
            if (is_admin() && !(int)qv("SELECT COUNT(*) FROM users WHERE role_id=?", [$devRole])) { $this->setup($devRole); return; }
            http_response_code(403); page_start('Access denied'); echo "<div class='alert alert-danger'>Only the Developer can open this page.</div>"; page_end(); exit;
        }
        $tab = isset(self::TABS[$this->get('tab')]) ? $this->get('tab') : 'overview';
        if ($this->isPost()) { $this->action($me, $devRole, $tab); return; }
        $method = 'tab' . ucfirst($tab);
        $data = $this->$method() + ['tab' => $tab, 'tabs' => self::TABS, 'me' => $me];
        $this->page('Developer Console', 'developer/' . $tab, $data);
    }

    /** First run: an Administrator creates the Developer account (only possible while none exists). */
    private function setup(int $devRole): void
    {
        if ($this->isPost() && post('do') === 'setup') {
            try {
                [$id, $pw] = $this->saveAccount(0, $devRole, true);
                audit('dev_setup', 'first developer #' . $id);
                flash('success', 'Developer account created.' . ($pw ? ' Password: <b>' . e($pw) . '</b> (shown once).' : '') . ' Log out and sign in with it to open the Developer Console.');
            } catch (\RuntimeException $e) { flash('danger', e($e->getMessage())); }
            redirect('app/developer.php');
        }
        $this->page('Developer setup', 'developer/setup', []);
    }

    private function action(array $me, int $devRole, string $tab): void
    {
        $do = post('do'); $id = (int)post('id'); $back = 'app/developer.php?tab=' . $tab;
        try {
            switch ($do) {
                // ── errors ──
                case 'err_fix': ErrorLog::setResolved($id, true, post('note')); flash('success', 'Marked as fixed. If it happens again it re-opens automatically.'); $back .= $id ? '&id=' . $id : ''; break;
                case 'err_open': ErrorLog::setResolved($id, false); flash('info', 'Re-opened.'); $back .= '&id=' . $id; break;
                case 'err_del': ErrorLog::delete($id); flash('success', 'Error deleted.'); break;
                case 'err_clear': flash('success', ErrorLog::clearResolved() . ' fixed errors deleted.'); break;
                case 'err_file_clear': @file_put_contents(ROOT . '/storage/logs/errors.log', ''); flash('success', 'File log emptied.'); break;
                case 'err_test':
                    \App\Core\ErrorHandler::onError(E_USER_WARNING, 'Test warning from Developer Console (safe to delete)', __FILE__, __LINE__);
                    flash('success', 'Test error #' . \App\Core\ErrorHandler::$lastRef . ' logged — logging works.'); break;
                // ── accounts ──
                case 'acc_save':
                    [$uid, $pw] = $this->saveAccount($id, (int)post('role_id'));
                    audit('dev_account_save', "#$uid " . post('username'));
                    flash('success', 'Account saved.' . ($pw ? ' Password: <b>' . e($pw) . '</b> (shown once — give it to the user).' : '')); break;
                case 'acc_reset':
                    $pw = post('pw_mode') === 'custom' ? \App\Services\Accounts::choosePassword('custom', (string)($_POST['pw_custom'] ?? '')) : self::password();
                    ex("UPDATE users SET password=?, status='active' WHERE id=?", [password_hash($pw, PASSWORD_DEFAULT), $id]);
                    ex("DELETE FROM login_attempts WHERE username=(SELECT username FROM users WHERE id=?)", [$id]);
                    audit('dev_password_reset', "#$id"); $ru = q1("SELECT full_name, username, phone FROM users WHERE id=?", [$id]); flash('success', 'Password changed.' . \App\Services\Accounts::credentialsHtml($ru['full_name'] ?? '', $ru['username'] ?? '', $pw, $ru['phone'] ?? null)); break;
                case 'acc_toggle':
                    if ($id === (int)$me['id']) throw new \RuntimeException('You cannot disable your own account.');
                    ex("UPDATE users SET status=IF(status='active','disabled','active') WHERE id=?", [$id]); audit('dev_account_toggle', "#$id"); flash('success', 'Status changed.'); break;
                case 'acc_unlock':
                    ex("DELETE FROM login_attempts WHERE username=(SELECT username FROM users WHERE id=?)", [$id]); flash('success', 'Login lock removed.'); break;
                case 'acc_loginas':
                    $u = q1("SELECT u.*, r.slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?", [$id]);
                    if (!$u || $u['status'] !== 'active') throw new \RuntimeException('Only active accounts can be opened.');
                    if ($u['slug'] === 'developer') throw new \RuntimeException('You cannot log in as another Developer.');
                    audit('dev_login_as', "#$id {$u['username']}");
                    session_regenerate_id(true); $_SESSION['dev_uid'] = (int)$me['id']; $_SESSION['uid'] = $id; unset($_SESSION['_fp']);
                    redirect(home_page());
                // ── tools ──
                case 'maint':
                    set_setting('maintenance', post('on') === '1' ? '1' : '0'); set_setting('maintenance_msg', mb_substr(post('msg'), 0, 300));
                    audit('dev_maintenance', post('on')); flash(post('on') === '1' ? 'warning' : 'success', post('on') === '1' ? 'Maintenance mode is ON — only Developers can use the system.' : 'Maintenance mode OFF.'); break;
                case 'show_errors': set_setting('dev_show_errors', post('on') === '1' ? '1' : '0'); flash('success', 'Saved.'); break;
                case 'cache':
                    $n = 0; foreach (glob(ROOT . '/storage/cache/*') ?: [] as $f) if (is_file($f) && @unlink($f)) $n++;
                    flash('success', "$n cached files deleted."); break;
                case 'purge':
                    $d = max(30, (int)post('days'));
                    $n = (int)ex("DELETE FROM audit_log WHERE created_at < DATE_SUB(NOW(), INTERVAL $d DAY)") + (int)ex("DELETE FROM email_log WHERE created_at < DATE_SUB(NOW(), INTERVAL $d DAY)");
                    if (Firewall::ensureTables()) $n += (int)ex("DELETE FROM security_events WHERE created_at < DATE_SUB(NOW(), INTERVAL $d DAY)");
                    $n += (int)ex("DELETE FROM app_errors WHERE resolved=1 AND last_seen < DATE_SUB(NOW(), INTERVAL $d DAY)");
                    audit('dev_purge', "$n rows older than $d days"); flash('success', "$n old log rows deleted."); break;
                case 'setting':
                    $k = post('k');
                    if (!preg_match('/^[a-z0-9_]{2,60}$/', $k)) throw new \RuntimeException('Setting name: lowercase letters, numbers and _ only.');
                    if (in_array($k, self::SECRET_KEYS, true) && post('v') === '') throw new \RuntimeException('Secret values are not cleared from here.');
                    set_setting($k, (string)($_POST['v'] ?? '')); audit('dev_setting', $k); flash('success', 'Setting ' . e($k) . ' saved.'); break;
                default: throw new \RuntimeException('Unknown action.');
            }
        } catch (\RuntimeException $e) { flash('danger', e($e->getMessage())); }
        redirect($back);
    }

    public static function password(): string
    {
        $c = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $p = ''; for ($i = 0; $i < 10; $i++) $p .= $c[random_int(0, strlen($c) - 1)];
        return $p . random_int(10, 99);
    }

    /** Create / update any account. Returns [id, generatedPassword|null]. */
    private function saveAccount(int $id, int $roleId, bool $forceDev = false): array
    {
        $un = post('username'); $name = post('full_name'); $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : ''; $gen = null;
        if (!preg_match('/^[A-Za-z0-9_.@-]{3,50}$/', $un)) throw new \RuntimeException('Username: 3-50 characters (letters, numbers . _ - @).');
        if ($name === '') throw new \RuntimeException('Full name is required.');
        if (!q1("SELECT id FROM roles WHERE id=?", [$roleId])) throw new \RuntimeException('Choose a role.');
        if (post('email') !== '' && !filter_var(post('email'), FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('Email is not valid.');
        if (qv("SELECT 1 FROM users WHERE username=? AND id<>?", [$un, $id])) throw new \RuntimeException('Username already taken.');
        if ($pw === '' && !$id) $pw = $gen = self::password();
        if ($pw !== '' && (strlen($pw) < 8 || !preg_match('/\d/', $pw) || !preg_match('/[A-Za-z]/', $pw))) throw new \RuntimeException('Password: at least 8 characters with letters and numbers.');
        if ($forceDev && strlen($pw) < 10) throw new \RuntimeException('Developer password: at least 10 characters.');
        if ($id && $id === (int)(me()['id'] ?? 0) && $roleId !== (int)me()['role_id']) throw new \RuntimeException('You cannot change your own role.');
        $status = post('status') === 'disabled' ? 'disabled' : 'active';
        if ($id) {
            ex("UPDATE users SET username=?, full_name=?, email=?, phone=?, role_id=?, status=?" . ($pw !== '' ? ', password=?' : '') . " WHERE id=?",
               array_merge([$un, $name, nul(post('email')), nul(post('phone')), $roleId, $status], $pw !== '' ? [password_hash($pw, PASSWORD_DEFAULT)] : [], [$id]));
        } else {
            $id = (int)ex("INSERT INTO users (username,full_name,email,phone,role_id,status,password) VALUES (?,?,?,?,?,?,?)", [$un, $name, nul(post('email')), nul(post('phone')), $roleId, $status, password_hash($pw, PASSWORD_DEFAULT)]);
        }
        return [$id, $gen];
    }

    // ── tab data ──
    private function tabOverview(): array
    {
        $db = q1("SELECT ROUND(SUM(data_length+index_length)/1048576,2) mb FROM information_schema.tables WHERE table_schema=DATABASE()");
        return ['err' => ErrorLog::stats(), 'recent' => ErrorLog::list('open', '', '', 6), 'dbMb' => (float)($db['mb'] ?? 0),
            'counts' => q1("SELECT (SELECT COUNT(*) FROM users WHERE status='active') users, (SELECT COUNT(*) FROM students WHERE status='active') students, (SELECT COUNT(*) FROM payments WHERE voided=0 AND paid_on=CURDATE()) pays_today, (SELECT COUNT(*) FROM login_attempts WHERE at > DATE_SUB(NOW(), INTERVAL 1 DAY)) bad_logins"),
            'sec' => Firewall::ensureTables() ? (int)qv("SELECT COUNT(*) FROM security_events WHERE created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)") : 0,
            'audit' => qa("SELECT a.*, u.username FROM audit_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 12")];
    }

    private function tabErrors(): array
    {
        $state = in_array($this->get('state', 'open'), ['open', 'fixed', 'all'], true) ? $this->get('state', 'open') : 'open';
        $level = preg_match('/^[a-z]{0,20}$/', $this->get('level')) ? $this->get('level') : '';
        $q = $this->get('q');
        if ($this->get('export') !== '') {
            $rows = array_map(fn($e) => [$e['ref'], $e['level'], $e['message'], $e['file'] . ':' . $e['line'], (int)$e['hits'], $e['first_seen'], $e['last_seen'], $e['url'], $e['username'], $e['ip'], $e['resolved'] ? 'fixed' : 'open'], ErrorLog::list($state, $level, $q, 5000));
            Export::send('xlsx', 'Errors', 'errors-' . date('Ymd'), ['Ref', 'Level', 'Message', 'File:line', 'Times', 'First seen', 'Last seen', 'Last URL', 'User', 'IP', 'Status'], $rows);
        }
        $one = (int)$this->get('id') ? ErrorLog::find((int)$this->get('id')) : null;
        return ['rows' => ErrorLog::list($state, $level, $q), 'state' => $state, 'level' => $level, 'q' => $q, 'one' => $one, 'stats' => ErrorLog::stats(), 'fileLog' => ErrorLog::fileTail()];
    }

    private function tabAccounts(): array
    {
        $role = (int)$this->get('role'); $q = $this->get('q');
        $w = []; $p = [];
        if ($role) { $w[] = 'u.role_id=?'; $p[] = $role; }
        if ($q !== '') { $l = '%' . addcslashes($q, '%_\\') . '%'; $w[] = '(u.username LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; array_push($p, $l, $l, $l, $l); }
        $edit = (int)$this->get('id') ? q1("SELECT * FROM users WHERE id=?", [(int)$this->get('id')]) : null;
        return ['users' => qa("SELECT u.*, r.name role_name, r.slug, (SELECT COUNT(*) FROM login_attempts la WHERE la.username=u.username AND la.at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)) fails
                               FROM users u JOIN roles r ON r.id=u.role_id" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY FIELD(r.slug,'developer','admin') DESC, u.status, u.full_name LIMIT 1000", $p),
                'roles' => array_column(qa("SELECT id,name FROM roles ORDER BY id"), 'name', 'id'), 'role' => $role, 'q' => $q, 'edit' => $edit, 'new' => $this->get('new') !== ''];
    }

    private function tabSystem(): array
    {
        $tables = qa("SELECT table_name t, table_rows n, ROUND((data_length+index_length)/1024) kb FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY (data_length+index_length) DESC");
        $dirs = []; foreach (['uploads', 'storage', 'storage/cache', 'storage/logs', 'backups'] as $d) $dirs[$d] = is_dir(ROOT . "/$d") && is_writable(ROOT . "/$d");
        $settings = qa("SELECT k, v FROM settings ORDER BY k");
        foreach ($settings as &$s) if (in_array($s['k'], self::SECRET_KEYS, true) && $s['v'] !== '') $s['v'] = '•••••• (hidden)'; unset($s);
        return ['tables' => $tables, 'dirs' => $dirs, 'settings' => $settings,
            'info' => ['PHP version' => PHP_VERSION, 'Server' => (string)($_SERVER['SERVER_SOFTWARE'] ?? ''), 'Database' => (string)qv("SELECT VERSION()"), 'DB time' => (string)qv("SELECT NOW()"), 'PHP time' => date('Y-m-d H:i:s T'),
                       'Memory limit' => ini_get('memory_limit'), 'Upload max' => ini_get('upload_max_filesize') . ' / post ' . ini_get('post_max_size'), 'Max execution' => ini_get('max_execution_time') . ' s',
                       'Free disk' => ($f = @disk_free_space(ROOT)) ? round($f / 1073741824, 1) . ' GB' : '—', 'HTTPS' => \App\Security\Headers::https() ? 'yes' : 'NO', 'display_errors' => ini_get('display_errors') ? 'ON (unsafe)' : 'off (good)'],
            'ext' => array_map(fn($x) => [$x, extension_loaded($x)], ['mysqli', 'mbstring', 'gd', 'zip', 'zlib', 'openssl', 'curl', 'fileinfo', 'exif', 'intl'])];
    }

    private function tabTools(): array
    {
        return ['maint' => S('maintenance') === '1', 'msg' => S('maintenance_msg', 'The system is being updated. Please try again after a few minutes.'), 'show' => S('dev_show_errors', '1') === '1',
                'cache' => count(glob(ROOT . '/storage/cache/*') ?: [])];
    }
}
