<?php

function new_id() {
  return bin2hex(random_bytes(8));
}

function new_pin() {
  return str_pad(random_int(0, 9999), 4, '0', STR_PAD_LEFT);
}

function access_token() {
  global $auth_url, $client_id, $client_secret;

  // File-based credential cache (server-wide, no session needed)
  $cache_file = sys_get_temp_dir() . '/cartken_access_token.json';
  $token = null;

  // Try to read from cache
  if (file_exists($cache_file)) {
    $cached = @json_decode(file_get_contents($cache_file), true);
    if ($cached && isset($cached['token']) && $cached['expires_at'] > time()) {
      return $cached['token'];
    }
  }

  // Cache miss or expired - acquire new token
  $auth_curl = curl_init();
  curl_setopt_array($auth_curl, array(
    CURLOPT_URL => $auth_url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_ENCODING => '',
    CURLOPT_MAXREDIRS => 10,
    CURLOPT_TIMEOUT => 0,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_POSTFIELDS => 'client_id=' . $client_id . '&client_secret=' . $client_secret . '&grant_type=client_credentials',
    CURLOPT_HTTPHEADER => array(
      'Content-Type: application/x-www-form-urlencoded'
    ),
  ));

  $auth_response = curl_exec($auth_curl);
  if ($auth_response !== false) {
    $auth_data = json_decode($auth_response, true);
    if (isset($auth_data['access_token'])) {
      $token = $auth_data['access_token'];
      $expires_in = $auth_data['expires_in'] ?? 3600;

      // Cache token to file
      $cache_data = [
        'token' => $token,
        'expires_at' => time() + $expires_in - 60  // renew 1 minute before expiry
      ];
      @file_put_contents($cache_file, json_encode($cache_data), LOCK_EX);
    } else {
      error_log('Error: No access token in auth response:' . $auth_response);
    }
  } else {
    error_log('Error: no access token:' . curl_error($auth_curl));
  }
  curl_close($auth_curl);

  return $token;
}

function reset_session() {
  // Clear cached credentials
  $cache_file = sys_get_temp_dir() . '/cartken_access_token.json';
  @unlink($cache_file);
}

function create_webhook_token($secret, $expiry_minutes = 30) {
  $timestamp = time();
  $expiry = $timestamp + ($expiry_minutes * 60);
  $data = $timestamp . '|' . $expiry;
  $signature = hash_hmac('sha256', $data, $secret);
  return base64_encode($data . '|' . $signature);
}

function verify_webhook_token($token, $secret, $max_age_minutes = 30) {
  $decoded = base64_decode($token, true);
  if (!$decoded) return false;

  $parts = explode('|', $decoded);
  if (count($parts) !== 3) return false;

  list($timestamp, $expiry, $signature) = $parts;
  $data = $timestamp . '|' . $expiry;
  $expected_signature = hash_hmac('sha256', $data, $secret);

  if (!hash_equals($signature, $expected_signature)) return false;
  if (time() > (int)$expiry) return false;
  if (time() - (int)$timestamp > ($max_age_minutes * 60)) return false;

  return true;
}

?>
