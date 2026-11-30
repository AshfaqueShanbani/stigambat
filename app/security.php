<?php
// Security Center (Administrator): src/Controllers/SecurityController.php + views/security/index.php
require_once __DIR__ . '/../inc/bootstrap.php';
App\Core\Router::run(App\Controllers\SecurityController::class);
