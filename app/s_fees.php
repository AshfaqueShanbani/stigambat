<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('student.portal'); $s = my_student(); if (!$s) redirect('app/student.php');
$f = fin((int)$s['id']); $inst = qa("SELECT * FROM fee_installments WHERE student_id=? ORDER BY due_date,seq", [(int)$s['id']]); $pays = qa("SELECT * FROM payments WHERE student_id=? AND voided=0 ORDER BY id DESC", [(int)$s['id']]);
page_start('My Fees'); ?>
<div class="row g-3 mb-3"><?php foreach ([['Total fee', $f['fee']], ['Paid', $f['paid']], ['Remaining', $f['remaining']]] as [$l, $v]): ?><div class="col-4"><div class="stat"><div><div class="v"><?= money($v) ?></div><div class="l"><?= $l ?> (<?= cur() ?>)</div></div></div></div><?php endforeach; ?></div>
<div class="row g-3"><div class="col-lg-6"><div class="card"><div class="card-header">Installments</div><div class="card-body"><?php table_open(['#', 'Due date', 'Amount', 'Paid', 'Status'], ''); foreach ($inst as $i): ?><tr><td><?= $i['seq'] ?></td><td><?= dfmt($i['due_date']) ?></td><td><?= money($i['amount']) ?></td><td><?= money($i['paid']) ?></td><td><?= badge_status($i['status'] !== 'paid' && $i['due_date'] < date('Y-m-d') ? 'overdue' : $i['status']) ?></td></tr><?php endforeach; table_close(); ?></div></div></div>
<div class="col-lg-6"><div class="card"><div class="card-header">My receipts</div><div class="card-body"><?php table_open(['Receipt', 'Date', 'Amount', ''], ''); foreach ($pays as $p): ?><tr><td><?= e($p['receipt_no']) ?></td><td><?= dfmt($p['paid_on']) ?></td><td><?= money($p['amount']) ?></td><td><a class="btn btn-sm btn-outline-primary" target="_blank" href="receipt_pdf.php?id=<?= $p['id'] ?>&copies=1">PDF</a></td></tr><?php endforeach; table_close(); ?></div></div></div></div>
<?php page_end();
