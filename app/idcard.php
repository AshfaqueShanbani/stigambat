<?php
// PDF endpoint: ?id=<student id> (single)  |  ?batch=<id> or ?ids=1,2,3 (bulk, staff only)
require_once __DIR__ . '/../inc/bootstrap.php';
need_login(); require_once __DIR__ . '/../inc/pdf.php';
$layout = ($_GET['layout'] ?? '') === 'card' ? 'card' : 'a4';
$base = "SELECT s.*, c.name course_name, b.name batch_name FROM students s JOIN courses c ON c.id=s.course_id LEFT JOIN batches b ON b.id=s.batch_id ";
function id_card_allowed(array $s): ?string {   // returns error text or null
    if ($s['status'] !== 'active') return 'ID card is available only for active students.';
    if (S('id_need_payment', '1') === '1' && !qv("SELECT 1 FROM payments WHERE student_id=? AND voided=0", [(int)$s['id']]) && !can('idcards.manage')) return 'ID card becomes available after your first fee payment.';
    return null;
}
if (isset($_GET['id'])) {
    $s = q1($base . "WHERE s.id=?", [(int)$_GET['id']]); if (!$s) die('Not found');
    $own = my_student(); if (!can('idcards.manage') && !($own && $own['id'] == $s['id'])) { http_response_code(403); die('Not allowed'); }
    if ($err = id_card_allowed($s)) die($err);
    idcard_pdf([$s], 'I', 'id-' . $s['student_no'] . '.pdf', $layout); exit;
}
need('idcards.manage');
if (!empty($_GET['batch'])) $list = qa($base . "WHERE s.batch_id=? AND s.status='active' ORDER BY s.name", [(int)$_GET['batch']]);
else { $ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? ''))); $list = $ids ? qa($base . "WHERE s.id IN (" . implode(',', $ids) . ") AND s.status='active' ORDER BY s.name") : []; }
if (!$list) die('No students selected.');
audit('idcards_bulk', count($list) . ' cards'); idcard_pdf($list, 'I', 'id-cards.pdf', $layout); exit;
