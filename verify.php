<?php
// Public ID-card check opened by scanning the QR code on a student card
require_once __DIR__ . '/inc/bootstrap.php';
App\Core\Router::run(App\Controllers\ScanController::class, 'verify');
