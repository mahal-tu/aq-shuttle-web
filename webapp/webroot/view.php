<?php
// configuration
$env = parse_ini_file(__DIR__ . '/../.env');

// Restrict CORS to specific origin (configure in .env)
$allowed_origin = $env["CORS_ALLOWED_ORIGIN"] ?? 'http://localhost';
header('Access-Control-Allow-Origin: ' . $allowed_origin);
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Max-Age: 3600');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
  http_response_code(200);
  exit();
}
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
$api_url = $env["CRTKN_API_URL"];
$auth_url = $env["CRTKN_AUTH_URL"];
$client_id = $env["CRTKN_CLIENT_ID"];
$client_secret = $env["CRTKN_CLIENT_SECRET"];

// Start session and handle auth token
require_once __DIR__ . '/common.php';

// Get cached API credentials (file-based, no session needed)
$access_token = access_token();
if (!$access_token) {
  error_log("Could not obtain access token");
  http_response_code(500);
  exit();
}

require_once __DIR__ . '/dtos/RobotViewDto.php';

$robot_filter = $_GET['id'] ?? null;
$order_filter = $_GET['eid'] ?? null;

$orderStatus = [];

if ($order_filter !== null) {
  $orderStatus[$order_filter] = "unbekannt";

  session_id($order_filter);
  if(!session_start()) error_log("Could not start session");
  $rid = $_SESSION['rid'] ?? null;
  $oid = $_SESSION['oid'] ?? null;
  if(!session_commit()) error_log("Could not close session");

  if($rid === $robot_filter) {

    $orderCurl = curl_init();
    curl_setopt_array($orderCurl, array(
      CURLOPT_URL => $api_url . '/orders/' . $oid,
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
    $orderResponse = curl_exec($orderCurl);
    if(curl_getinfo($orderCurl, CURLINFO_HTTP_CODE) != 200) {
      error_log("Could not get " . $api_url . '/orders/' . $oid . " API returned " . curl_getinfo($orderCurl, CURLINFO_HTTP_CODE));
      reset_session();
      http_response_code(500);
      exit();
    }

    if ($orderResponse !== false) {
      $od = json_decode($orderResponse, true);
      $orderId = $od['externalId'] ?? null;
      $status = $od['status'] ?? null;
      if ($orderId !== null && $status !== null) {
        switch ($status) {
          case 'Created':
          case 'Assigned':
            $status = 'Bestellt';
            break;
          case 'DrivingToHandover':
            if ($od['currentHandoverIndex'] ?? 0 > 0) {
              $status = 'Unterwegs zum Ziel';
            } else {
              $status = 'Warten'; // auf Beladung
            }
            break;
          case 'WaitingForHandover':
            if ($od['currentHandoverIndex'] ?? 0 > 0) {
              $status = 'Ausladen';
            } else {
              $status = 'Einladen';
            }
            break;
          case 'Canceled':
            $status = 'Abgebrochen';
            break;
          case 'Fulfilled':
            $status = 'Lieferung abgeschlossen';
            break;
        }
        $orderStatus[$orderId] = $status;
      }
    }
    curl_close($orderCurl);
  }
}

$robotCurl = curl_init();

$robotUrl = $api_url . '/robots';
if ($robot_filter != null) {
  $robotUrl = $robotUrl . "/" . $robot_filter;
}

// get robot information
curl_setopt_array($robotCurl, array(
  CURLOPT_URL => $robotUrl,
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

$response = curl_exec($robotCurl);
if(curl_getinfo($robotCurl, CURLINFO_HTTP_CODE) != 200) {
  error_log("Could not get " . $robotUrl . " API returned " . curl_getinfo($robotCurl, CURLINFO_HTTP_CODE));
  reset_session();
  http_response_code(500);
  exit();
}

if ($response === false) {
  error_log('cURL Error:' . curl_error($robotCurl));
} else {
  // Decode robot JSON and populate RobotDto
  $robotData = json_decode($response, true);
  $robotList = [];
  // If the decoded data is a sequential array, use it as-is, otherwise wrap single object
  if (array_values($robotData) === $robotData) {
    $list = $robotData;
  } else {
    $list = [$robotData];
  }


  foreach ($list as $rd) {
    $robot = new \AQS\Dtos\RobotViewDto();
    $robot->id = $rd['id'] ?? null;

    $robot->shortName = $rd['shortName'] ?? null;
    $robot->pictureUrl = $rd['pictureUrl'] ?? null;
    $robot->displayColor = $rd['displayColor'] ?? null;

    if (isset($rd['location']) && is_array($rd['location'])) {
      $robot->latitude = $rd['location']['latitude'] ?? 0.0;
      $robot->longitude = $rd['location']['longitude'] ?? 0.0;
    }

    $robot->heading = $rd['heading'] ?? 0.0;
    $robot->readyForOrders = $rd['readyForOrders'] ?? null;

    if ($order_filter === null) {
      if ($robot->readyForOrders === true) {
        $robot->orderState = "frei";
      } else {
        $robot->orderState = "belegt";
      }
    } else {
      $robot->orderState = $orderStatus[$order_filter];
    }

    $robotList[] = $robot;
    error_log(sprintf("Decoded robot %s [%s] lat=%f lng=%f state=%s", $robot->shortName, $robot->id, $robot->latitude, $robot->longitude, $robot->orderState));
  }

  error_log(sprintf("Decoded %d robot(s)", count($robotList)));
  echo json_encode($robotList);
}

curl_close($robotCurl);

