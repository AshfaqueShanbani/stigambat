<?php
// MVC entry: src/Controllers/PaymentController.php + views/payments/index.php
require_once __DIR__ . '/../inc/bootstrap.php';
App\Core\Router::run(App\Controllers\PaymentController::class);
