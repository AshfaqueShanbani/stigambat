<?= App\Core\View::render('developer/_nav', ['tabs' => $tabs, 'tab' => $tab]) ?>
<div class="row g-3">
 <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-cone-striped"></i> Maintenance mode</div><div class="card-body">
  <p class="small text-muted">While ON, the website and staff panel show a "We will be back soon" page. Only Developer accounts can sign in and work (use it while uploading updates).</p>
  <form method="post"><?= csrf() ?><input type="hidden" name="do" value="maint"><textarea name="msg" rows="2" class="form-control mb-2"><?= e($msg) ?></textarea>
  <?php if ($maint): ?><button name="on" value="0" class="btn btn-success">Turn OFF maintenance</button><?php else: ?><button name="on" value="1" class="btn btn-warning" data-confirm="Close the system for everyone except Developers?">Turn ON maintenance</button><?php endif; ?></form></div></div></div>
 <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-bug"></i> Error display</div><div class="card-body">
  <p class="small text-muted">Users and visitors <b>never</b> see error details — only "Something went wrong" with a reference number. You (Developer) can also see the details on the error page itself.</p>
  <form method="post"><?= csrf() ?><input type="hidden" name="do" value="show_errors"><?php if ($show): ?><button name="on" value="0" class="btn btn-outline-secondary">Hide details from me too</button> <span class="badge bg-success">Details shown to Developer</span>
  <?php else: ?><button name="on" value="1" class="btn btn-dev">Show details to Developer</button><?php endif; ?></form></div></div></div>
 <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-trash3"></i> Clean up</div><div class="card-body d-flex flex-column gap-2">
  <form method="post" class="d-flex gap-2 align-items-center"><?= csrf() ?><input type="hidden" name="do" value="cache"><button class="btn btn-outline-secondary">Clear image cache</button><small class="text-muted"><?= (int)$cache ?> files</small></form>
  <form method="post" class="d-flex gap-2 align-items-center" data-confirm="Delete old audit / email / security logs and fixed errors?"><?= csrf() ?><input type="hidden" name="do" value="purge"><button class="btn btn-outline-danger">Delete logs older than</button>
  <select name="days" class="form-select form-select-sm w-auto"><option value="90">90 days</option><option value="180">180 days</option><option value="365">1 year</option></select></form></div></div></div>
 <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-link-45deg"></i> Shortcuts</div><div class="card-body d-flex flex-wrap gap-2">
  <a class="btn btn-sm btn-outline-primary" href="settings.php">Settings</a><a class="btn btn-sm btn-outline-primary" href="roles.php">Roles &amp; rights</a><a class="btn btn-sm btn-outline-primary" href="backup.php">Database backup</a>
  <a class="btn btn-sm btn-outline-primary" href="logs.php?t=mail">Email log</a><a class="btn btn-sm btn-outline-danger" href="security.php">Security Center</a><a class="btn btn-sm btn-outline-primary" href="../" target="_blank">Website</a></div></div></div>
</div>
