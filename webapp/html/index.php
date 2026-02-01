<?php
// configuration
$env = parse_ini_file(__DIR__ . '/../.env');
$aqs_api_url = $env["AQS_API_URL"];
$update_interval = $env["UI_UPDATE_MS"] ?? 60000;

// rudimentary login gate (controlled via .env)
$login_required = isset($env['UI_REQUIRE_LOGIN']) ? (int)$env['UI_REQUIRE_LOGIN'] !== 0 : false;
if ($login_required) {
  session_name('AQSAuth');
  session_start();
  $is_auth = !empty($_SESSION['is_authenticated']) && $_SESSION['is_authenticated'] === true;
  if (!$is_auth) {
    $redir = $_SERVER['REQUEST_URI'] ?? 'index.php';
    header('Location: login.php?redirect=' . rawurlencode($redir));
    exit;
  }
}
?>

<!DOCTYPE html>
<html lang="de">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>AQ-Shuttle</title>
  <link rel="shortcut icon" type="image/x-icon" href="robot.svg" />
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>  <link rel="stylesheet" href="style.css" type="text/css">
  <link rel="stylesheet" href="style.css" type="text/css">
	<style>
		.leaflet-container {
			height: 98vh;
			width: 98vw;
		}
    .leaflet-control-attribution a svg {
      display: none !important;
    }
	</style>
</head>
<body>
  <div id="map"></div>
  <script>
    // Lohmannshof Mitte 52.041577, 8.485565
    var map = L.map('map').setView([52.041577, 8.485565], 16);

    var tiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 17,
      attribution: '&copy; <a href="http://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    }).addTo(map);

    // only for debugging!
    /*
    function onMapClick(e) {
      L.popup()
        .setLatLng(e.latlng)
        .setContent('You clicked the map at ' + e.latlng.toString())
        .openOn(map);
    }
    map.on('click', onMapClick);
    */
    // end of debug code

    var teutobot = L.icon({
      iconUrl: 'robot.svg',
      shadowUrl: 'robot-shadow.svg',
      iconSize: [32, 32], // size of the icon
      iconAnchor: [16, 16],
      shadowSize: [32, 32], // size of the shadow
      shadowAnchor: [14, 15],
      popupAnchor: [0, -16] // point from which the popup should open relative to the iconAnchor
    })

    // Store markers by robot id
    var robotMarkers = {};

    function updateRobotMarkers() {
      fetch('<?php echo $aqs_api_url; ?>/view.php')
        .then(response => response.json())
        .then(robots => {
          // Remove markers for robots no longer present
          for (var id in robotMarkers) {
            if (!robots.some(r => r.id === id)) {
              map.removeLayer(robotMarkers[id]);
              delete robotMarkers[id];
            }
          }

          robots.forEach(robot => {
            if (robot.latitude && robot.longitude) {
              var popupText = '';
              //if (robot.shortName) popupText += '<b>' + robot.shortName + '</b><br>';
              //if (robot.pictureUrl) popupText += '<img src="' + robot.pictureUrl + '" width="100px"><br>';
              //if (robot.displayColor) popupText += 'Color: ' + robot.displayColor + '<br>';
              //popupText += 'Heading: ' + robot.heading + '<br>';
              if (robot.orderState === "frei") {
                popupText += '<a target="blank" href="<?php echo $aqs_api_url; ?>/online-order.php?rid=' + robot.id + '">' + (robot.shortName ? robot.shortName : 'Shuttle') + ' buchen</a>';
              } else {
                popupText += robot.shortName ? robot.shortName : 'Shuttle';
                popupText += ": " + robot.orderState;
              }

              if (robotMarkers[robot.id]) {
                // Update marker position
                robotMarkers[robot.id].setLatLng([robot.latitude, robot.longitude]);
                robotMarkers[robot.id].setPopupContent(popupText);
              } else {
                // Create new marker
                var marker = L.marker([robot.latitude, robot.longitude], {icon: teutobot}).addTo(map);
                marker.bindPopup(popupText);
                robotMarkers[robot.id] = marker;
              }
            }
          });
        })
        .catch(err => {
        // Remove all markers
        for (var id in robotMarkers) {
            map.removeLayer(robotMarkers[id]);
            delete robotMarkers[id];
        }
        console.error('Failed to fetch robots:', err)
        });
    }

    // Initial load
    updateRobotMarkers();
    // Update every x seconds
    var markerUpdate = setInterval(updateRobotMarkers, <?php echo $update_interval; ?>);

  </script>
</body>
</html>

