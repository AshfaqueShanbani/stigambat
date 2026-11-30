<?php
// Student admission form — print view (A4) and PDF (&pdf=1). Staff only.
require_once __DIR__ . '/../inc/bootstrap.php';
need('students.view'); ensure_student_columns();
$id = (int)($_GET['id'] ?? 0);
$s = q1("SELECT s.*, c.name course_name, c.duration, b.name batch_name, sh.name shift_name, u.username FROM students s JOIN courses c ON c.id=s.course_id LEFT JOIN batches b ON b.id=s.batch_id LEFT JOIN shifts sh ON sh.id=s.shift_id LEFT JOIN users u ON u.id=s.user_id WHERE s.id=?", [$id]);
if (!$s) { http_response_code(404); die('Student not found'); }
if (!empty($_GET['pdf'])) { require_once __DIR__ . '/../inc/pdf.php'; admission_pdf($s, 'I'); exit; }
brand_course((int)$s['course_id']);
$f = fin($id); $inst = qa("SELECT * FROM fee_installments WHERE student_id=? ORDER BY due_date, seq", [$id]); $edu = edu_rows($s['education'] ?? null);
$logo = logo_url(); $photo = $s['photo'] ? img($s['photo']) : '';
$personal = [['Student name', $s['name']], ["Father's name", $s['father_name']], ['CNIC / B-Form', $s['cnic']], ['Gender', $s['gender']], ['Date of birth', $s['dob'] ? dfmt($s['dob']) : ''], ['Phone', $s['phone']], ['Email', $s['email']], ['Address', $s['address']]];
$course = [['Course', $s['course_name']], ['Duration', $s['duration']], ['Batch', $s['batch_name']], ['Shift', $s['shift_name']], ['Admission date', dfmt($s['admission_date'])], ['Status', ucfirst($s['status'])], ['ID card valid upto', $s['valid_upto'] ? dfmt($s['valid_upto'], 'M Y') : ''], ['Portal username', $s['username']]];
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Admission Form — <?= e($s['name']) ?> (<?= e($s['student_no']) ?>)</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
<style>
:root{--navy:#1b3a5c;--teal:#0d7377;--gold:#f4a825}
*{box-sizing:border-box}body{margin:0;background:#e9eef3;font-family:'Segoe UI',Arial,sans-serif;color:#1f2d3d;font-size:12.5px}
.bar{position:sticky;top:0;background:var(--navy);padding:10px;display:flex;gap:8px;justify-content:center;z-index:5}
.bar a,.bar button{background:#fff;color:var(--navy);border:0;border-radius:6px;padding:8px 14px;font-weight:600;font-size:14px;cursor:pointer;text-decoration:none}.bar .p{background:var(--gold)}
.page{width:210mm;min-height:297mm;margin:16px auto;background:#fff;box-shadow:0 4px 24px rgba(0,0,0,.15);display:flex;flex-direction:column;position:relative}
.top{height:6px;background:linear-gradient(90deg,var(--navy),var(--teal))}
.head{display:flex;align-items:center;gap:14px;padding:14px 22px 10px;border-bottom:2px solid var(--navy)}
.head .lg{width:78px;text-align:center}.head .lg img{max-width:78px;max-height:72px;object-fit:contain}
.head .in{flex:1;text-align:center}.head h1{margin:0;font-size:22px;color:var(--navy);font-weight:800}.head .sub{color:#555;font-size:11.5px;line-height:1.5}
.head .no{width:78px}
.title{display:flex;align-items:center;justify-content:space-between;padding:12px 22px 4px}
.title h2{margin:0;background:var(--navy);color:#fff;font-size:14px;letter-spacing:.12em;padding:6px 18px;border-radius:6px}
.title .meta{text-align:right;font-size:12px}.title .meta b{color:var(--navy);font-size:14px}
.body{padding:6px 22px 10px;flex:1}
.row1{display:flex;gap:16px}.row1 .l{flex:1}
.photo{width:34mm;height:43mm;border:2px solid var(--navy);display:flex;align-items:center;justify-content:center;color:#9fb0c2;background:#f2f5f8;flex:none;margin-top:8px}.photo img{width:100%;height:100%;object-fit:cover}
h3{font-size:12px;color:#fff;background:var(--teal);margin:12px 0 0;padding:5px 10px;border-radius:4px 4px 0 0;letter-spacing:.06em;text-transform:uppercase}
table{width:100%;border-collapse:collapse}td,th{border:1px solid #d9e1e8;padding:5px 8px;vertical-align:top}
.kv td:nth-child(odd){width:24%;background:#f5f8fa;color:#5b6b7b;font-size:11.5px}.kv td:nth-child(even){font-weight:600}
.grid th{background:#eef3f7;color:var(--navy);font-size:11px;text-align:left}.grid td.r,.grid th.r{text-align:right}
.tot{display:flex;gap:10px;margin-top:8px}.tot div{flex:1;border:1px solid #d9e1e8;border-radius:6px;padding:6px 10px}.tot span{display:block;font-size:10.5px;color:#6b7b8c}.tot b{font-size:15px;color:var(--navy)}.tot .due b{color:#c0392b}
.decl{margin-top:12px;font-size:11.5px;color:#444;border:1px dashed #c8d2dc;padding:8px 10px;border-radius:6px}
.sign{display:flex;justify-content:space-between;gap:20px;margin-top:34px}.sign div{flex:1;border-top:1px solid #555;text-align:center;padding-top:3px;font-size:11px;color:#555}
.empty{color:#aaa;font-style:italic;font-weight:400}
.powered{background:var(--navy);color:#fff;text-align:center;font-size:11px;padding:6px}.powered b{color:var(--gold)}
@media print{@page{size:A4;margin:0}body{background:#fff}.bar{display:none}.page{margin:0;box-shadow:none;width:210mm;height:296mm;min-height:0;overflow:hidden}*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
@media screen and (max-width:820px){.page{width:100%;min-height:0}.row1{flex-direction:column-reverse}}
</style></head><body>
<div class="bar"><button class="p" onclick="print()"><i class="bi bi-printer"></i> Print</button><a href="?id=<?= $id ?>&pdf=1"><i class="bi bi-file-earmark-pdf"></i> Download PDF</a><a href="student_view.php?id=<?= $id ?>"><i class="bi bi-arrow-left"></i> Back</a></div>
<div class="page"><div class="top"></div>
<div class="head"><div class="lg"><?php if ($logo): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?></div><div class="in"><h1><?= e(S('site_name')) ?></h1><div class="sub"><?= e(S('address')) ?><br><?= e(trim(implode('   ', array_filter([S('phone') ? 'Ph: ' . S('phone') : '', S('email'), S('site_url') ? preg_replace('#^https?://|/$#', '', S('site_url')) : ''])))) ?></div></div><div class="no"></div></div>
<div class="title"><h2>STUDENT ADMISSION FORM</h2><div class="meta">Student ID<br><b><?= e($s['student_no']) ?></b></div></div>
<div class="body">
<div class="row1"><div class="l"><h3>Personal information</h3><table class="kv"><?php foreach (array_chunk($personal, 2) as $pair): ?><tr><?php foreach ($pair as [$k, $v]): ?><td><?= e($k) ?></td><td><?= $v !== null && $v !== '' ? e($v) : '<span class="empty">—</span>' ?></td><?php endforeach; ?></tr><?php endforeach; ?></table></div>
<div class="photo"><?php if ($photo): ?><img src="<?= e($photo) ?>" alt=""><?php else: ?>Paste photo<?php endif; ?></div></div>
<h3>Course information</h3><table class="kv"><?php foreach (array_chunk($course, 2) as $pair): ?><tr><?php foreach ($pair as [$k, $v]): ?><td><?= e($k) ?></td><td><?= $v !== null && $v !== '' ? e($v) : '<span class="empty">—</span>' ?></td><?php endforeach; ?></tr><?php endforeach; ?></table>
<h3>Education</h3><table class="grid"><tr><th>Exam</th><th>Board / University</th><th>Group</th><th>Year</th><th>Roll no</th><th class="r">Marks</th><th class="r">%</th><th>Grade</th></tr>
<?php if ($edu): foreach ($edu as $r): ?><tr><td><b><?= e($r['level']) ?></b></td><td><?= e($r['board']) ?></td><td><?= e($r['subject']) ?></td><td><?= e($r['year']) ?></td><td><?= e($r['roll']) ?></td><td class="r"><?= e($r['obtained']) ?><?= $r['total'] !== '' ? ' / ' . e($r['total']) : '' ?></td><td class="r"><?= $r['percent'] !== null ? $r['percent'] . '%' : '' ?></td><td><?= e($r['grade']) ?></td></tr><?php endforeach;
else: foreach (['Matric / SSC', 'Intermediate / HSSC'] as $l): ?><tr><td><b><?= $l ?></b></td><td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td></tr><?php endforeach; endif; ?></table>
<h3>Fee plan</h3><table class="grid"><tr><th>#</th><th>Installment</th><th>Due date</th><th class="r">Amount</th><th class="r">Paid</th><th>Status</th></tr>
<?php foreach ($inst as $i): ?><tr><td><?= $i['seq'] ?></td><td><?= e($i['label']) ?></td><td><?= dfmt($i['due_date']) ?></td><td class="r"><?= money($i['amount']) ?></td><td class="r"><?= money($i['paid']) ?></td><td><?= e(ucfirst($i['status'])) ?></td></tr><?php endforeach; if (!$inst): ?><tr><td colspan="6" class="empty">No fee plan</td></tr><?php endif; ?></table>
<div class="tot"><div><span>Total fee</span><b><?= e(cur()) . ' ' . money($s['total_fee']) ?></b></div><div><span>Discount</span><b><?= money($s['discount']) ?></b></div><div><span>Net fee</span><b><?= money($f['fee']) ?></b></div><div><span>Paid</span><b><?= money($f['paid']) ?></b></div><div class="due"><span>Remaining</span><b><?= money($f['remaining']) ?></b></div></div>
<div class="decl"><b>Declaration:</b> I confirm that the information given above is correct. I will follow the rules of the institute and pay my fee installments on time. Fees once paid are non-refundable.</div>
<div class="sign"><div>Student signature</div><div>Father / Guardian signature</div><div>Principal / Admission officer</div></div>
</div><div class="powered">Powered by <b>Techlancepvt.com</b> &nbsp;|&nbsp; info@techlancepvt.com &nbsp;|&nbsp; 03011188861</div></div>
</body></html>
