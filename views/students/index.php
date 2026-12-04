<?php
/** @var App\Core\Filters $f @var array $rows @var array $opts @var array $counts */
use App\Core\View;
use App\Services\WhatsApp;
$chip = fn(array $q, string $label, string $icon, bool $on, string $cls = '') => '<a class="chip ' . $cls . ($on ? ' on' : '') . '" href="?' . e($f->query($q)) . '"><i class="bi ' . $icon . '"></i> ' . $label . '</a>';
$manage = can('students.manage');
?>
<div class="d-flex flex-wrap gap-2 mb-2 align-items-center">
  <a class="chip <?= $f->gender === '' ? 'on' : '' ?>" href="?<?= e($f->query(['gender' => ''])) ?>"><i class="bi bi-people-fill"></i> All <?= array_sum($counts) ?></a>
  <?= $chip(['gender' => 'Male'], 'Male ' . $counts['Male'], 'bi-gender-male', $f->gender === 'Male', 'chip-m') ?>
  <?= $chip(['gender' => 'Female'], 'Female ' . $counts['Female'], 'bi-gender-female', $f->gender === 'Female', 'chip-f') ?>
  <?php if ($counts['Other']): ?><?= $chip(['gender' => 'none'], 'Gender not set ' . $counts['Other'], 'bi-question-circle', $f->gender === 'none', 'chip-warn') ?><?php endif; ?>
  <span class="chip-sep d-none d-md-inline"></span>
  <?= $chip(['fee' => 'overdue'], 'Overdue', 'bi-exclamation-triangle-fill', $f->fee === 'overdue', 'chip-r') ?>
  <?= $chip(['fee' => 'remaining'], 'Has balance', 'bi-hourglass-split', $f->fee === 'remaining') ?>
  <?= $chip(['fee' => 'paid'], 'Fully paid', 'bi-check-circle-fill', $f->fee === 'paid', 'chip-g') ?>
  <?php if ($noLogin || $loginFilter): ?><a class="chip chip-warn <?= $loginFilter ? 'on' : '' ?>" href="?<?= e($f->query($loginFilter ? [] : ['login' => 'none'])) ?>"><i class="bi bi-person-x"></i> No login <?= (int)$noLogin ?></a><?php endif; ?>
  <?php if ($manage): ?><a href="student_form.php" class="btn btn-sm btn-teal ms-auto"><i class="bi bi-person-plus"></i> Add student</a><?php endif; ?>
</div>
<?php if ($counts['Other'] && $f->gender !== 'none' && $manage): ?><div class="alert alert-warning py-2 small"><i class="bi bi-info-circle"></i> <b><?= $counts['Other'] ?> students have no gender saved</b>, so they do not appear in Male / Female lists.
  <a href="?<?= e($f->query(['gender' => 'none'])) ?>">Show them</a>, tick the students and use <b>Set gender</b> at the bottom.</div><?php endif; ?>
<?= View::render('partials/filters', ['f' => $f, 'opts' => $opts, 'show' => ['gender', 'fee', 'course', 'batch', 'shift', 'year', 'status', 'inst', 'q'], 'exportBase' => '?' . $f->query()]) ?>
<form method="post" id="bulk"><?= csrf() ?><input type="hidden" name="do" value="gender" id="bulkDo">
<div class="card"><div class="card-body p-0 p-md-3"><div class="table-responsive"><table class="table table-hover align-middle dt mb-0 rpt"><thead><tr><?php if ($manage): ?><th data-orderable="false"><input type="checkbox" class="form-check-input" id="pickAll" title="Select all on this page"></th><?php endif; ?><th>ID</th><th>Student</th><th>Gender</th><th>Course / Batch</th><th>Phone</th><th>Net fee</th><th>Paid</th><th>Remaining</th><th>Status</th><th data-orderable="false"></th></tr></thead><tbody>
<?php foreach ($rows as $s): $wa = WhatsApp::link($s['phone']); ?>
<tr class="<?= (float)$s['overdue'] > 0 ? 'row-overdue' : '' ?>"><?php if ($manage): ?><td><input type="checkbox" class="form-check-input pick" name="ids[]" value="<?= (int)$s['id'] ?>"></td><?php endif; ?>
<td data-label="ID"><?= e($s['student_no']) ?></td>
<td data-label="Student"><a href="student_view.php?id=<?= (int)$s['id'] ?>" class="fw-semibold"><?= e($s['name']) ?></a><br><small class="text-muted"><?= e($s['father_name']) ?></small></td>
<td data-label="Gender"><?= $s['gender'] === 'Male' ? '<span class="g-pill g-m">Male</span>' : ($s['gender'] === 'Female' ? '<span class="g-pill g-f">Female</span>' : '<span class="g-pill">' . e($s['gender'] ?: 'not set') . '</span>') ?></td>
<td data-label="Course"><?= e($s['course_name']) ?><br><small class="text-muted"><?= e($s['batch_name']) ?></small></td>
<td data-label="Phone" class="text-nowrap"><?= e($s['phone']) ?><?php if ($wa): ?> <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="text-success" title="WhatsApp"><i class="bi bi-whatsapp"></i></a><?php endif; ?></td>
<td data-label="Net fee" class="text-end"><?= money($s['fee']) ?></td><td data-label="Paid" class="text-end text-success"><?= money($s['paid']) ?></td>
<td data-label="Remaining" class="text-end <?= $s['remaining'] > 0 ? 'text-danger fw-bold' : 'text-success' ?>"><?= money($s['remaining']) ?><?php if ((float)$s['overdue'] > 0): ?><br><small class="badge bg-danger-subtle text-danger">overdue <?= money($s['overdue']) ?></small><?php endif; ?></td>
<td data-label="Status"><?= badge_status($s['status']) ?></td>
<td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="student_view.php?id=<?= (int)$s['id'] ?>">View</a><?php if (can('fees.collect') && $s['remaining'] > 0): ?> <a class="btn btn-sm btn-teal" href="collect.php?s=<?= e(urlencode($s['student_no'])) ?>">Collect</a><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php if (!$rows): ?><div class="p-4 text-center text-muted">No students match these filters.</div><?php endif; ?></div>
<?php if ($manage && $rows): ?><div class="card-footer bg-white d-flex flex-wrap gap-2 align-items-center bulk-bar"><b class="small"><span id="nPick">0</span> selected</b>
  <span class="small text-muted">Set gender:</span><button class="btn btn-sm btn-outline-primary" name="gender" value="Male" onclick="document.getElementById('bulkDo').value='gender'"><i class="bi bi-gender-male"></i> Male</button><button class="btn btn-sm btn-outline-danger" name="gender" value="Female" onclick="document.getElementById('bulkDo').value='gender'"><i class="bi bi-gender-female"></i> Female</button>
  <span class="chip-sep d-none d-md-inline"></span><button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="collapse" data-bs-target="#bulkPw"><i class="bi bi-key"></i> Create / reset logins</button>
  <div class="collapse w-100" id="bulkPw"><div class="border rounded p-2 mt-1 small bg-light"><?= App\Services\Accounts::chooserHtml('bk') ?>
   <label class="d-block mb-2"><input type="checkbox" name="only_missing" value="1" checked> Only students who have <b>no login yet</b> (untick to also reset existing passwords)</label>
   <button class="btn btn-sm btn-navy" onclick="document.getElementById('bulkDo').value='logins'"><i class="bi bi-file-earmark-excel"></i> Create &amp; download login list (Excel)</button>
   <div class="text-muted mt-1">The Excel file has each student's username and password. "Auto" gives every student a different password; "My own password" gives all ticked students the same password.</div></div></div></div><?php endif; ?>
</div></form>
<script>(function(){var all=document.getElementById('pickAll'),n=document.getElementById('nPick');function c(){if(n)n.textContent=document.querySelectorAll('.pick:checked').length}
if(all)all.addEventListener('change',function(){document.querySelectorAll('.pick').forEach(function(x){if(x.offsetParent!==null)x.checked=all.checked});c()});document.addEventListener('change',function(e){if(e.target.classList.contains('pick'))c()});
var b=document.getElementById('bulk');if(b)b.addEventListener('submit',function(e){if(!document.querySelectorAll('.pick:checked').length){e.preventDefault();alert('Tick at least one student first.')}});})();</script>
