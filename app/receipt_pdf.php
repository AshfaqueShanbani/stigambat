<?php
// ?id=<payment id>  -> A4 with Student copy + Office copy
require_once __DIR__ . '/../inc/bootstrap.php';
need_login(); require_once __DIR__ . '/../inc/pdf.php';
$r = payment_full((int)($_GET['id'] ?? 0)); if (!$r || !can_see_payment($r)) { http_response_code(404); die('Not found'); }
// &copies=1 -> only Student copy, &type=simple -> only this payment (no fee summary). Students always get a single copy.
$copies = (($_GET['copies'] ?? '') === '1' || ($_GET['size'] ?? '') === 'a5' || !can('fees.collect', 'reports.view', 'students.view')) ? 'single' : 'a4';
receipt_pdf((int)$r['id'], 'I', $copies, ($_GET['type'] ?? '') === 'simple'); exit;
