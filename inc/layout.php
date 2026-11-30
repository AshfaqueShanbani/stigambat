<?php
// Admin / portal layout + tiny form helpers
/** Open errors in the last 24 h (badge on the Developer Console menu) */
function dev_open_errors(): int {
    if (!is_dev()) return 0;
    try { App\Models\ErrorLog::ensureTable(); return (int)qv("SELECT COUNT(*) FROM app_errors WHERE resolved=0 AND last_seen > DATE_SUB(NOW(), INTERVAL 1 DAY)"); } catch (Throwable $e) { return 0; }
}
/** High-severity attacks in the last 24 h (badge on the Security Center menu, admin only) */
function security_alerts(): int {
    if (!is_admin() || !App\Security\Firewall::ensureTables()) return 0;
    try { return (int)qv("SELECT COUNT(DISTINCT ip) FROM security_events WHERE severity>=8 AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)"); } catch (Throwable $e) { return 0; }
}
function menu_items(): array {
    $newApps = can('applications.manage') ? (int)qv("SELECT COUNT(*) FROM applications WHERE status='new'") : 0;
    return [
      'Main' => [
        ['Dashboard', 'bi-speedometer2', 'app/dashboard.php', 'dashboard.view'],
        ['Student Complaints', 'bi-megaphone-fill', 'app/complaints.php', 'admin.only', open_complaints()],
        ['Trainer Home', 'bi-house-door', 'app/trainer.php', 'trainer.portal'],
        ['Student Home', 'bi-house-door', 'app/student.php', 'student.portal'],
      ],
      'Admissions' => [
        ['Applications', 'bi-inbox-fill', 'app/applications.php', 'applications.manage', $newApps],
        ['Students', 'bi-people-fill', 'app/students.php', 'students.view'],
        ['Add Student', 'bi-person-plus-fill', 'app/student_form.php', 'students.manage'],
        ['Import Students', 'bi-file-earmark-arrow-up-fill', 'app/import.php', 'students.manage'],
        ['ID Cards', 'bi-person-badge-fill', 'app/idcards.php', 'idcards.manage'],
        ['Scan ID Card (QR)', 'bi-qr-code-scan', 'app/scan.php', 'idcards.manage'],
      ],
      'Academics' => [
        ['Courses & Shifts', 'bi-journal-bookmark-fill', 'app/courses.php', 'courses.manage'],
        ['Batches', 'bi-collection-fill', 'app/batches.php', 'batches.manage'],
      ],
      'Fees' => [
        ['Collect Fee', 'bi-cash-coin', 'app/collect.php', 'fees.collect'],
        ['Pending / Remaining', 'bi-exclamation-triangle-fill', 'app/pending.php', 'fees.pending'],
        ['All Receipts', 'bi-receipt', 'app/payments.php', 'reports.view'],
        ['Reports', 'bi-file-earmark-bar-graph-fill', 'app/reports.php', 'reports.view'],
        ['Daily Expenses · روزانو خرچ', 'bi-cash-stack', 'app/expenses.php', 'expenses.manage'],
        ['FBR Tax', 'bi-bank2', 'app/tax.php', 'tax.manage'],
        ['Trainer Earnings', 'bi-wallet2', 'app/reports.php?r=trainers', 'trainers.earnings'],
      ],
      'Teaching' => [
        ['My Batches', 'bi-collection', 'app/trainer.php', 'trainer.portal'],
        ['Assignments', 'bi-journal-check', 'app/assignments.php', 'trainer.portal'],
        ['Mock Tests', 'bi-patch-question-fill', 'app/tests.php', 'trainer.portal'],
      ],
      'My Studies' => [
        ['My Fees', 'bi-wallet-fill', 'app/s_fees.php', 'student.portal'],
        ['My Assignments', 'bi-journal-check', 'app/s_assignments.php', 'student.portal'],
        ['My Mock Tests', 'bi-patch-question-fill', 'app/s_tests.php', 'student.portal'],
        ['My ID Card', 'bi-person-badge-fill', 'app/s_idcard.php', 'student.portal'],
        ['Complaint / Feedback', 'bi-chat-left-dots-fill', 'app/s_complaints.php', 'student.portal'],
      ],
      'Website' => [
        ['SEO & Pages (Google)', 'bi-graph-up-arrow', 'app/seo.php', 'content.manage'],
        ['Gallery / Stories / Notices', 'bi-images', 'app/content.php', 'content.manage'],
        ['View Website', 'bi-box-arrow-up-right', 'index.php', 'content.manage'],
      ],
      'System' => [
        ['Developer Console', 'bi-code-square', 'app/developer.php', 'developer', dev_open_errors()],
        ['Users & Trainers', 'bi-person-gear', 'app/users.php', 'users.manage'],
        ['Roles & Rights', 'bi-shield-lock-fill', 'app/roles.php', 'roles.manage'],
        ['Institutes (2nd name / logo)', 'bi-building', 'app/institutes.php', 'settings.manage'],
        ['Settings', 'bi-gear-fill', 'app/settings.php', 'settings.manage'],
        ['Security Center', 'bi-shield-fill-exclamation', 'app/security.php', 'admin.only', security_alerts()],
        ['Logs', 'bi-clock-history', 'app/logs.php', 'logs.view'],
        ['Backup', 'bi-cloud-download-fill', 'app/backup.php', 'backup.manage'],
        ['My Profile', 'bi-person-circle', 'app/profile.php', null],
      ],
    ];
}

/** Student portal: institute of the student's course. Trainer portal: institute of his batches (if they all belong to one). */
function portal_brand(): void {
    try {
        if (can('student.portal') && ($st = my_student())) { brand_course((int)$st['course_id']); return; }
        if (can('trainer.portal') && inst_ready()) {
            $ids = array_column(qa("SELECT DISTINCT COALESCE(c.institute_id,0) i FROM batch_trainers bt JOIN batches b ON b.id=bt.batch_id JOIN courses c ON c.id=b.course_id WHERE bt.trainer_id=?", [(int)me()['id']]), 'i');
            if (count($ids) === 1 && (int)$ids[0] > 0) brand_use(brand_map(inst_row((int)$ids[0])));
        }
    } catch (Throwable $e) {}
}
function page_start(string $title, array $o = []): void {
    $u = me(); $cur = basename($_SERVER['SCRIPT_NAME']);
    if ($u && empty($GLOBALS['TCMS_BRAND']) && !can('settings.manage')) portal_brand();   // student / trainer see their own institute's name + logo
    $name = S('site_name', 'Technical College'); $logo = logo_url();
    ?><!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> — <?= e($name) ?></title>
<?php if (S('favicon')): ?><link rel="icon" href="<?= e(img(S('favicon'))) ?>"><?php endif; ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/datatables.net-bs5@1.13.8/css/dataTables.bootstrap5.min.css">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/app.css?v=7"><meta name="robots" content="noindex,nofollow">
</head><body>
<?php if ($u): ?>
<aside class="sidebar" id="sidebar">
  <div class="brand"><?php if ($logo): ?><img src="<?= e($logo) ?>" alt=""><?php else: ?><span class="bi bi-mortarboard-fill"></span><?php endif; ?>
    <div><strong><?= e(S('site_short', $name)) ?></strong><small><?= e($u['role_name']) ?></small></div></div>
  <nav><?php
    $seen = [];
    foreach (menu_items() as $group => $items) {
        $out = '';
        foreach ($items as $it) {
            [$label, $icon, $href, $perm] = $it; $badge = $it[4] ?? 0;
            if ($perm === 'developer' ? !is_dev() : ($perm && !can($perm))) continue;
            $key = $label . $href; if (isset($seen[$href]) && $label !== 'View Website') continue; $seen[$href] = 1;
            $active = (basename(parse_url($href, PHP_URL_PATH)) === $cur && ($href !== 'app/reports.php?r=trainers' || ($_GET['r'] ?? '') === 'trainers')) ? 'active' : '';
            $out .= "<a class='$active' href='" . e(url($href)) . "'><i class='bi $icon'></i> " . e($label) . ($badge ? " <span class='badge bg-danger ms-auto'>$badge</span>" : '') . "</a>";
        }
        if ($out) echo "<div class='grp'>" . e($group) . "</div>$out";
    }
    echo "<a href='" . e(url('logout.php')) . "'><i class='bi bi-box-arrow-right'></i> Logout</a>";
  ?></nav>
</aside>
<?php endif; ?>
<div class="main <?= $u ? '' : 'nomenu' ?>">
  <?php if ($u): ?><div class="sb-backdrop" onclick="document.getElementById('sidebar').classList.remove('open')"></div><header class="topbar"><button class="btn btn-sm btn-light d-md-none" aria-label="Menu" onclick="document.getElementById('sidebar').classList.toggle('open')"><i class="bi bi-list fs-5"></i></button>
    <h5 class="mb-0 text-truncate"><?= e($title) ?></h5><span class="ms-auto small text-muted text-truncate d-none d-sm-inline"><i class="bi bi-person-circle"></i> <?= e($u['full_name']) ?></span></header><?php endif; ?>
  <?php if (!empty($_SESSION['dev_uid'])): ?><div class="dev-bar no-print"><i class="bi bi-incognito"></i> Developer view: you are using the system as <b><?= e($u['full_name'] ?? '') ?></b> (<?= e($u['role_name'] ?? '') ?>)
    <form method="post" action="<?= e(url('app/developer.php')) ?>" class="d-inline ms-2"><?= csrf() ?><input type="hidden" name="do" value="return"><button class="btn btn-sm btn-light py-0">Return to my account</button></form></div><?php endif; ?>
  <div class="content"><?= flashes() ?>
<?php }

function page_end(string $extraJs = ''): void { ?>
  </div><footer class="app-foot no-print">Powered by <a href="https://techlancepvt.com" target="_blank" rel="noopener">Techlancepvt.com</a> &nbsp;·&nbsp; info@techlancepvt.com &nbsp;·&nbsp; 03011188861</footer></div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net@1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-bs5@1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script src="<?= BASE_URL ?>assets/js/app.js?v=7"></script>
<?= $extraJs ?>
</body></html><?php }

// ── form helpers (render inside <div class="row g-3">) ────────────────────────
function f_input(string $n, string $label, $v = '', string $type = 'text', string $attr = '', string $col = 'col-md-6'): void {
    echo "<div class='$col'><label class='form-label'>" . e($label) . "</label><input type='$type' name='$n' class='form-control' value='" . e($v) . "' $attr></div>";
}
function f_select(string $n, string $label, array $opts, $v = '', string $attr = '', string $col = 'col-md-6', ?string $blank = ''): void {
    echo "<div class='$col'><label class='form-label'>" . e($label) . "</label><select name='$n' class='form-select' $attr>";
    if ($blank !== null) echo "<option value=''>" . e($blank ?: '— select —') . "</option>";
    foreach ($opts as $k => $t) echo "<option value='" . e($k) . "'" . ((string)$k === (string)$v ? ' selected' : '') . ">" . e($t) . "</option>";
    echo "</select></div>";
}
function f_area(string $n, string $label, $v = '', int $rows = 3, string $col = 'col-12'): void {
    echo "<div class='$col'><label class='form-label'>" . e($label) . "</label><textarea name='$n' rows='$rows' class='form-control'>" . e($v) . "</textarea></div>";
}
function f_check(string $n, string $label, bool $on = false, string $col = 'col-md-6'): void {
    echo "<div class='$col'><div class='form-check form-switch mt-4'><input class='form-check-input' type='checkbox' name='$n' value='1' id='c_$n'" . ($on ? ' checked' : '') . "><label class='form-check-label' for='c_$n'>" . e($label) . "</label></div></div>";
}
function badge_status(string $s): string {
    $m = ['paid' => 'success', 'active' => 'success', 'approved' => 'success', 'published' => 'success', 'partial' => 'warning', 'pending' => 'secondary', 'new' => 'primary',
          'contacted' => 'info', 'rejected' => 'danger', 'inactive' => 'secondary', 'dropped' => 'danger', 'completed' => 'info', 'draft' => 'secondary', 'overdue' => 'danger', 'open' => 'success', 'running' => 'primary', 'closed' => 'secondary', 'in_progress' => 'warning', 'resolved' => 'success'];
    return "<span class='badge bg-" . ($m[$s] ?? 'secondary') . "'>" . e(ucfirst(str_replace('_', ' ', $s))) . "</span>";
}
function table_open(array $heads, string $cls = 'dt'): void {
    echo "<div class='table-responsive'><table class='table table-hover align-middle $cls'><thead><tr>";
    foreach ($heads as $h) echo "<th>" . e($h) . "</th>";
    echo "</tr></thead><tbody>";
}
function table_close(): void { echo "</tbody></table></div>"; }