<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('students.view'); ensure_student_columns();
$id = (int)($_GET['id'] ?? 0);
$s = q1("SELECT s.*, c.name course_name, b.name batch_name, sh.name shift_name, u.username FROM students s JOIN courses c ON c.id=s.course_id LEFT JOIN batches b ON b.id=s.batch_id LEFT JOIN shifts sh ON sh.id=s.shift_id LEFT JOIN users u ON u.id=s.user_id WHERE s.id=?", [$id]);
if (!$s) { flash('danger', 'Student not found.'); redirect('app/students.php'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $do = post('do');
        if (!can('students.manage') && !($do === 'sms' && can('fees.pending', 'fees.collect'))) throw new RuntimeException('Not allowed.');
        if ($do === 'inst') {
            foreach ((array)($_POST['amt'] ?? []) as $iid => $amt) {
                $i = q1("SELECT * FROM fee_installments WHERE id=? AND student_id=?", [(int)$iid, $id]); if (!$i) continue;
                $amt = (float)$amt; if ($amt < (float)$i['paid']) throw new RuntimeException('Installment ' . $i['seq'] . ': amount cannot be less than already paid (' . money($i['paid']) . ').');
                if (is_admin() && !empty($_POST['del'][$iid])) { if ((float)$i['paid'] > 0) throw new RuntimeException('Installment ' . $i['seq'] . ' has payments, it cannot be deleted.'); ex("DELETE FROM fee_installments WHERE id=?", [(int)$iid]); continue; }
                if (is_admin() && isset(FEE_KINDS[$_POST['kind'][$iid] ?? ''])) ex("UPDATE fee_installments SET kind=? WHERE id=?", [$_POST['kind'][$iid], (int)$iid]);
                $dd = $_POST['due'][$iid] ?? $i['due_date']; $lb = is_admin() && trim((string)($_POST['lbl'][$iid] ?? '')) !== '' ? trim($_POST['lbl'][$iid]) : $i['label'];
                ex("UPDATE fee_installments SET amount=?, due_date=?, label=? WHERE id=?", [$amt, $dd, $lb, (int)$iid]); refresh_installment((int)$iid);
            }
            if (is_admin() && (float)post('new_amt') > 0) {                       // admin: add one more installment
                $nx = (int)qv("SELECT COALESCE(MAX(seq),0)+1 FROM fee_installments WHERE student_id=?", [$id]);
                $ni = (int)ex("INSERT INTO fee_installments (student_id,seq,label,due_date,amount) VALUES (?,?,?,?,?)", [$id, $nx, trim(post('new_label')) ?: 'Installment ' . $nx, post('new_due') ?: date('Y-m-d'), (float)post('new_amt')]); refresh_installment($ni);
            }
            $net = (float)qv("SELECT COALESCE(SUM(amount),0) FROM fee_installments WHERE student_id=?", [$id]);
            ex("UPDATE students SET net_fee=?, total_fee=GREATEST(total_fee,?), discount=GREATEST(0,GREATEST(total_fee,?)-?) WHERE id=?", [$net, $net, $net, $net, $id]); flash('success', 'Fee schedule updated.');
        } elseif ($do === 'replan') {
            $hasP = (bool)qv("SELECT 1 FROM payments WHERE student_id=? AND voided=0", [$id]);
            if ($hasP && !is_admin()) throw new RuntimeException('Payments already exist; only the Administrator (owner) can change the plan now. You can edit installments instead.');
            $tot = (float)post('total_fee'); $disc = (float)post('discount'); $net = max(0, $tot - $disc); $oldNet = (float)$s['net_fee'];
            if ($hasP) replan_with_payments($id, $net, (int)post('installments'), post('first_due') ?: $s['admission_date'], (int)post('due_day'), (float)post('admission_fee'));
            else build_plan($id, $net, (int)post('installments'), post('first_due') ?: $s['admission_date'], (int)post('due_day'), (float)post('admission_fee'));
            ex("UPDATE students SET total_fee=?, discount=?, net_fee=? WHERE id=?", [$tot, $disc, $net, $id]);
            audit('fee_plan_changed', $s['student_no'] . ': net ' . money($oldNet) . ' -> ' . money($net) . ', ' . (int)post('installments') . ' installments' . ($hasP ? ' (payments re-applied)' : '')); flash('success', 'Fee plan updated' . ($hasP ? ' — existing payments were re-applied to the new installments.' : '.'));
        } elseif ($do === 'sms') {
            $err = null; $ok = send_sms((string)$s['phone'], reminder_text(array_merge($s, fin($id))), $err);
            flash($ok ? 'success' : 'danger', $ok ? 'SMS sent to ' . e($s['phone']) . '.' : 'SMS not sent: ' . e($err)); redirect('app/student_view.php?id=' . $id);
        } elseif ($do === 'resetpw' || $do === 'mklogin') {        // create the portal login or set a new password (auto or the admin's own)
            $pw = App\Services\Accounts::choosePassword(post('pw_mode'), (string)($_POST['pw_custom'] ?? ''));
            App\Services\Accounts::setStudentLogin($s, $pw);
            $un = (string)qv("SELECT u.username FROM users u JOIN students st ON st.user_id=u.id WHERE st.id=?", [$id]);
            $m = ($do === 'mklogin' || !$s['user_id'] ? 'Portal login created.' : 'Password changed.') . App\Services\Accounts::credentialsHtml($s['name'], $un, $pw, $s['phone'], $s['email'] ? $s['email'] : ($un !== $s['student_no'] ? $s['student_no'] : ''));
            if (post('send_email') === '1' && $s['email']) $m .= send_mail($s['email'], 'Your portal login', mail_wrap('Portal login', "<p>Dear " . e($s['name']) . ",</p><p>Login: <a href='" . e(site_url() . 'login.php') . "'>" . e(site_url() . 'login.php') . "</a><br>Username: <b>" . e($un) . "</b><br>Password: <b>" . e($pw) . "</b></p><p>Please change your password after login.</p>")) ? '<div class="small mt-1">Also emailed to ' . e($s['email']) . '.</div>' : '<div class="small mt-1 text-danger">Email could not be sent.</div>';
            flash('success', $m);
        }
        audit('student_' . $do, $s['student_no']);
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); }
    redirect('app/student_view.php?id=' . $id);
}
$f = fin($id); $inst = qa("SELECT * FROM fee_installments WHERE student_id=? ORDER BY due_date, seq", [$id]);
$pays = qa("SELECT p.*, u.full_name collector FROM payments p LEFT JOIN users u ON u.id=p.collected_by WHERE p.student_id=? ORDER BY p.id DESC", [$id]);
$hasPay = (bool)array_filter($pays, fn($p) => !$p['voided']);
page_start($s['name']); ?>
<div class="row g-3"><div class="col-lg-4"><div class="card"><div class="card-body text-center">
 <img src="<?= e($s['photo'] ? img($s['photo']) : 'data:image/svg+xml;utf8,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="120" height="140"><rect width="120" height="140" fill="#eef3f8"/><text x="60" y="80" font-size="40" text-anchor="middle" fill="#9fb0c2">?</text></svg>')) ?>" class="rounded mb-2" style="width:120px;height:140px;object-fit:cover">
 <h5 class="mb-0"><?= e($s['name']) ?></h5><div class="text-muted"><?= e($s['student_no']) ?> <?= badge_status($s['status']) ?></div></div>
 <ul class="list-group list-group-flush small"><li class="list-group-item">Father: <b><?= e($s['father_name']) ?></b></li><li class="list-group-item">Course: <b><?= e($s['course_name']) ?></b></li><li class="list-group-item">Batch / Shift: <b><?= e($s['batch_name'] ?: '—') ?> / <?= e($s['shift_name'] ?: '—') ?></b></li>
 <li class="list-group-item">Phone: <b><?= e($s['phone']) ?></b> · <?= e($s['email']) ?></li><li class="list-group-item">CNIC: <?= e($s['cnic']) ?> · DOB: <?= dfmt($s['dob']) ?></li><li class="list-group-item">Admitted: <?= dfmt($s['admission_date']) ?> · Login: <code><?= e($s['username'] ?: 'none') ?></code></li></ul>
 <div class="card-body d-flex flex-wrap gap-2"><?php if (can('students.manage')): ?><a class="btn btn-sm btn-outline-primary" href="student_form.php?id=<?= $id ?>">Edit</a>
  <button type="button" class="btn btn-sm <?= $s['user_id'] ? 'btn-outline-secondary' : 'btn-warning' ?>" data-bs-toggle="collapse" data-bs-target="#pwBox"><i class="bi bi-key"></i> <?= $s['user_id'] ? 'Reset password' : 'Create login' ?></button><?php endif; ?>
  <?php if (can('idcards.manage')): ?><a class="btn btn-sm btn-outline-dark" target="_blank" href="idcard.php?id=<?= $id ?>">ID card PDF</a><?php endif; ?>
  <a class="btn btn-sm btn-navy" target="_blank" href="student_print.php?id=<?= $id ?>"><i class="bi bi-printer"></i> Admission form</a><a class="btn btn-sm btn-outline-dark" target="_blank" href="student_print.php?id=<?= $id ?>&pdf=1"><i class="bi bi-file-earmark-pdf"></i> PDF</a></div>
 <?php if (can('students.manage')): ?><div class="collapse <?= $s['user_id'] ? '' : 'show' ?> border-top" id="pwBox"><div class="card-body small">
  <?php if (!$s['user_id']): ?><div class="alert alert-warning py-2 mb-2"><i class="bi bi-exclamation-triangle"></i> This student has <b>no portal login</b> yet, so they cannot sign in.</div><?php endif; ?>
  <form method="post"><?= csrf() ?><input type="hidden" name="do" value="<?= $s['user_id'] ? 'resetpw' : 'mklogin' ?>">
  <?= App\Services\Accounts::chooserHtml() ?>
  <?php if ($s['email']): ?><label class="d-block mb-2"><input type="checkbox" name="send_email" value="1"> Also email it to <?= e($s['email']) ?></label><?php endif; ?>
  <button class="btn btn-sm btn-navy"><i class="bi bi-check2"></i> <?= $s['user_id'] ? 'Set new password' : 'Create login' ?></button>
  <div class="text-muted mt-2">The student can log in with <b><?= e($s['student_no']) ?></b><?= $s['email'] ? ' or <b>' . e($s['email']) . '</b>' : '' ?>. Passwords are stored encrypted, so an old password can never be shown again — just set a new one any time.</div></form></div></div><?php endif; ?>
 <?php if ($edu = edu_rows($s['education'] ?? null)): ?><div class="card-body border-top small"><b><i class="bi bi-mortarboard"></i> Education</b><?php foreach ($edu as $r): ?><div class="mt-1"><b><?= e($r['level']) ?>:</b> <?= e(trim($r['board'] . ' ' . $r['year'])) ?><?= $r['obtained'] !== '' ? ' — ' . e($r['obtained']) . ($r['total'] !== '' ? '/' . e($r['total']) : '') : '' ?><?= $r['percent'] !== null ? ' (' . $r['percent'] . '%)' : '' ?><?= $r['grade'] !== '' ? ' ' . e($r['grade']) : '' ?></div><?php endforeach; ?></div>
 <?php elseif (can('students.manage')): ?><div class="card-body border-top small text-muted"><i class="bi bi-mortarboard"></i> No education added. <a href="student_form.php?id=<?= $id ?>">Add Matric / Inter marks</a></div><?php endif; ?></div></div>
<div class="col-lg-8"><div class="row g-3 mb-3"><?php foreach ([['Net fee', $f['fee'], 'bg-n'], ['Paid', $f['paid'], 'bg-g'], ['Remaining', $f['remaining'], $f['remaining'] > 0 ? 'bg-r' : 'bg-g']] as [$l, $v, $bg]): ?><div class="col-4"><div class="stat"><div><div class="v"><?= money($v) ?></div><div class="l"><?= $l ?> (<?= cur() ?>)</div></div></div></div><?php endforeach; ?></div>
 <div class="card mb-3"><div class="card-header d-flex">Fee schedule <span class="ms-auto d-flex gap-1"><?php if ($f['remaining'] > 0): $sx = array_merge($s, $f); if ($wl = wa_link($sx)): ?><a class="btn btn-sm btn-success" target="_blank" href="<?= e($wl) ?>"><i class="bi bi-whatsapp"></i> WhatsApp reminder</a><a class="btn btn-sm btn-outline-success" href="<?= e(sms_link($sx)) ?>"><i class="bi bi-chat-dots"></i> SMS</a><?php endif; ?>
 <?php if (S('sms_api_url') && can('fees.pending', 'fees.collect', 'students.manage')): ?><form method="post"><?= csrf() ?><input type="hidden" name="do" value="sms"><button class="btn btn-sm btn-outline-success" title="Send automatic SMS through your SMS gateway"><i class="bi bi-send"></i> Auto SMS</button></form><?php endif; endif; ?>
 <?php if (can('fees.collect') && $f['remaining'] > 0): ?><a class="btn btn-sm btn-teal" href="collect.php?s=<?= urlencode($s['student_no']) ?>">Collect payment</a><?php endif; ?></span></div><div class="card-body">
 <form method="post"><?= csrf() ?><input type="hidden" name="do" value="inst"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>#</th><th>Installment</th><th>Type</th><th>Due date</th><th>Amount</th><th>Paid</th><th>Status</th><?php if (is_admin()): ?><th title="Delete (only unpaid)">Del</th><?php endif; ?></tr></thead><tbody>
 <?php foreach ($inst as $i): $edit = can('students.manage'); ?><tr><td><?= $i['seq'] ?></td><td><?= is_admin() ? "<input class='form-control form-control-sm' style='min-width:150px' name='lbl[{$i['id']}]' value='" . e($i['label']) . "'>" : e($i['label']) ?></td>
 <td><?php if (is_admin()): ?><select name="kind[<?= (int)$i['id'] ?>]" class="form-select form-select-sm" style="min-width:110px"><?php foreach (FEE_KINDS as $k => $l): ?><option value="<?= $k ?>" <?= $i['kind'] === $k ? 'selected' : '' ?>><?= $k === 'admission' ? 'Admission' : 'Tuition' ?></option><?php endforeach; ?></select><?php else: ?><?php echo $i['kind'] === 'admission' ? ' <span class="badge bg-warning text-dark">Admission</span>' : ' <span class="badge bg-light text-dark border">Tuition</span>'; ?><?php endif; ?></td>
 <td><?= $edit ? "<input type='date' class='form-control form-control-sm' name='due[{$i['id']}]' value='" . e($i['due_date']) . "'>" : dfmt($i['due_date']) ?></td>
 <td><?= $edit ? "<input type='number' step='1' min='0' class='form-control form-control-sm' style='width:120px' name='amt[{$i['id']}]' value='" . e($i['amount']) . "'>" : money($i['amount']) ?></td><td><?= money($i['paid']) ?></td><td><?= badge_status($i['status'] !== 'paid' && $i['due_date'] < date('Y-m-d') ? 'overdue' : $i['status']) ?></td><?php if (is_admin()): ?><td><?= (float)$i['paid'] > 0 ? '' : "<input type='checkbox' class='form-check-input' name='del[{$i['id']}]' value='1'>" ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div>
 <?php if (is_admin()): ?><div class="row g-2 align-items-end mb-2"><div class="col-12 small text-muted">Add another installment (optional):</div><div class="col-md-4"><input class="form-control form-control-sm" name="new_label" placeholder="Name e.g. Installment 4"></div><div class="col-md-3"><input type="date" class="form-control form-control-sm" name="new_due"></div><div class="col-md-3"><input type="number" min="1" class="form-control form-control-sm" name="new_amt" placeholder="Amount"></div></div><?php endif; ?>
 <?php if (can('students.manage') && $inst): ?><button class="btn btn-sm btn-navy">Save schedule changes</button><?php endif; ?></form>
 <?php if (can('students.manage') && (!$hasPay || is_admin())): ?><hr><form method="post" class="row g-2 align-items-end" <?= $hasPay ? 'data-confirm="Rebuild the fee plan? Existing payments stay and are re-applied to the new installments."' : '' ?>><?= csrf() ?><input type="hidden" name="do" value="replan"><div class="col-12"><b>Change total fee / discount / number of installments</b> <small class="text-muted"><?= $hasPay ? '(Administrator only — payments already received are kept and re-applied, oldest first, to the new installments)' : '(before any payment)' ?></small></div>
 <?php f_input('total_fee', 'Total', $s['total_fee'], 'number', 'step="1"', 'col-md-2'); f_input('discount', 'Discount', $s['discount'], 'number', 'step="1"', 'col-md-2'); f_input('admission_fee', 'Admission fee', $f['adm_fee'], 'number', 'step="1" min="0"', 'col-md-2'); f_input('installments', 'Installments', max(1, count($inst)), 'number', 'min="1"', 'col-md-2'); f_input('first_due', 'First due', $inst[0]['due_date'] ?? date('Y-m-d'), 'date', '', 'col-md-2'); f_input('due_day', 'Due day', '', 'number', 'min="1" max="28"', 'col-md-1'); ?><div class="col-md-1"><button class="btn btn-outline-primary w-100">Create</button></div></form><?php endif; ?></div></div>
 <div class="card"><div class="card-header">Payments</div><div class="card-body"><?php table_open(['Receipt', 'Date', 'Amount', 'Method', 'By', ''], ''); foreach ($pays as $p): ?><tr class="<?= $p['voided'] ? 'text-decoration-line-through text-muted' : '' ?>"><td><?= e($p['receipt_no']) ?></td><td><?= dfmt($p['paid_on']) ?></td><td><?= money($p['amount']) ?></td><td><?= e($p['method']) ?></td><td><?= e($p['collector']) ?></td>
 <td><?php if (can('fees.collect', 'reports.view')): ?><a class="btn btn-sm btn-outline-primary" href="receipt.php?id=<?= $p['id'] ?>">Receipt</a><?php endif; ?></td></tr><?php endforeach; if (!$pays) echo "<tr><td colspan=6 class='text-muted'>No payments yet.</td></tr>"; table_close(); ?></div></div></div></div>
<?php page_end();
