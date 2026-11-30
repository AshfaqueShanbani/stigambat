<?php
require_once __DIR__ . '/inc/bootstrap.php';
audit('logout'); $_SESSION = []; session_destroy();
header('Location: ' . BASE_URL . 'login.php'); exit;
