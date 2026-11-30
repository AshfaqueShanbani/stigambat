<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('backup.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    audit('backup'); $db = db(); header('Content-Type: application/sql'); header('Content-Disposition: attachment; filename="backup-' . date('Y-m-d_H-i') . '.sql"');
    echo "-- Backup " . date('c') . "\nSET NAMES utf8mb4; SET FOREIGN_KEY_CHECKS=0;\n";
    foreach ($db->query("SHOW TABLES")->fetch_all() as [$tb]) {
        echo "\nDROP TABLE IF EXISTS `$tb`;\n" . $db->query("SHOW CREATE TABLE `$tb`")->fetch_row()[1] . ";\n";
        $res = $db->query("SELECT * FROM `$tb`", MYSQLI_USE_RESULT);
        while ($r = $res->fetch_row()) echo "INSERT INTO `$tb` VALUES (" . implode(',', array_map(fn($v) => $v === null ? 'NULL' : "'" . $db->real_escape_string($v) . "'", $r)) . ");\n";
        $res->free();
    }
    echo "\nSET FOREIGN_KEY_CHECKS=1;\n"; exit;
}
page_start('Backup'); ?>
<div class="card" style="max-width:600px"><div class="card-body"><p>Download a full copy of the database (students, fees, users, settings). Keep it safe — it contains private data. Uploaded photos/files are in the <code>uploads/</code> and <code>storage/</code> folders; copy them from the server (cPanel File Manager) for a full backup.</p>
<form method="post"><?= csrf() ?><button class="btn btn-navy"><i class="bi bi-cloud-download"></i> Download SQL backup</button></form></div></div>
<?php page_end();
