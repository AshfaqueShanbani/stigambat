<?php /** Public ID-card check (verify.php). Vars: $s, $valid, $signed, $no */ ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>ID card check — <?= e(S('site_name')) ?></title><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
<style>body{margin:0;background:#f0f4f8;font-family:Segoe UI,Arial,sans-serif;color:#2c3e50}.box{max-width:420px;margin:6vh auto;background:#fff;border-radius:16px;box-shadow:0 8px 30px rgba(0,0,0,.08);overflow:hidden}
.top{padding:16px;text-align:center;color:#fff}.ok{background:#1e8449}.bad{background:#c0392b}.top i{font-size:40px}.top h2{margin:4px 0 0;font-size:20px}
.body{padding:18px;text-align:center}.ph{width:110px;height:130px;object-fit:cover;border-radius:10px;border:3px solid #1b3a5c;background:#eef3f8}
table{width:100%;border-collapse:collapse;margin-top:12px;font-size:14px;text-align:left}td{padding:6px 4px;border-bottom:1px solid #eef1f5}td:first-child{color:#7f8c8d;width:40%}.inst{font-size:12px;color:#7f8c8d;margin-top:12px}</style></head><body>
<div class="box">
<?php if ($s && $valid): ?><div class="top ok"><i class="bi bi-patch-check-fill"></i><h2>VALID STUDENT ID</h2></div>
<?php elseif ($s): ?><div class="top bad"><i class="bi bi-exclamation-octagon-fill"></i><h2>CARD NOT VALID NOW</h2><div><?= $s['status'] !== 'active' ? 'Student is ' . e($s['status']) : 'Card expired' ?></div></div>
<?php else: ?><div class="top bad"><i class="bi bi-x-octagon-fill"></i><h2>NOT A VALID CARD</h2><div>This QR code was not issued by <?= e(S('site_name')) ?>.</div></div><?php endif; ?>
<div class="body"><?php if ($s): ?>
 <?php if ($s['photo']): ?><img class="ph" src="<?= e(img($s['photo'])) ?>" alt=""><?php endif; ?>
 <h3 style="margin:10px 0 0"><?= e($s['name']) ?></h3>
 <table><tr><td>Student ID</td><td><b><?= e($s['student_no']) ?></b></td></tr><tr><td>Father</td><td><?= e($s['father_name']) ?></td></tr><tr><td>Course</td><td><?= e($s['course_name']) ?></td></tr>
 <?php if ($s['batch_name']): ?><tr><td>Batch</td><td><?= e($s['batch_name']) ?></td></tr><?php endif; ?><tr><td>Valid upto</td><td><?= dfmt($s['valid_upto'], 'M Y') ?></td></tr></table>
<?php else: ?><p>If someone showed you this card, please contact the institute<?= S('phone') ? ' at <b>' . e(S('phone')) . '</b>' : '' ?>.</p><?php endif; ?>
<div class="inst"><?= e(S('site_name')) ?><?= S('address') ? '<br>' . e(S('address')) : '' ?></div></div></div></body></html>
