<?php
// Permission catalog. Admin role always has everything; other roles are editable in Admin > Roles & Rights.
const PERMS = [
  'Administration' => [
    'users.manage'    => 'Manage users & trainers',
    'roles.manage'    => 'Manage roles & rights',
    'settings.manage' => 'Institute settings (name, logo, upload limits, email, tax)',
    'content.manage'  => 'Website content (gallery, success stories, notices)',
    'logs.view'       => 'View audit & email logs',
    'backup.manage'   => 'Database backup',
  ],
  'Academics' => [
    'courses.manage'      => 'Courses, categories, shifts, admission open/close',
    'batches.manage'      => 'Batches & trainer assignment',
    'applications.manage' => 'Online applications (review / approve)',
    'students.view'       => 'View students',
    'students.manage'     => 'Add / edit students & fee plans',
    'idcards.manage'      => 'Generate ID cards for any student',
  ],
  'Finance' => [
    'dashboard.view'   => 'Dashboard statistics',
    'fees.collect'     => 'Collect fees & print receipts',
    'fees.pending'     => 'See pending / remaining fee list (collector view)',
    'fees.void'        => 'Void payments',
    'expenses.manage'  => 'Daily expenses (add / edit / view)',
    'reports.view'     => 'Overall reports',
    'reports.export'   => 'Download reports (CSV / PDF)',
    'tax.manage'       => 'FBR tax report & filings',
    'trainers.earnings'=> 'Trainer earnings / payout report',
  ],
  'Portals' => [
    'trainer.portal' => 'Trainer portal (own batches, assignments, mock tests)',
    'student.portal' => 'Student portal (fees, assignments, tests, ID card)',
  ],
];

function all_perms(): array { $o = []; foreach (PERMS as $g) foreach ($g as $k => $v) $o[$k] = $v; return $o; }

const DEFAULT_ROLES = [
  'admin'     => ['Administrator', null],
  'finance'   => ['Finance / Accountant', ['dashboard.view','students.view','students.manage','fees.collect','fees.pending','fees.void','expenses.manage','reports.view','reports.export','tax.manage','trainers.earnings','idcards.manage','applications.manage']],
  'collector' => ['Fee Collector', ['fees.collect','fees.pending']],
  'trainer'   => ['Trainer', ['trainer.portal']],
  'student'   => ['Student', ['student.portal']],
];