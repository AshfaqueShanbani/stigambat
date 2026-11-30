<?php
require_once __DIR__ . '/../inc/bootstrap.php';
App\Core\Router::run(App\Controllers\StudentController::class, 'search');
