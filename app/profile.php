<?php
// My Profile (MVC): src/Controllers/ProfileController.php + views/profile/index.php
require_once __DIR__ . '/../inc/bootstrap.php';
App\Core\Router::run(App\Controllers\ProfileController::class);
