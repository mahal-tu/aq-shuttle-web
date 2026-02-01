<?php

// configuration
$env = parse_ini_file(__DIR__ . '/../.env');
$api_url = $env["CRTKN_API_URL"];
$auth_url = $env["CRTKN_AUTH_URL"];
$client_id = $env["CRTKN_CLIENT_ID"];
$client_secret = $env["CRTKN_CLIENT_SECRET"];
$do_unlock = $env["WEBHOOK_UNLOCK"] != 0;
$webhook_secret = $env["AQS_WEBHOOK_SECRET"];
$webhook_ttl = $env["AQS_WEBHOOK_TTL"];


// Start session and handle auth token
require_once __DIR__ . '/common.php';

$wh_tok = $_GET['tok'] ?? null;
if($wh_tok == null) {
  error_log("missing webhook token");
  http_response_code(400);
  exit;
}

if(!verify_webhook_token($wh_tok, $webhook_secret, $webhook_ttl)) {
  error_log("invalid webhook token");
  http_response_code(403);
  exit;
}

// Get cached API credentials (file-based, no session needed)
$access_token = access_token();
if (!$access_token) {
  error_log("Could not obtain access token");
  http_response_code(500);
  exit;
}

$s_id = $_GET['id'] ?? null;

session_id($s_id);
if(!session_start()) error_log("Could not start session");
$expected_rid = $_SESSION['rid'] ?? null;
$expected_oid = $_SESSION['oid'] ?? null;
if(!session_commit()) error_log("Could not close session");

if($expected_rid == null || $expected_oid == null) {
  error_log("No session data for id=$s_id");
  http_response_code(500);
  exit;
}

require_once __DIR__ . '/dtos/OrderDto.php';
$rawPayload = file_get_contents('php://input');
# error_log("Received webhook payload: " . $rawPayload);

// Decode JSON into associative array
$payloadData = json_decode($rawPayload, true);

if ($payloadData === null) {
  error_log("Failed to decode JSON payload");
  http_response_code(400);
  echo json_encode(['error' => 'Invalid JSON payload']);
  exit;
}

// Create OrderDto instance and populate it
$orderDto = new \Cartken\Dtos\OrderDto();
$orderDto->id = $payloadData['id'] ?? null;
$orderDto->version = $payloadData['version'] ?? 0;
$orderDto->trackingCode = $payloadData['trackingCode'] ?? '';
$orderDto->status = $payloadData['status'] ?? '';
$orderDto->externalId = $payloadData['externalId'] ?? null;
$orderDto->operationId = $payloadData['operationId'] ?? '';
$orderDto->currentHandoverIndex = $payloadData['currentHandoverIndex'] ?? 0;
$orderDto->assignedRobotId = $payloadData['assignedRobotId'] ?? null;
$orderDto->assignedCompartmentId = $payloadData['assignedCompartmentId'] ?? null;
$orderDto->testOrder = $payloadData['testOrder'] ?? null;

error_log("Processed order: ID={$orderDto->id}, Robot={$orderDto->assignedRobotId}, Status={$orderDto->status}");

if($orderDto->externalId !== $s_id) {
  error_log("Mismatched external ID: expected $s_id, got {$orderDto->externalId}");
  http_response_code(400);
  exit;
}

if($orderDto->id !== $expected_oid) {
  error_log("Mismatched operation ID: expected $expected_oid, got {$orderDto->operationId}");
  http_response_code(400);
  exit;
}

if($orderDto->assignedRobotId !== $expected_rid) {
  error_log("Mismatched robot ID: expected $expected_rid, got {$orderDto->assignedRobotId}");
  http_response_code(400);
  exit;
}


$robot_curl = curl_init();

// get robot information

curl_setopt_array($robot_curl, array(
  CURLOPT_URL => $api_url . '/robots/' . $orderDto->assignedRobotId,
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
  error_log("Could not get " . $api_url . '/robots/' . $robot_id . " API returned " . curl_getinfo($robot_curl, CURLINFO_HTTP_CODE));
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
    require_once __DIR__ . '/dtos/RobotDto.php';

    $robot = new \Cartken\Dtos\RobotDto();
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


// open compartment if necessary
if ($do_unlock && ($orderDto->status === 'WaitingForHandover')) {

  // add random delay by opening only every nth call
  if(rand(0, 5) == 3) {
    $open_curl = curl_init();
    curl_setopt_array($open_curl, array(
      CURLOPT_URL => $api_url . '/orders/' . $orderDto->id . '/open-compartment',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_HTTPHEADER => array(
        'Authorization: Bearer ' . $access_token
      )
    ));

    $response = curl_exec($open_curl);

    if ($response === false) {
      error_log('cURL Error:' . curl_error($open_curl));
    } else if (curl_getinfo($open_curl, CURLINFO_HTTP_CODE) !== 200) {
      error_log('Could not open compartment (' . curl_getinfo($open_curl, CURLINFO_HTTP_CODE) . '): ' . $response);
    } else {
      error_log('Compartment opened');
    }
    curl_close($open_curl);
  } else {
    error_log('Skipping compartment open this time');
  }
}

if($env['DB_SERVER'] != null) {

  try {
    $driver = new mysqli_driver();
    $driver->report_mode = MYSQLI_REPORT_ALL;

    $db_server = $env['DB_SERVER'] ?? null;
    $db_user = $env['DB_USERNAME'] ?? null;
    $db_pass = $env['DB_PASSWORD'] ?? null;
    $db_name = $env['DB_NAME'] ?? null;
    $conn = new mysqli($db_server, $db_user, $db_pass, $db_name);
    if ($conn->connect_error) {
      error_log('Webhook: Could not connect to db');
      http_response_code(500);
      exit();
    }

    $sql = "CREATE TABLE IF NOT EXISTS crtklog (" .
      "id CHAR(63) NOT NULL, " .
      "create_time DATETIME NOT NULL DEFAULT UTC_TIMESTAMP, " .
      "robot_id VARCHAR(63) NULL, " .
      "target_adr VARCHAR(255) NULL, " .
      "last_update DATETIME NOT NULL, " .
      "orderdata JSON NOT NULL, " .
      "PRIMARY KEY (id)) ENGINE = InnoDB;";
    $result = $conn->query($sql);
    if ($result === false) {
      error_log('Failed to create or verify crtklog table: ' . $conn->error);
      http_response_code(500);
      $conn->close();
      exit();
    }

    $target_adr = htmlspecialchars(end($payloadData['handovers'])['displayName'] ?? '', ENT_QUOTES, 'UTF-8');
    if (strlen($target_adr) > 255) {
      error_log("Target address too long");
      $target_adr = substr($target_adr, 0, 255);
    }

    $stmt = $conn->prepare("INSERT INTO crtklog (id, create_time, robot_id, target_adr, last_update, orderdata) VALUES (?, UTC_TIMESTAMP(), ?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE last_update=UTC_TIMESTAMP(), orderdata=?");
    $stmt->bind_param("sssss", $orderDto->id, $orderDto->assignedRobotId, $target_adr, $rawPayload, $rawPayload);
    if (!$stmt->execute()) {
      error_log('Failed to insert/update order data: ' . $stmt->error);
      http_response_code(500);
      $conn->close();
      exit();
    }
    $stmt->close();
    $conn->close();

  } catch(mysqli_sql_exception $e) {
    error_log('webhook mysql error: ' . $e->__toString());
    http_response_code(500);
    exit();
  }
} else {
  error_log('no logging to db configured');
}

http_response_code(200);
echo json_encode(new stdClass());
