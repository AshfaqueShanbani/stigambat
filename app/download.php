<?php
// Protected download of assignment files and student submissions
require_once __DIR__ . '/../inc/bootstrap.php';
need_login(); $id = (int)($_GET['id'] ?? 0); $stu = my_student(); $val = null;
if (($_GET['t'] ?? '') === 'assign') {
    $a = q1("SELECT * FROM assignments WHERE id=?", [$id]);
    if ($a && ((can('trainer.portal') && own_or_admin((int)$a['trainer_id'])) || ($stu && (int)$stu['batch_id'] === (int)$a['batch_id']) || can('batches.manage'))) $val = $a['file'];
} else {
    $s = q1("SELECT sb.file, sb.student_id, a.trainer_id FROM submissions sb JOIN assignments a ON a.id=sb.assignment_id WHERE sb.id=?", [$id]);
    if ($s && (($stu && (int)$stu['id'] === (int)$s['student_id']) || (can('trainer.portal') && own_or_admin((int)$s['trainer_id'])))) $val = $s['file'];
}
if (!$val) { http_response_code(404); die('File not found or not allowed.'); }
[$rel, $orig] = array_pad(explode('|', $val, 2), 2, 'file'); $path = realpath(ROOT . '/storage/' . $rel);
if (!$path || strpos($path, realpath(ROOT . '/storage')) !== 0 || !is_file($path)) { http_response_code(404); die('Missing file.'); }
header('Content-Type: application/octet-stream'); header('Content-Length: ' . filesize($path)); header('Content-Disposition: attachment; filename="' . str_replace('"', '', $orig) . '"'); header('X-Content-Type-Options: nosniff');
readfile($path); exit;
