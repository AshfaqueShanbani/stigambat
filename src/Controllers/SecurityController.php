<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Security\Firewall;
use App\Services\Export;

/** Security Center (Administrator only): attacks log with attacker details, blocked IPs, manual block / unblock, trusted IPs. */
final class SecurityController extends Controller
{
    public function index(): void
    {
        $me = need_login();
        if (!is_admin()) { need('admin.only'); }
        Firewall::ensureTables();

        if ($this->isPost()) {
            $do = post('do'); $ip = trim(post('ip'));
            if ($do === 'block') {
                if (!filter_var($ip, FILTER_VALIDATE_IP)) flash('danger', 'Enter a valid IP address.');
                elseif ($ip === ip()) flash('danger', 'You cannot block your own IP address.');
                elseif (Firewall::block($ip, post('reason') ?: 'Blocked by administrator', max(0, (int)post('hours')), (int)$me['id'])) { audit('ip_block', $ip); flash('success', 'IP ' . e($ip) . ' blocked.'); }
                else flash('warning', 'This IP is trusted (server / trusted list) and cannot be blocked.');
            } elseif ($do === 'unblock') {
                Firewall::unblock($ip); audit('ip_unblock', $ip); flash('success', 'IP ' . e($ip) . ' unblocked.');
            } elseif ($do === 'trusted') {
                $list = array_filter(array_map('trim', explode(',', post('trusted_ips'))), fn($x) => filter_var($x, FILTER_VALIDATE_IP));
                set_setting('trusted_ips', implode(',', $list)); audit('trusted_ips', implode(',', $list)); flash('success', 'Trusted IPs saved.');
            } elseif ($do === 'purge') {
                $n = (int)ex("DELETE FROM security_events WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)"); audit('security_purge', "$n rows"); flash('success', "$n old events (older than 90 days) deleted.");
            }
            redirect('app/security.php');
        }

        $days = in_array((int)$this->get('days', '7'), [1, 7, 30, 90], true) ? (int)$this->get('days', '7') : 7;
        $type = preg_match('/^[a-z_]{0,30}$/', $this->get('type')) ? $this->get('type') : '';
        $fip = filter_var($this->get('ip'), FILTER_VALIDATE_IP) ? $this->get('ip') : '';
        $w = "e.created_at > DATE_SUB(NOW(), INTERVAL $days DAY)"; $p = [];
        if ($type !== '') { $w .= " AND e.type=?"; $p[] = $type; }
        if ($fip !== '') { $w .= " AND e.ip=?"; $p[] = $fip; }
        $events = qa("SELECT e.*, u.username FROM security_events e LEFT JOIN users u ON u.id=e.user_id WHERE $w ORDER BY e.id DESC LIMIT 500", $p);

        if ($this->get('export') !== '') {
            $rows = array_map(fn($x) => [$x['created_at'], $x['ip'], $x['type'], (int)$x['severity'], $x['action'], $x['method'], $x['uri'], $x['field'], $x['payload'], $x['user_agent'], $x['referer'], $x['username']], $events);
            Export::send('xlsx', 'Security events', 'security-' . date('Ymd'), ['Time', 'IP', 'Attack type', 'Severity', 'Action', 'Method', 'URL', 'Field', 'Payload', 'Browser / tool', 'Referer', 'User'], $rows);
        }
        $this->page('Security Center', 'security/index', [
            'events' => $events, 'days' => $days, 'type' => $type, 'fip' => $fip,
            'stats' => q1("SELECT COUNT(*) n, COUNT(DISTINCT ip) ips, SUM(action='blocked') blocked, SUM(severity>=8) high FROM security_events WHERE created_at > DATE_SUB(NOW(), INTERVAL $days DAY)"),
            'top' => qa("SELECT ip, COUNT(*) n, SUM(severity) score, MAX(created_at) last, GROUP_CONCAT(DISTINCT type) types, MAX(user_agent) ua FROM security_events WHERE created_at > DATE_SUB(NOW(), INTERVAL $days DAY) GROUP BY ip ORDER BY score DESC LIMIT 15"),
            'byType' => qa("SELECT type, COUNT(*) n FROM security_events WHERE created_at > DATE_SUB(NOW(), INTERVAL $days DAY) GROUP BY type ORDER BY n DESC"),
            'blocked' => qa("SELECT b.*, u.username FROM blocked_ips b LEFT JOIN users u ON u.id=b.created_by ORDER BY b.id DESC"),
            'logins' => qa("SELECT ip, username, COUNT(*) n, MAX(at) last FROM login_attempts WHERE at > DATE_SUB(NOW(), INTERVAL 1 DAY) GROUP BY ip, username ORDER BY n DESC LIMIT 20"),
            'myIp' => ip(),
        ]);
    }
}
