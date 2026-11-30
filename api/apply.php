<?php
// POST endpoint for an external website's admission form.
// Fields: key (API key from Settings), course_id, full_name, phone, [father_name, cnic, gender, dob, email, address, qualification, message, shift_id]
define('NO_SESSION', 1); define('NO_CSRF', 1);
require_once __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json'); header('Access-Control-Allow-Origin: *'); header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;
if (!App\Security\RateLimiter::hit('api_apply:' . ip(), 30, 3600)) { http_response_code(429); echo json_encode(['ok' => false, 'error' => 'Too many requests']); exit; }
header('X-Content-Type-Options: nosniff');
$in = $_POST ?: (json_decode(file_get_contents('php://input'), true) ?: []);
if (!hash_equals((string)S('api_key'), (string)($in['key'] ?? ''))) { http_response_code(401); echo json_encode(['ok' => false, 'error' => 'Invalid API key']); exit; }
try { echo json_encode(['ok' => true, 'reference' => submit_application($in, null, 'api')]); }
catch (RuntimeException $e) { http_response_code(422); echo json_encode(['ok' => false, 'error' => $e->getMessage()]); }
