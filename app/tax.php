<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('tax.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do') === 'file') {
    $pr = post('period'); $amt = (float)qv("SELECT COALESCE(SUM(tax_amount),0) FROM payments WHERE voided=0 AND DATE_FORMAT(paid_on,'%Y-%m')=?", [$pr]);
    ex("INSERT INTO tax_filings (period,tax_amount,reference,deposited_on,note) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE tax_amount=VALUES(tax_amount),reference=VALUES(reference),deposited_on=VALUES(deposited_on),note=VALUES(note)", [$pr, $amt, nul(post('reference')), nul(post('deposited_on')), nul(post('note'))]);
    audit('tax_deposit', $pr); flash('success', 'Marked as deposited for ' . e($pr)); redirect('app/tax.php?year=' . substr($pr, 0, 4));
}
$year = (int)($_GET['year'] ?? date('Y')); $mode = S('tax_mode', 'none'); $rate = (float)S('tax_rate', 0);
$months = [];
for ($m = 1; $m <= 12; $m++) $months[sprintf('%04d-%02d', $year, $m)] = ['gross' => 0.0, 'tax' => 0.0, 'n' => 0];
foreach (qa("SELECT DATE_FORMAT(paid_on,'%Y-%m') ym, SUM(amount) g, SUM(tax_amount) t, COUNT(*) n FROM payments WHERE voided=0 AND YEAR(paid_on)=? GROUP BY ym", [$year]) as $x) $months[$x['ym']] = ['gross' => (float)$x['g'], 'tax' => (float)$x['t'], 'n' => (int)$x['n']];
$filed = []; foreach (qa("SELECT * FROM tax_filings WHERE period LIKE ?", [$year . '-%']) as $f) $filed[$f['period']] = $f;
$detail = $_GET['month'] ?? '';
if (($exp = $_GET['export'] ?? '') && can('reports.export')) {
    require_once __DIR__ . '/../inc/pdf.php';
    if ($detail) {
        $heads = ['Receipt', 'Date', 'Student', 'Gross received', S('tax_name', 'Tax'), 'Net of tax']; $rows = [];
        foreach (qa("SELECT p.receipt_no, p.paid_on, s.name, p.amount, p.tax_amount FROM payments p JOIN students s ON s.id=p.student_id WHERE p.voided=0 AND DATE_FORMAT(p.paid_on,'%Y-%m')=? ORDER BY p.paid_on,p.id", [$detail]) as $x) $rows[] = [$x['receipt_no'], $x['paid_on'], $x['name'], (float)$x['amount'], (float)$x['tax_amount'], (float)$x['amount'] - (float)$x['tax_amount']];
        $tot = ['TOTAL', '', '', array_sum(array_column($rows, 3)), array_sum(array_column($rows, 4)), array_sum(array_column($rows, 5))]; $title = 'Tax detail ' . $detail; $file = "tax-$detail";
    } else {
        $heads = ['Month', 'Receipts', 'Gross fees received', S('tax_name', 'Tax') . ' payable', 'Status', 'Challan / CPR', 'Deposited on']; $rows = [];
        foreach ($months as $ym => $x) $rows[] = [$ym, $x['n'], $x['gross'], $x['tax'], isset($filed[$ym]) ? 'Deposited' : ($x['tax'] > 0 ? 'Pending' : '-'), $filed[$ym]['reference'] ?? '', $filed[$ym]['deposited_on'] ?? ''];
        $tot = ['TOTAL', array_sum(array_column($rows, 1)), array_sum(array_column($rows, 2)), array_sum(array_column($rows, 3)), '', '', '']; $title = "Tax summary $year"; $file = "tax-$year";
    }
    audit('tax_export', $file);
    if ($exp === 'csv') csv_out($file . '.csv', $heads, $rows, $tot);
    $fmt = fn($row) => array_map(fn($v) => is_float($v) ? money($v) : $v, $row);
    table_pdf($title . (S('ntn') ? ' — NTN ' . S('ntn') : ''), $heads, array_map($fmt, $rows), 'Tax mode: ' . $mode . ' @ ' . $rate . '%', $fmt($tot), 'D', $file . '.pdf'); exit;
}
page_start('FBR Tax');
$modeTxt = ['none' => 'No tax configured', 'income' => "{$rate}% of fees collected (liability)", 'inclusive' => "{$rate}% included in the fee"][$mode]; ?>
<?php if ($mode === 'none'): ?><div class="alert alert-warning">Tax is not enabled. Choose mode and rate in <a href="settings.php">Settings → Tax</a>. Only payments received <b>after</b> enabling carry tax figures.</div><?php endif; ?>
<div class="card mb-3"><div class="card-body d-flex flex-wrap gap-3 align-items-center"><form class="d-flex gap-2"><select name="year" class="form-select" onchange="this.form.submit()"><?php for ($y = date('Y'); $y >= date('Y') - 5; $y--) echo "<option" . ($y == $year ? ' selected' : '') . ">$y</option>"; ?></select></form>
<div><b><?= e(S('tax_name')) ?></b> — <?= e($modeTxt) ?><?= S('ntn') ? ' · NTN ' . e(S('ntn')) : '' ?></div>
<?php if (can('reports.export')): ?><div class="ms-auto"><a class="btn btn-outline-success" href="?year=<?= $year ?>&export=csv">CSV</a> <a class="btn btn-outline-danger" href="?year=<?= $year ?>&export=pdf">PDF</a></div><?php endif; ?></div></div>
<div class="card"><div class="card-body"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Month</th><th>Receipts</th><th class="text-end">Fees received</th><th class="text-end">Tax payable</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($months as $ym => $x): $f = $filed[$ym] ?? null; ?><tr><td><b><?= date('F Y', strtotime($ym . '-01')) ?></b></td><td><?= $x['n'] ?></td><td class="text-end"><?= money($x['gross']) ?></td><td class="text-end fw-bold"><?= money($x['tax']) ?></td>
<td><?= $f ? '<span class="badge bg-success">Deposited</span> <small>' . e($f['reference']) . ' ' . dfmt($f['deposited_on']) . '</small>' : ($x['tax'] > 0 ? '<span class="badge bg-warning text-dark">Pending</span>' : '<span class="text-muted">—</span>') ?></td>
<td class="text-nowrap"><?php if ($x['n']): ?><a class="btn btn-sm btn-outline-primary" href="?year=<?= $year ?>&month=<?= $ym ?>">Detail</a><?php endif; if ($x['tax'] > 0): ?> <button class="btn btn-sm btn-teal" data-bs-toggle="collapse" data-bs-target="#f<?= str_replace('-', '', $ym) ?>">Mark deposited</button><?php endif; ?></td></tr>
<?php if ($x['tax'] > 0): ?><tr class="collapse" id="f<?= str_replace('-', '', $ym) ?>"><td colspan="6" class="bg-light"><form method="post" class="row g-2"><?= csrf() ?><input type="hidden" name="do" value="file"><input type="hidden" name="period" value="<?= $ym ?>">
<?php f_input('reference', 'Challan / CPR no.', $f['reference'] ?? '', 'text', '', 'col-md-4'); f_input('deposited_on', 'Deposit date', $f['deposited_on'] ?? date('Y-m-d'), 'date', '', 'col-md-3'); f_input('note', 'Note', $f['note'] ?? '', 'text', '', 'col-md-3'); ?><div class="col-md-2 d-flex align-items-end"><button class="btn btn-navy w-100">Save</button></div></form></td></tr><?php endif; endforeach; ?></tbody></table></div></div></div>
<?php if ($detail && isset($months[$detail])): $dr = qa("SELECT p.id,p.receipt_no,p.paid_on,s.name,p.amount,p.tax_amount FROM payments p JOIN students s ON s.id=p.student_id WHERE p.voided=0 AND DATE_FORMAT(p.paid_on,'%Y-%m')=? ORDER BY p.paid_on,p.id", [$detail]); ?>
<div class="card mt-3"><div class="card-header d-flex">Detail — <?= date('F Y', strtotime($detail . '-01')) ?><?php if (can('reports.export')): ?><span class="ms-auto"><a class="btn btn-sm btn-outline-success" href="?year=<?= $year ?>&month=<?= $detail ?>&export=csv">CSV</a> <a class="btn btn-sm btn-outline-danger" href="?year=<?= $year ?>&month=<?= $detail ?>&export=pdf">PDF</a></span><?php endif; ?></div><div class="card-body"><?php table_open(['Receipt', 'Date', 'Student', 'Received', 'Tax']); foreach ($dr as $x): ?><tr><td><a href="receipt.php?id=<?= $x['id'] ?>"><?= e($x['receipt_no']) ?></a></td><td><?= dfmt($x['paid_on']) ?></td><td><?= e($x['name']) ?></td><td><?= money($x['amount']) ?></td><td><?= money($x['tax_amount']) ?></td></tr><?php endforeach; table_close(); ?></div></div><?php endif; ?>
<?php page_end();
