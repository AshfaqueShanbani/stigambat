<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('student.portal'); $s = my_student(); page_start('My ID Card');
if (!$s) { echo "<div class='alert alert-warning'>No student record.</div>"; page_end(); exit; }
$s = q1("SELECT s.*, c.name course_name, b.name batch_name FROM students s JOIN courses c ON c.id=s.course_id LEFT JOIN batches b ON b.id=s.batch_id WHERE s.id=?", [(int)$s['id']]);
$paid = (bool)qv("SELECT 1 FROM payments WHERE student_id=? AND voided=0", [(int)$s['id']]);
if ($s['status'] !== 'active') echo "<div class='alert alert-warning'>ID card is available for active students only.</div>";
elseif (S('id_need_payment', '1') === '1' && !$paid) echo "<div class='alert alert-info'>Your ID card will be available after your first fee payment.</div>";
else { require_once __DIR__ . '/../inc/pdf.php'; echo idcard_html($s); echo "<p class='mt-3'><a class='btn btn-navy' target='_blank' href='idcard.php?id=" . (int)$s['id'] . "'><i class='bi bi-download'></i> Download / print PDF</a></p><div class='small text-muted'>Print at 100% / Actual size so the card comes out at the real card size.</div>"; if (!$s['photo']) echo "<div class='alert alert-warning'>No photo yet. Upload one in <a href='profile.php'>My Profile</a> so it appears on your card.</div>"; }
page_end();
