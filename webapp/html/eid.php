<?php
// configuration
$env = parse_ini_file(__DIR__ . '/../.env');

// Restrict CORS to specific origin (configure in .env)
$allowed_origin = $env["CORS_ALLOWED_ORIGIN"] ?? 'http://localhost';
header('Access-Control-Allow-Origin: ' . $allowed_origin);
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
header('Access-Control-Max-Age: 3600');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
  http_response_code(200);
  exit();
}
// Start session and verify CSRF token
session_name('AQSAuth');
session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Verify CSRF token
  $csrf_token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
  if (!hash_equals($_SESSION['csrf_token'] ?? 'x', $csrf_token ?? '')) {
    error_log("CSRF token mismatch in eid.php");
    http_response_code(403);
    echo json_encode(['error' => 'CSRF token invalid',
        'srv' => $_SESSION['csrf_token'],
        'cli' => $csrf_token,
        'sess' => $_SESSION
    ]);
    session_commit();
    exit;
  }

  $rawPayload = file_get_contents('php://input');
  $payload = json_decode($rawPayload, true);

  // Validate input parameters
  $eid = $payload['eid'] ?? null;
  $pin = $payload['pin'] ?? null;
  $eta = $payload['eta'] ?? null;
  $dst = $payload['dst'] ?? null;

  // Validate eid (UUID format or alphanumeric)
  if ($eid !== null && !preg_match('/^[a-zA-Z0-9\-]{1,50}$/', $eid)) {
    error_log("Invalid eid format");
    http_response_code(400);
    echo json_encode(['error' => 'Invalid eid format']);
    session_commit();
    exit;
  }

  // Validate pin (numeric, max 6 digits)
  if ($pin !== null && !preg_match('/^\d{3,6}$/', $pin)) {
    error_log("Invalid pin format");
    http_response_code(400);
    echo json_encode(['error' => 'Invalid pin format']);
    session_commit();
    exit;
  }

  // Validate eta (HH:MM format)
  if ($eta !== null && !preg_match('/^\d{2}:\d{2}$/', $eta)) {
    error_log("Invalid eta format");
    http_response_code(400);
    echo json_encode(['error' => 'Invalid eta format']);
    session_commit();
    exit;
  }

  // Validate dst (string, max 255 chars)
  if ($dst !== null && (strlen($dst) > 255)) {
    error_log("Invalid dst format");
    http_response_code(400);
    echo json_encode(['error' => 'Invalid dst format']);
    session_commit();
    exit;
  }

  $_SESSION['eid'] = $eid;
  $_SESSION['pin'] = $pin;
  $_SESSION['eta'] = $eta;
  $_SESSION['dst'] = $dst;
  session_commit();
}

http_response_code(200);
?>
