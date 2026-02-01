<?php

require_once __DIR__ . '/dtos/CreateOrderDto.php';
require_once __DIR__ . '/dtos/CreateHandoverDto.php';
require_once __DIR__ . '/dtos/RobotDto.php';

// configuration
$env = parse_ini_file(__DIR__ . '/../.env');
$api_url = $env["CRTKN_API_URL"];
$auth_url = $env["CRTKN_AUTH_URL"];
$client_id = $env["CRTKN_CLIENT_ID"];
$client_secret = $env["CRTKN_CLIENT_SECRET"];
$operation_id = $env["CRTKN_OPERATION_ID"];
$webhook_url = $env["AQS_WEBHOOK_URL"];
$webhook_secret = $env["AQS_WEBHOOK_SECRET"];
$webhook_ttl = $env["AQS_WEBHOOK_TTL"];
$use_webhook = true; # $env["WEBHOOK_UNLOCK"] != 0;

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

// Start session and handle auth token
require_once __DIR__ . '/common.php';

// Secure session handling - CSRF token validation
session_name('AQSAuth');
if(!session_start()) error_log("Could not start session");

// must keep the token and copy to the new session used for 
// communication between webhook, eid, and online-order (on reload of the page)
$csrf_token = "";

// Verify CSRF token on POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $csrf_token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
  if (!hash_equals($_SESSION['csrf_token'] ?? 'x', $csrf_token ?? '')) {
    error_log("CSRF token mismatch");
    http_response_code(403);
    echo json_encode(['error' => 'CSRF token invalid']);
    session_commit();
    exit;
  }
}

// nothing to write, here
session_abort();

// Get cached API credentials (file-based, no session needed)
$access_token = access_token();
if (!$access_token) {
  error_log("Could not obtain access token");
  http_response_code(500);
  echo json_encode(['error' => 'Failed to get API credentials']);
  exit;
}

$rawPayload = file_get_contents('php://input');

// Decode JSON into associative array
$payloadData = json_decode($rawPayload, true);

if ($payloadData === null) {
  error_log("Failed to decode JSON payload");
  http_response_code(400);
  echo json_encode(['error' => 'Invalid JSON payload']);
  exit;
}

// get robot information

$robot_id = $payloadData['rid'] ?? null;
if ($robot_id === null || !preg_match('/^[a-zA-Z0-9\-]{1,50}$/', $robot_id)) {
  error_log("Invalid robot_id format");
  http_response_code(400);
  echo json_encode(['error' => 'Invalid robot ID format']);
  exit;
}

$robot = new \Cartken\Dtos\RobotDto();

$robot_curl = curl_init();

curl_setopt_array($robot_curl, array(
  CURLOPT_URL => $api_url . '/robots/' . $robot_id,
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_ENCODING => '',
  CURLOPT_MAXREDIRS => 10,
  CURLOPT_TIMEOUT => 0,
  CURLOPT_FOLLOWLOCATION => true,
  CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
  CURLOPT_CUSTOMREQUEST => 'GET',
  CURLOPT_HTTPHEADER => array(
    'Authorization: Bearer ' . $access_token
  )
));

$response = curl_exec($robot_curl);
if(curl_getinfo($robot_curl, CURLINFO_HTTP_CODE) != 200) {
  error_log("Could not get " . $api_url . '/robots/' . $robot_id . " API returned ". curl_getinfo($robot_curl, CURLINFO_HTTP_CODE));
  reset_session();
  http_response_code(500);
  exit();
}

if ($response === false) {
  error_log('cURL Error:' . curl_error($robot_curl));
} else {
  // Decode robot JSON and populate RobotDto
  $robotData = json_decode($response, true);
  if ($robotData === null) {
    error_log('Failed to decode robot JSON');
  } else {
    $robot->id = $robotData['id'] ?? null;
    $robot->serialNumber = $robotData['serialNumber'] ?? 0;
    $robot->shortName = $robotData['shortName'] ?? null;
    $robot->assignedOperationId = $robotData['assignedOperationId'] ?? null;
    $robot->readyForOrders = $robotData['readyForOrders'] ?? null;
    $robot->pictureUrl = $robotData['pictureUrl'] ?? null;
    $robot->displayColor = $robotData['displayColor'] ?? null;

    if (isset($robotData['location']) && is_array($robotData['location'])) {
      // RobotLocationDto may be defined in the same file as RobotDto
      $loc = new \Cartken\Dtos\RobotLocationDto();
      $loc->latitude = $robotData['location']['latitude'] ?? 0.0;
      $loc->longitude = $robotData['location']['longitude'] ?? 0.0;
      $robot->location = $loc;
    }

    $robot->heading = $robotData['heading'] ?? 0.0;
    $robot->velocity = $robotData['velocity'] ?? 0.0;
    $robot->isVirtualRobot = $robotData['isVirtualRobot'] ?? null;
    $robot->batteryPercentage = $robotData['batteryPercentage'] ?? null;
    $robot->isCharging = $robotData['isCharging'] ?? null;

    error_log(sprintf("robot: %s lng=%f lat=%f", $robot->shortName, $robot->location->longitude, $robot->location->latitude));
  }
}
curl_close($robot_curl);

$pin = new_pin();

$order = new \Cartken\Dtos\CreateOrderDto();
$order->externalId = new_id();
$order->operationId = $operation_id;

$order->pickupHandover = new \Cartken\Dtos\CreateHandoverDto();
#$order->pickupHandover->latitude = $robot->location->latitude;
#$order->pickupHandover->longitude = $robot->location->longitude;
$order->pickupHandover->pinCode = $pin;
#$order->pickupHandover->displayName = "AQ-Shuttle";
$order->pickupHandover->locationId = "bielefeld-penny";
#$order->pickupHandover->phoneNotifications = false;
#$order->pickupHandover->phoneCallNotifications = false;
#$order->pickupHandover->emailCallNotifications = false;
$order->dropoffHandover = new \Cartken\Dtos\CreateHandoverDto();

// Validate coordinates
$lat = floatval($payloadData['lat'] ?? 0);
$lon = floatval($payloadData['lon'] ?? 0);
if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
  error_log("Invalid coordinates: lat=$lat, lon=$lon");
  http_response_code(400);
  echo json_encode(['error' => 'Invalid coordinates']);
  exit;
}

$order->dropoffHandover->latitude = $lat;
$order->dropoffHandover->longitude = $lon;
$order->dropoffHandover->pinCode = $pin;
if($payloadData['adr']) {
  $adr = htmlspecialchars($payloadData['adr'] ?? '', ENT_QUOTES, 'UTF-8');
  $order->dropoffHandover->displayName = $adr . " (" . floatval($payloadData['lat']) . ", " . floatval($payloadData['lon']) . ")";
}
#$order->dropoffHandover->phone = $payloadData['phone'] ?? null;
#$order->dropoffHandover->phoneNotifications = true;
#$order->dropoffHandover->phoneCallNotifications = false;
#$order->dropoffHandover->emailCallNotifications = false;
if($use_webhook) {
  $webhook_tok = create_webhook_token($webhook_secret, $webhook_ttl);
  $order->webhookUrl = $webhook_url . "?tok=" . $webhook_tok . "&id=" . $order->externalId;
}
$order->assignedRobotId = $robot->id; // based on id from QR code on the robot

#error_log("Webhook: " . $order->webhookUrl);
$orderJson = json_encode($order, JSON_UNESCAPED_SLASHES);
error_log("Sending " . $orderJson);

$order_curl = curl_init();

curl_setopt_array($order_curl, array(
  CURLOPT_URL => $api_url . '/orders',
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_ENCODING => '',
  CURLOPT_MAXREDIRS => 10,
  CURLOPT_TIMEOUT => 0,
  CURLOPT_FOLLOWLOCATION => true,
  CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
  CURLOPT_CUSTOMREQUEST => 'POST',
  CURLOPT_POSTFIELDS => $orderJson,
  CURLOPT_HTTPHEADER => array(
    'Content-Type: application/json',
    'Authorization: Bearer ' . $access_token
  ),
));

$response = curl_exec($order_curl);

$result = [];
$http_code = 500;

if ($response === false) {
  error_log('cURL Error:' . curl_error($order_curl));
  $result['error_message'] = curl_error($order_curl);
} else {
  error_log('Server returned ' . curl_getinfo($order_curl, CURLINFO_HTTP_CODE));
  error_log('Response: ' . $response);
}

if (curl_getinfo($order_curl, CURLINFO_HTTP_CODE) == 201) {
  $orderData = json_decode($response, true);
  #error_log('Order Data: ' . print_r($orderData, true));

  // store order id in the session!
  session_id($order->externalId);
  if(!session_start()) error_log("Could not start session");
  $_SESSION['rid'] = $robot->id;
  $_SESSION['oid'] = $orderData['id'];
  $_SESSION['csrf_token'] = $csrf_token;
  if(!session_commit()) error_log("Could not close session");

  $http_code = 200;
  $result['eid'] = $order->externalId;
  $result['pin'] = $pin;
  $etaIso = end($orderData['handovers'])['estimatedArrivalTime'];
  $etaDate = new DateTime($etaIso, new DateTimeZone('UTC'));
  $etaDate->setTimezone(new DateTimeZone('Europe/Berlin'));
  $eta = $etaDate->format('H:i');
  $result['eta'] = $eta;
  // TODO add estimatedArrivalTime to result
} else {
  $result['error_message'] = $response;
}

http_response_code($http_code);
echo json_encode($result);

curl_close($order_curl);

