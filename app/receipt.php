<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need_login(); $id = (int)($_GET['id'] ?? 0); $r = payment_full($id);
if (!$r || !can_see_payment($r)) { http_response_code(404); page_start('Receipt'); echo "<div class='alert alert-danger'>Receipt not found.</div>"; page_end(); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do') === 'email' && can('fees.collect', 'students.view')) {
    $ok = email_receipt($id); flash($ok ? 'success' : 'danger', $ok ? 'Receipt emailed.' : 'Could not email: ' . e(($r['student_email'] ?? '') ? ($GLOBALS['MAIL_LAST_ERROR'] ?: 'unknown error') : 'this student has no email address. Add it in Edit student.')); redirect('app/receipt.php?id=' . $id);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do') === 'void' && can('fees.void')) {
    if (post('reason') === '') flash('danger', 'Give a reason to void.'); else { void_payment($id, post('reason')); audit('payment_void', $r['receipt_no'] . ': ' . post('reason')); flash('warning', 'Payment voided and installments restored.'); }
    redirect('app/receipt.php?id=' . $id);
}
require_once __DIR__ . '/../inc/pdf.php'; $d = receipt_data($id);
function receipt_html(array $r, string $copy, bool $simple = false): string {
    $c = cur(); $logo = logo_url();
    $info = [['Receipt No', $r['receipt_no']], ['Date', dfmt($r['paid_on'], 'd M Y')], ['Student ID', $r['student_no']], ['Course', $r['course_name']],
             ['Student Name', $r['student_name']], ['Batch / Shift', trim(($r['batch_name'] ?: '-') . ($r['shift_name'] ? ' / ' . $r['shift_name'] : ''))],
             ["Father's Name", $r['father_name'] ?: '-'], ['Payment Mode', $r['method'] . ($r['reference'] ? ' (' . $r['reference'] . ')' : '')]];
    if ($simple) { $lines = [['Fee received' . ($r['for'] ? ' <small>(' . e($r['for']) . ')</small>' : ''), (float)$r['amount'], '']]; if ($r['remarks']) $lines[] = ['Remarks: ' . e($r['remarks']), null, '']; $lines[] = ['Total received', (float)$r['amount'], 'this']; }
    else {
    $lines = [['Total course fee', $r['fee_total'], '']];
    if ($r['fee_discount'] > 0) $lines[] = ['Discount / scholarship', -$r['fee_discount'], ''];
    $lines[] = ['Net payable fee', $r['fee_net'], '']; $lines[] = ['Paid before this receipt', $r['paid_before'], ''];
    $lines[] = ['This payment' . ($r['for'] ? ' <small>(' . e($r['for']) . ')</small>' : ''), (float)$r['amount'], 'this'];
    $lines[] = ['Remaining balance', $r['balance'], $r['balance'] > 0 ? 'due' : 'clear']; }
    ob_start(); ?>
<div class="rcpt<?= $r['voided'] ? ' void' : '' ?>">
  <div class="rc-top"></div>
  <div class="rc-head"><div class="rc-logo"><?php if ($logo): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?></div>
    <div class="rc-inst"><h2><?= e(S('site_name')) ?></h2><div><?= e(S('address')) ?></div><div><?= e(trim(implode('   ', array_filter([S('phone') ? 'Ph: ' . S('phone') : '', S('email')])))) ?></div><?php if (S('ntn')): ?><div>NTN: <?= e(S('ntn')) ?></div><?php endif; ?></div>
    <div class="rc-copy"><span><?= e($copy) ?></span></div></div>
  <div class="rc-title"><span>FEE RECEIPT</span></div>
  <?php if ($r['voided']): ?><div class="rc-voidtxt">VOID — <?= e($r['void_reason']) ?></div><?php endif; ?>
  <div class="rc-info"><?php foreach ($info as [$k, $v]): ?><div><span><?= e($k) ?></span><b><?= e($v) ?></b></div><?php endforeach; ?></div>
  <div class="rc-mid"><table class="rc-fee"><thead><tr><th>Fee Detail</th><th>Amount (<?= e($c) ?>)</th></tr></thead><tbody>
    <?php foreach ($lines as [$k, $v, $cls]): ?><tr class="<?= $cls ?>"><td><?= $k ?></td><td><?= $v === null ? '' : ($v < 0 ? '- ' : '') . money(abs($v)) ?></td></tr><?php endforeach; ?></tbody></table>
    <div class="rc-amt"><small>AMOUNT RECEIVED</small><b><?= e($c) . ' ' . money($r['amount']) ?></b><small><?= $simple ? 'With thanks' : ($r['balance'] > 0 ? 'Next due: ' . e(dfmt($r['next_due'])) : 'FEE FULLY PAID') ?></small></div></div>
  <div class="rc-words">In words: Rupees <?= e(amount_words((float)$r['amount'])) ?> Only<?php if ($r['tax_amount'] > 0 && S('tax_mode') === 'inclusive'): ?><span>Incl. <?= e(S('tax_name')) ?> <?= (float)$r['tax_rate'] ?>%: <?= money($r['tax_amount']) ?></span><?php endif; ?></div>
  <div class="rc-sign"><div>Received by: <b><?= e($r['collector'] ?: '-') ?></b></div><div class="ln">Office stamp</div><div class="ln">Authorized signature</div></div>
  <div class="rc-note"><?= e(S('receipt_footer', 'This is a computer generated receipt. Fees once paid are non-refundable.')) ?></div>
  <?= powered_by_html() ?>
</div>
<?php return ob_get_clean();
}
$simple = ($_GET['type'] ?? '') === 'simple'; $one = ($_GET['copies'] ?? '') === '1';
$q = fn(array $o) => 'receipt.php?' . http_build_query(array_merge(['id' => $id, 'type' => $simple ? 'simple' : 'full', 'copies' => $one ? '1' : '2'], $o));
$pq = 'receipt_pdf.php?id=' . $id . '&type=' . ($simple ? 'simple' : 'full') . '&copies=' . ($one ? '1' : '2');
// ── Light print page: no sidebar / CDN scripts (opens instantly), nothing is clipped, A4 with safe margins ──
if (!empty($_GET['print'])) { brand_student((int)$d['student_id']); ?><!doctype html><html><head><meta charset="utf-8"><title>Receipt <?= e($r['receipt_no']) ?></title><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/app.css">
<style>
*,*::before,*::after{box-sizing:border-box}
body{margin:0;background:#e9edf2;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;font-size:14px;line-height:1.4;color:#222}
h2{margin:0}table{border-collapse:collapse}
.pbar{display:flex;gap:10px;align-items:center;justify-content:center;padding:12px;background:#fff;border-bottom:1px solid #d5dce4;position:sticky;top:0;z-index:5}
.pbar button{border:0;border-radius:6px;padding:8px 18px;font-weight:600;cursor:pointer;background:#0d7377;color:#fff}.pbar button.g{background:#e5e9ee;color:#333}.pbar span{color:#667;font-size:13px}
#fit{width:194mm;margin:14px auto}.rcpt{margin:0 0 4mm}.rc-cut{text-align:center;color:#999;font-size:11px;overflow:hidden;white-space:nowrap;margin:0 0 4mm}
@page{size:A4 portrait;margin:8mm}
@media print{
  body{background:#fff}.pbar{display:none!important}#fit{width:auto;margin:0}
  .rcpt-sheet{page:auto!important;width:auto!important;height:auto!important;overflow:visible!important}
  .rcpt{width:auto!important;height:auto!important;max-width:none!important;min-height:0!important;margin:0 0 3mm!important;box-shadow:none!important;border-radius:0!important;break-inside:avoid;page-break-inside:avoid}
  .rc-cut{height:auto!important;margin:0 0 3mm;page-break-inside:avoid;break-inside:avoid}
  .rcpt-sheet.two{zoom:.84}   /* two copies always fit on one A4 */
  .print-only{display:block}
}
</style></head><body>
<div class="pbar"><button onclick="print()">🖨 Print</button><button class="g" onclick="window.close()">Close</button><span>Paper: A4 · Margins: Default / None · Scale: 100%</span></div>
<div id="fit"><div class="rcpt-sheet<?= $one ? '' : ' two' ?>"><?= receipt_html($d, 'Student Copy', $simple) ?><?php if (!$one): ?><div class="rc-cut">✂ - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - -</div><?= receipt_html($d, 'Office Copy', $simple) ?><?php endif; ?></div></div>
<script>window.addEventListener('load',function(){setTimeout(function(){print()},300)});</script></body></html><?php exit; }
page_start('Receipt ' . $r['receipt_no']); ?>
<div class="no-print card mb-3"><div class="card-body d-flex flex-wrap gap-3 align-items-center">
  <div><div class="small text-muted mb-1">Receipt type</div><div class="btn-group"><a class="btn btn-sm <?= !$simple ? 'btn-navy' : 'btn-outline-secondary' ?>" href="<?= e($q(['type' => 'full'])) ?>">Full (fee summary)</a><a class="btn btn-sm <?= $simple ? 'btn-navy' : 'btn-outline-secondary' ?>" href="<?= e($q(['type' => 'simple'])) ?>">Simple (this payment only)</a></div></div>
  <div><div class="small text-muted mb-1">Copies</div><div class="btn-group"><a class="btn btn-sm <?= $one ? 'btn-navy' : 'btn-outline-secondary' ?>" href="<?= e($q(['copies' => '1'])) ?>">Student copy only</a><a class="btn btn-sm <?= !$one ? 'btn-navy' : 'btn-outline-secondary' ?>" href="<?= e($q(['copies' => '2'])) ?>">Student + Office (A4)</a></div></div>
  <div class="ms-auto d-flex flex-wrap gap-2 align-items-end"><a class="btn btn-teal" target="_blank" href="<?= e($q(['print' => 1])) ?>"><i class="bi bi-printer"></i> Print</a><a class="btn btn-navy" target="_blank" href="<?= e($pq) ?>"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
  <?php if (can('fees.collect', 'students.view')): ?><form method="post"><?= csrf() ?><input type="hidden" name="do" value="email"><button class="btn btn-outline-primary"><i class="bi bi-envelope"></i> Email</button></form><?php endif; ?>
  <?php if (!$r['voided'] && ($wa = App\Services\WhatsApp::link($r['phone'], App\Services\WhatsApp::receiptText($r, (float)($d['balance'] ?? 0))))): ?><a class="btn btn-success" target="_blank" rel="noopener" href="<?= e($wa) ?>"><i class="bi bi-whatsapp"></i> WhatsApp</a><?php endif; ?>
  <?php if (can('fees.collect')): ?><a class="btn btn-outline-secondary" href="collect.php">+ New payment</a><?php endif; ?></div></div></div>
<?php brand_student((int)$d['student_id']); ?><div class="rcpt-sheet<?= $one ? ' one' : '' ?>"><?= receipt_html($d, 'Student Copy', $simple) ?><?php if (!$one): ?><div class="rc-cut print-only">✂ - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - -</div><div class="print-only"><?= receipt_html($d, 'Office Copy', $simple) ?></div><?php endif; ?></div>
<?php if (can('fees.void') && !$r['voided']): ?><form method="post" class="no-print mt-3 d-flex gap-2" style="max-width:520px;margin:auto" data-confirm="Void this payment? Installments will be restored."><?= csrf() ?><input type="hidden" name="do" value="void"><input name="reason" class="form-control" placeholder="Reason to void (wrong amount / duplicate…)"><button class="btn btn-outline-danger">Void</button></form><?php endif; ?>
<?php page_end();
