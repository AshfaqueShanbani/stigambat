<?php
// MVC entry: logic in src/Controllers/StudentController.php, HTML in views/students/index.php
require_once __DIR__ . '/../inc/bootstrap.php';
App\Core\Router::run(App\Controllers\StudentController::class);
