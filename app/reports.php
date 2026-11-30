<?php
// MVC entry: logic in src/Controllers/ReportController.php, HTML in views/reports/index.php
require_once __DIR__ . '/../inc/bootstrap.php';
App\Core\Router::run(App\Controllers\ReportController::class);
