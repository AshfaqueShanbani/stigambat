<?php
// Developer Console: src/Controllers/DeveloperController.php + views/developer/*
require_once __DIR__ . '/../inc/bootstrap.php';
App\Core\Router::run(App\Controllers\DeveloperController::class);
