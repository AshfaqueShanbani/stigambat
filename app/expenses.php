<?php
// Daily expenses: what was spent, on what, and WHO paid. English + Sindhi (سنڌي) text supported.
require_once __DIR__ . '/../inc/bootstrap.php';
need('expenses.manage');
$ready = exp_ready();
$CATS = ['Salary' => 'پگهار', 'Rent' => 'ڪرايو', 'Electricity' => 'بجلي', 'Internet & Phone' => 'انٽرنيٽ ۽ فون', 'Stationery & Printing' => 'اسٽيشنري ۽ ڇپائي', 'Repair & Maintenance' => 'مرمت',
         'Tea & Refreshment' => 'چانهه ۽ ناشتو', 'Transport & Fuel' => 'ٽرانسپورٽ ۽ پيٽرول', 'Cleaning' => 'صفائي', 'Books & Lab Material' => 'ڪتاب ۽ سامان', 'Marketing' => 'اشتهار', 'Other' => 'ٻيو'];
$METHODS = ['Cash' => 'نقد', 'Bank' => 'بئنڪ', 'JazzCash / Easypaisa' => 'جاز ڪيش / ايزي پيسا', 'Other' => 'ٻيو'];
$catLabel = fn($c) => $c ? ($CATS[$c] ?? null ? "$c · {$CATS[$c]}" : $c) : '—';
$instOn = $ready && inst_ready() && institutes();

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $do = post('do'); $id = (int)post('id');
        if ($do === 'save') {
            $date = post('spent_on'); $title = post('title'); $sd = post('title_sd'); $amt = round((float)post('amount'), 2); $by = post('paid_by');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new RuntimeException('Date is required.');
            if ($title === '' && $sd === '') throw new RuntimeException('Write the expense details (English or Sindhi).');
            if ($amt <= 0) throw new RuntimeException('Amount must be greater than zero.');
            if ($by === '') throw new RuntimeException('Please write who paid (Paid by).');
            $cat = isset($CATS[post('category')]) ? post('category') : 'Other'; $method = isset($METHODS[post('method')]) ? post('method') : 'Cash';
            $inst = $instOn ? ((int)post('institute_id') ?: null) : null;
            $title = $title !== '' ? $title : $sd;                                   // title is required in DB; Sindhi-only entries use the Sindhi text
            if ($id) {
                $old = q1("SELECT amount FROM expenses WHERE id=?", [$id]);
                ex("UPDATE expenses SET spent_on=?,category=?,title=?,title_sd=?,amount=?,paid_by=?,method=?,institute_id=?,remarks=? WHERE id=?", [$date, $cat, $title, nul($sd), $amt, $by, $method, $inst, nul(post('remarks')), $id]);
                audit('expense_edit', "#$id " . money($old['amount'] ?? 0) . ' -> ' . money($amt)); flash('success', 'Expense updated.');
            } else {
                ex("INSERT INTO expenses (spent_on,category,title,title_sd,amount,paid_by,method,institute_id,remarks,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)", [$date, $cat, $title, nul($sd), $amt, $by, $method, $inst, nul(post('remarks')), (int)me()['id']]);
                audit('expense_add', money($amt) . " · $title · by $by"); flash('success', 'Expense added. اخراجات شامل ٿي ويا.');
            }
        } elseif ($do === 'del' && is_admin()) {
            $old = q1("SELECT * FROM expenses WHERE id=?", [$id]);
            if ($old) { ex("DELETE FROM expenses WHERE id=?", [$id]); audit('expense_del', money($old['amount']) . ' · ' . $old['title']); flash('success', 'Expense deleted.'); }
        }
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); redirect('app/expenses.php' . ($_POST['id'] ?? '' ? '?edit=' . (int)$_POST['id'] : '')); }
    redirect('app/expenses.php');
}

// ── filters (default: this month) ──
$__f = App\Core\Filters::fromArray($_GET); $from = $__f->from; $to = $__f->to; $fCat = (string)($_GET['cat'] ?? ''); $fBy = (string)($_GET['by'] ?? ''); $fInst = (string)($_GET['inst'] ?? ''); $fQ = trim((string)($_GET['q'] ?? ''));
$rows = [];
if ($ready) {
    $w = "e.spent_on BETWEEN ? AND ?"; $p = [$from ?: '2000-01-01', $to ?: '2100-01-01'];
    if ($fCat !== '') { $w .= " AND e.category=?"; $p[] = $fCat; }
    if ($fBy !== '') { $w .= " AND e.paid_by=?"; $p[] = $fBy; }
    if ($instOn) { if ($fInst === 'main') $w .= " AND e.institute_id IS NULL"; elseif ((int)$fInst) { $w .= " AND e.institute_id=?"; $p[] = (int)$fInst; } }
    if ($fQ !== '') { $w .= " AND (e.title LIKE ? OR e.title_sd LIKE ? OR e.paid_by LIKE ? OR e.remarks LIKE ?)"; array_push($p, "%$fQ%", "%$fQ%", "%$fQ%", "%$fQ%"); }
    $rows = qa("SELECT e.*, u.full_name added_by FROM expenses e LEFT JOIN users u ON u.id=e.created_by WHERE $w ORDER BY e.spent_on DESC, e.id DESC", $p);
}
if ($ready && in_array($_GET['export'] ?? '', ['xlsx', 'csv', 'pdf'], true)) {
    $out = array_map(fn($r) => [$r['spent_on'], $r['category'], $r['title'], $r['title_sd'], $r['paid_by'], $r['method'], (float)$r['amount'], $r['remarks']], $rows);
    App\Services\Export::send($_GET['export'], 'Daily expenses', 'expenses-' . date('Ymd'), ['Date', 'Category', 'Details', 'Details (Sindhi)', 'Paid by', 'Method', 'Amount', 'Remarks'], $out, ['TOTAL (' . count($out) . ')', '', '', '', '', '', array_sum(array_column($out, 6)), ''], "Period: $from to $to");
}
$total = array_sum(array_map(fn($r) => (float)$r['amount'], $rows));
$byCat = $byWho = [];
foreach ($rows as $r) { $byCat[$r['category'] ?: 'Other'] = ($byCat[$r['category'] ?: 'Other'] ?? 0) + $r['amount']; $byWho[$r['paid_by']] = ($byWho[$r['paid_by']] ?? 0) + $r['amount']; }
arsort($byCat); arsort($byWho);
$today = $ready ? (float)qv("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE spent_on=CURDATE()") : 0;
$month = $ready ? (float)qv("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE DATE_FORMAT(spent_on,'%Y-%m')=DATE_FORMAT(CURDATE(),'%Y-%m')") : 0;
$payers = $ready ? array_column(qa("SELECT DISTINCT paid_by FROM expenses ORDER BY paid_by"), 'paid_by') : [];
$e = $ready && isset($_GET['edit']) ? q1("SELECT * FROM expenses WHERE id=?", [(int)$_GET['edit']]) : null;
$keep = array_filter(['from' => $from, 'to' => $to, 'cat' => $fCat, 'by' => $fBy, 'inst' => $fInst, 'q' => $fQ], fn($v) => $v !== '');

page_start('Daily Expenses');
?>
<link href="https://fonts.googleapis.com/css2?family=Noto+Naskh+Arabic:wght@400;600&display=swap" rel="stylesheet">
<style>.sd{font-family:"Noto Naskh Arabic","Segoe UI",Tahoma,Arial,sans-serif;font-size:1.08em}input.sd,textarea.sd{direction:rtl;text-align:right}</style>
<?php if (!$ready): ?><div class="alert alert-danger">Could not create the expenses table automatically. Run <code>sql/update_v4_expenses.sql</code> in phpMyAdmin, then reload.</div><?php endif; ?>
<div class="row g-3 mb-3">
  <?php foreach ([['Today · اڄ', $today, 'bi-cash-stack', 'bg-o'], ['This month · هي مهينو', $month, 'bi-calendar-minus', 'bg-r'], ['Selected period · چونڊيل مدو', $total, 'bi-funnel-fill', 'bg-n']] as [$l, $v, $ic, $bg]): ?>
  <div class="col-12 col-md-4"><div class="stat"><div class="ic <?= $bg ?>"><i class="bi <?= $ic ?>"></i></div><div><div class="v"><?= cur() ?> <?= money($v) ?></div><div class="l"><?= e($l) ?></div></div></div></div><?php endforeach; ?>
</div>
<?php if ($ready): ?>
<div class="card mb-3"><div class="card-header"><?= $e ? 'Edit expense · خرچ ۾ تبديلي' : 'Add expense · نئون خرچ داخل ڪريو' ?></div><div class="card-body">
<form method="post" class="row g-3"><?= csrf() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int)($e['id'] ?? 0) ?>">
<?php f_input('spent_on', 'Date · تاريخ', $e['spent_on'] ?? date('Y-m-d'), 'date', 'required', 'col-md-2');
f_select('category', 'Category · قسم', array_map(fn($k) => "$k · {$CATS[$k]}", array_combine(array_keys($CATS), array_keys($CATS))), $e['category'] ?? 'Other', '', 'col-md-3', null);
f_input('title', 'Details (English) · تفصيل', $e['title'] ?? '', 'text', 'placeholder="e.g. Office electricity bill"', 'col-md-4'); ?>
<div class="col-md-3"><label class="form-label">Details (سنڌي) · سنڌي ۾ تفصيل</label><input name="title_sd" class="form-control sd" dir="rtl" lang="sd" value="<?= e($e['title_sd'] ?? '') ?>" placeholder="مثال: آفيس جو بجلي بل"></div>
<?php f_input('amount', 'Amount · رقم (' . cur() . ')', $e['amount'] ?? '', 'number', 'required min="1" step="any"', 'col-md-2'); ?>
<div class="col-md-3"><label class="form-label">Paid by · ڪنھن ادا ڪيو</label><input name="paid_by" class="form-control" dir="auto" required list="payers" value="<?= e($e['paid_by'] ?? '') ?>" placeholder="Name / نالو"><datalist id="payers"><?php foreach ($payers as $pb): ?><option value="<?= e($pb) ?>"><?php endforeach; ?></datalist></div>
<?php f_select('method', 'Paid through · ڪيئن ادا ٿيو', array_map(fn($k) => "$k · {$METHODS[$k]}", array_combine(array_keys($METHODS), array_keys($METHODS))), $e['method'] ?? 'Cash', '', 'col-md-3', null);
if ($instOn) f_select('institute_id', 'Institute · اداري', array_column(institutes(), 'name', 'id'), $e['institute_id'] ?? '', '', 'col-md-3', 'Main institute'); ?>
<div class="<?= $instOn ? 'col-md-3' : 'col-md-6' ?>"><label class="form-label">Remarks · ريمارڪس</label><input name="remarks" dir="auto" class="form-control" value="<?= e($e['remarks'] ?? '') ?>"></div>
<div class="col-12"><button class="btn btn-navy"><?= $e ? 'Update · تبديل ڪريو' : 'Save · محفوظ ڪريو' ?></button> <?php if ($e): ?><a class="btn btn-light" href="expenses.php">Cancel</a><?php endif; ?> <small class="text-muted ms-2">Sindhi likhne ke liye apne phone / PC ka Sindhi keyboard use karein.</small></div>
</form></div></div>

<div class="card mb-3"><div class="card-body"><form class="row g-2 align-items-end">
<?php f_input('from', 'From · کان', $from, 'date', '', 'col-md-2'); f_input('to', 'To · تائين', $to, 'date', '', 'col-md-2');
f_select('cat', 'Category', array_combine(array_keys($CATS), array_keys($CATS)), $fCat, '', 'col-md-2', 'All');
f_select('by', 'Paid by', array_combine($payers, $payers), $fBy, '', 'col-md-2', 'All');
if ($instOn) f_select('inst', 'Institute', ['main' => 'Main institute'] + array_column(institutes(), 'name', 'id'), $fInst, '', 'col-md-2', 'All');
f_input('q', 'Search', $fQ, 'text', 'dir="auto"', 'col-md-2'); ?>
<div class="col-auto"><button class="btn btn-navy">Show</button> <a class="btn btn-light" href="expenses.php">This month</a> <a class="btn btn-success" href="?<?= e(http_build_query($keep + ['export' => 'xlsx'])) ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a> <a class="btn btn-outline-success" href="?<?= e(http_build_query($keep + ['export' => 'csv'])) ?>"><i class="bi bi-filetype-csv"></i> CSV</a></div></form></div></div>

<div class="row g-3 mb-3">
 <div class="col-lg-6"><div class="card h-100"><div class="card-header">By category · قسم موجب</div><div class="list-group list-group-flush"><?php foreach ($byCat as $c => $v): ?><div class="list-group-item d-flex"><span><?= e($catLabel($c)) ?></span><b class="ms-auto"><?= money($v) ?></b></div><?php endforeach; if (!$byCat) echo "<div class='p-3 text-muted'>—</div>"; ?></div></div></div>
 <div class="col-lg-6"><div class="card h-100"><div class="card-header">Who paid · ڪنھن ڪيترو ادا ڪيو</div><div class="list-group list-group-flush"><?php foreach ($byWho as $c => $v): ?><div class="list-group-item d-flex"><span dir="auto"><?= e($c) ?></span><b class="ms-auto"><?= money($v) ?></b></div><?php endforeach; if (!$byWho) echo "<div class='p-3 text-muted'>—</div>"; ?></div></div></div>
</div>

<div class="card"><div class="card-header">Expenses · خرچ (<?= count($rows) ?>) <span class="ms-auto float-end fw-bold">Total: <?= cur() ?> <?= money($total) ?></span></div><div class="card-body">
<?php table_open(['Date', 'Category', 'Details', 'Paid by', 'Method', 'Amount', 'Added by', ''], ''); foreach ($rows as $r): ?>
<tr><td><?= dfmt($r['spent_on']) ?></td><td><?= e($catLabel($r['category'])) ?><?php if (!empty($r['institute_id'])): ?><br><span class="badge bg-warning text-dark"><?= e(inst_name((int)$r['institute_id'])) ?></span><?php endif; ?></td>
<td><?= e($r['title']) ?><?php if ($r['title_sd'] && $r['title_sd'] !== $r['title']): ?><br><span class="sd" dir="rtl" lang="sd"><?= e($r['title_sd']) ?></span><?php endif; ?><?php if ($r['remarks']): ?><br><small class="text-muted" dir="auto"><?= e($r['remarks']) ?></small><?php endif; ?></td>
<td dir="auto"><b><?= e($r['paid_by']) ?></b></td><td><?= e($r['method']) ?></td><td class="fw-bold text-danger"><?= money($r['amount']) ?></td><td><small class="text-muted"><?= e($r['added_by']) ?></small></td>
<td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="?edit=<?= $r['id'] ?>">Edit</a><?php if (is_admin()): ?> <form method="post" class="d-inline" data-confirm="Delete this expense?"><?= csrf() ?><input type="hidden" name="do" value="del"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-outline-danger">✕</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$rows) echo "<tr><td colspan=8 class='text-muted'>No expenses in this period.</td></tr>"; table_close(); ?></div></div>
<?php endif; page_end();