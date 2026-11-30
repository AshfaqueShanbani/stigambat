<div class="card" style="max-width:560px"><div class="card-header"><i class="bi bi-code-slash"></i> Create the Developer account</div><div class="card-body">
<p class="small text-muted">No Developer account exists yet. The Developer controls everything: all accounts, errors, system and maintenance mode. After this account is created, this page is <b>only</b> available to the Developer.</p>
<form method="post" class="row g-2"><?= csrf() ?><input type="hidden" name="do" value="setup">
<?php f_input('full_name', 'Full name', '', 'text', 'required', 'col-12'); f_input('username', 'Username', 'developer', 'text', 'required autocomplete="off"', 'col-md-6'); f_input('email', 'Email', '', 'email', '', 'col-md-6');
f_input('password', 'Password (min. 10, letters + numbers; empty = generate)', '', 'password', 'autocomplete="new-password" minlength="10"', 'col-12'); ?>
<div class="col-12"><button class="btn btn-dev">Create Developer account</button></div></form></div></div>
