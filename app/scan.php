<?php
// Staff QR / barcode scanner for student ID cards
require_once __DIR__ . '/../inc/bootstrap.php';
App\Core\Router::run(App\Controllers\ScanController::class);
