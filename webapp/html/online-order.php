<?php
// configuration
$env = parse_ini_file(__DIR__ . '/../.env');
$aqs_api_url = $env["AQS_API_URL"];
$robot_ids = $env["ROBOTS"] ?? [];
$update_interval = $env["UI_UPDATE_MS"] ?? 60000;

// rudimentary login gate (controlled via .env)
$login_required = isset($env['UI_REQUIRE_LOGIN']) ? (int)$env['UI_REQUIRE_LOGIN'] !== 0 : false;

session_name('AQSAuth');
if(!session_start()) error_log("Could not start session");

// Generate CSRF token if not present
if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_auth = !empty($_SESSION['is_authenticated']) && $_SESSION['is_authenticated'] === true;
if ($login_required && !$is_auth) {
  $redir = $_SERVER['REQUEST_URI'] ?? 'online-order.php';
  header('Location: login.php?redirect=' . rawurlencode($redir));
  exit;
}


$get_rid = $_GET['rid'] ?? null;
$robot_id = null;

// Validate robot identifier format
if ($get_rid !== null && !preg_match('/^[a-zA-Z0-9\-_]{1,50}$/', $get_rid)) {
  error_log("Invalid robot identifier: $get_rid");
  http_response_code(400);
  exit('Invalid robot identifier');
}

// map fixed name to robot id if necessary
if(in_array($get_rid, array_values($robot_ids))) {
  $robot_id = $get_rid;
} else {
  $robot_id = $robot_ids[$get_rid];
}
if($robot_id === null) {
  echo "Unbekannter Roboter";
  http_response_code(400);
  exit(1);
}
?>

<!DOCTYPE html>
<html lang="de">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>AQ-Shuttle - Roboter buchen</title>
  <link rel="shortcut icon" type="image/x-icon" href="robot.svg" >
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>  <link rel="stylesheet" href="style.css" type="text/css">
  <link rel="stylesheet" href="style.css" type="text/css">
	<style>
    .leaflet-container {
        width: 98vw;
        max-width: 100%;
        cursor: crosshair;
    }

    #zieladresse { display: none }
    #debug { display: none }

    div#bottom { width: 100%; }
</style>
</head>
<body>
  <div class="pad" id="heading">Wählen Sie das Lieferziel!</div>
  <div class="pad" id="map"></div>
  <script>
    // Lohmannshof Mitte 52.041577, 8.485565
    var map = L.map('map').setView([52.041577, 8.485565], 16);

    var tiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 17,
      attribution: '&copy; <a href="http://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    }).addTo(map);

    // display operational area
    var latlngs = [
      [[52.0010, 8.4406],[52.0010, 8.5280],[52.0855, 8.5280],[52.0855, 8.4406]], // outer "ring"
      [[52.0410, 8.4806],[52.0380, 8.4880],[52.0455, 8.4880],[52.0455, 8.4806]] // the operational area
    ];
    var polygon = L.polygon(latlngs, {color: 'red'}).addTo(map);

    function onMapClick(e) {
      popup = L.popup()
        .setLatLng(e.latlng)
        .setContent('Hier hin wird geliefert!')
        .openOn(map);

      // lat, lon are your coordinates
      var lat = e.latlng.lat;
      var lon = e.latlng.lng;
      document.getElementById('lat').innerText = lat;
      document.getElementById('lng').innerText = lon;
      syncUI();

      // GDPR -> https://osmfoundation.org/wiki/Privacy_Policy
      fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lon}`)
        .then(response => response.json())
        .then(data => {
          console.log(data.display_name); // The nearest address
          address = data.address.road + ' ' + (data.address.house_number ? data.address.house_number : '');
          document.getElementById('destination-address').innerText = address;
          popup.setContent('Hier hin wird geliefert!<br>Ungefähre Adresse:<br>' + address
            + '<br><button type="button" onclick="onOrderSubmit()"><b>Los!</b></button>');
          document.getElementById('adr').innerText = address;
          document.getElementById('shuttleadr').innerText = address;
          dst = address;
        });
    }
    map.on('click', onMapClick);

    var teutobot = L.icon({
      iconUrl: 'robot.svg',
      shadowUrl: 'robot-shadow.svg',
      iconSize: [48, 48], // size of the icon
      iconAnchor: [24, 24],
      shadowSize: [48, 48], // size of the shadow
      shadowAnchor: [22, 23],
      popupAnchor: [0, -24] // point from which the popup should open relative to the iconAnchor
    })

    // Store markers by robot id
    var robotMarkers = {};

    // order id etc. - properly escaped for JavaScript
    <?php
    $session_eid = empty($_SESSION['eid']) ? "null" : ("'" . htmlspecialchars($_SESSION['eid'], ENT_QUOTES, 'UTF-8') . "'");
    $session_pin = htmlspecialchars($_SESSION['pin'] ?? '', ENT_QUOTES, 'UTF-8');
    $session_eta = htmlspecialchars($_SESSION['eta'] ?? '', ENT_QUOTES, 'UTF-8');
    $session_dst = htmlspecialchars($_SESSION['dst'] ?? '', ENT_QUOTES, 'UTF-8');
    ?>
    var eid = <?php echo $session_eid; ?>;
    var pin = "<?php echo $session_pin; ?>";
    var eta = "<?php echo $session_eta; ?>";
    var dst = "<?php echo $session_dst; ?>";

    function updateRobotMarkers() {
      var url = '<?php echo htmlspecialchars($aqs_api_url, ENT_QUOTES, 'UTF-8'); ?>/view.php?id=<?php echo htmlspecialchars($robot_id, ENT_QUOTES, 'UTF-8'); ?>';
      if (eid != null) {
        url = url + "&eid=" + encodeURIComponent(eid);
      }
      fetch(url)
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
            var doShowRobot = true;
            if(robot.orderState && (robot.orderState === "Lieferung abgeschlossen" || robot.orderState === "Abgebrochen")) {
              doShowRobot = false;
              setTimeout(() => {
                window.location.href = 'logout.php';
              }, 2000);
            }
            if(robot.orderState && document.getElementById('fahrt').style.display !== "none") {
              document.getElementById('heading').innerText = robot.shortName;
              document.getElementById('status').innerText = robot.shortName + ": " + robot.orderState;
              document.getElementById('status').style.display = document.getElementById('fahrt').style.display;
              if(robot.orderState == "Lieferung abgeschlossen" || robot.orderState == "Abgebrochen") {
                document.getElementById('fahrt').style.display = "none";
                document.getElementById('map').classList.add('fadeout');
                document.getElementById('heading').innerText = robot.orderState;
              }
            }
            if(robot.orderState && document.getElementById('buchung').style.display !== "none" && robot.orderState !== "frei") {
              document.getElementById('heading').innerText = robot.shortName + " ist leider belegt";
              document.getElementById('map').classList.add('fadeout');
              document.getElementById('buchung').style.display = "none";
              doShowRobot = false;
              setTimeout(() => {
                window.location.href = 'logout.php';
              }, 2000);
            }

            if (doShowRobot && robot.latitude && robot.longitude) {
              if (robotMarkers[robot.id]) {
                // Update marker position
                robotMarkers[robot.id].setLatLng([robot.latitude, robot.longitude]);
              } else {
                // Create new marker
                var marker = L.marker([robot.latitude, robot.longitude], {icon: teutobot}).addTo(map);
                robotMarkers[robot.id] = marker;
              }
            } else {
              if (robotMarkers[robot.id]) {
                map.removeLayer(robotMarkers[robot.id]);
                delete robotMarkers[robot.id];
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
    document.addEventListener('DOMContentLoaded', updateRobotMarkers);
    // Update every x seconds
    var markerUpdate = setInterval(updateRobotMarkers, <?php echo $update_interval; ?>);
  </script>

  <div id="bottom">
    <div class="pad" id="zieladresse">
      <p>Zieladresse (ungefähr): <span id="destination-address"></span></p>
    </div>
    <div class="pad" id="buchung">
      <p>Bitte wählen Sie ein Ziel auf der Karte und drücken Sie danach <b>Los!</b><br>Sie erhalten danach die PIN zum Öffnen des Shuttles.</p>
      <form>
        <input type="hidden" id="lat" name="lat"></input>
        <input type="hidden" id="lng" name="lng"></input>
        <input type="hidden" id="adr" name="adr"></input>
        <button id="submitBtn" type="button" onclick="onOrderSubmit()"><b>Los!</b></button>
        <button type="button" onclick="onOrderCancel()">Buchung Abbrechen</button>
      </form>
    </div>
    <div class="pad" id="fahrt" style="display: none">
      Ihre persönliche PIN zum Öffnen des Shuttles: <b><span id="shuttlepin"></span>.</b><br>
      Ziel (ungefähr): <span id="shuttleadr"></span>.<br>
      Erwartete Ankunftszeit: <span id="shuttleeta"></span>.<br>
      <span id="status" style="display: none"></span>
    </div>
    <div class="pad" id="debug"></div>
  </div>

  <footer>
    AQ-Shuttle Demo Web UI - <a href="https://teutobots.de">Teutobots</a>
  </footer>

  <script>
    function syncUI() {
      const viewportHeight = window.innerHeight;
      const mapDiv = document.getElementById('map');
      // Reserve space for heading, bottom section, and footer
      mapDiv.style.height = (viewportHeight * 0.7) + 'px';
      map.invalidateSize();
      const bottomDiv = document.getElementById('bottom');
      // Reserve space for heading, bottom section, and footer
      bottom.style.height = (viewportHeight * 0.25) + 'px';


      if (eid != null) {
        document.getElementById('buchung').style.display = 'none';
        document.getElementById('fahrt').style.display = 'block';
        document.getElementById('shuttlepin').innerText = pin;
        document.getElementById('shuttleeta').innerText = eta;
        document.getElementById('shuttleadr').innerText = dst;

        return false;
      } else {
        var lat = document.getElementById('lat').innerText;
        var lng = document.getElementById('lng').innerText;
        var btn = document.getElementById('submitBtn');
        var isReady = lat && lng;
        if (isReady) {
          btn.disabled = false;
        } else {
          btn.disabled = true;
        }
        return isReady;
      }
    }

    function onOrderCancel() {
      map.closePopup();
      map.off('click', onMapClick);
      map.getContainer().style.cursor = 'move';

      clearInterval(markerUpdate);

      document.getElementById('buchung').style.display = 'none';
      document.getElementById('heading').innerText = 'Buchung abgebrochen';
      document.getElementById('fahrt').style.display = 'none';
    }

    function onOrderSubmit() {
      map.closePopup();
      map.off('click', onMapClick);
      map.getContainer().style.cursor = 'move';

      var rid = "<?php echo htmlspecialchars($robot_id, ENT_QUOTES, 'UTF-8'); ?>";
      var lat = parseFloat(document.getElementById('lat').innerText);
      var lng = parseFloat(document.getElementById('lng').innerText);

      // Validate coordinates on client side too
      if (isNaN(lat) || isNaN(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
        document.getElementById('heading').innerText = 'Fehler: Ungültige Koordinaten';
        return;
      }

      dst = document.getElementById('adr').innerText;
      document.getElementById('buchung').style.display = 'none';
      document.getElementById('heading').innerText = 'Ihre Lieferung beginnt';

      fetch('order.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': '<?php echo $_SESSION['csrf_token']; ?>'
        },
        body: JSON.stringify({
          rid: rid,
          lat: lat,
          lon: lng,
          adr: dst,
        })
      })
      .then(response => {
        if (!response.ok) {
          return response.json().then(data => { throw new Error(data.error_message); });
        }
        return response.json();
      })
      .then(data => {
        eid = data.eid;
        pin = data.pin;
        eta = data.eta;
        document.getElementById('fahrt').style.display = 'block';
        document.getElementById('shuttlepin').innerText = pin;
        document.getElementById('shuttleeta').innerText = eta;
        document.getElementById('debug').innerText = JSON.stringify(data);

        fetch('eid.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': '<?php echo $_SESSION['csrf_token']; ?>'
          },
          body: JSON.stringify({
            eid: data.eid,
            pin: data.pin,
            eta: data.eta,
            dst: dst,
          })
        })
        .then(response => {
          document.getElementById('debug').style.display = 'none';
          document.getElementById('debug').innerText = response.status + " " + response.statusText;
        })
        .catch(error => {
          document.getElementById('heading').innerText = 'Fehler';
          document.getElementById('debug').style.display = 'block';
          document.getElementById('debug').innerText = error.message;
        })
      })
      .catch(error => {
        document.getElementById('heading').innerText = 'Fehler';
        document.getElementById('fahrt').style.display = 'block';
        document.getElementById('fahrt').innerText = error.message;
        clearInterval(markerUpdate);
      });
    }

    document.getElementById('lat').addEventListener('input', syncUI);
    document.getElementById('lng').addEventListener('input', syncUI);
    document.addEventListener('DOMContentLoaded', syncUI);
    window.addEventListener('resize', syncUI);
  </script>
</body>
</html>

