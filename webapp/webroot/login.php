<?php
// Minimal password-only login with cookie-based session
$env = parse_ini_file(__DIR__ . '/../.env');
$login_required = isset($env['UI_REQUIRE_LOGIN']) ? (int)$env['UI_REQUIRE_LOGIN'] !== 0 : false;
$login_password = $env['UI_PASSWORD'] ?? '';

// Determine redirect target (default: index.php)
$redirect = $_GET['redirect'] ?? $_POST['redirect'] ?? 'index.php';
// Basic safety: prevent external redirects
if (preg_match('#^https?://#i', $redirect)) {
  $redirect = 'index.php';
}

// Use a dedicated session for UI auth to avoid conflicts with API sessions
session_name('AQSAuth');
session_start();

// Handle logout
if (isset($_GET['logout'])) {
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
  }
  session_destroy();
  header('Location: index.php');
  exit;
}

// If login not required, or already authenticated, go to redirect target immediately
if (!$login_required || (!empty($_SESSION['is_authenticated']) && $_SESSION['is_authenticated'] === true)) {
  header('Location: ' . $redirect);
  exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $pw = $_POST['password'] ?? '';
  if ($login_password !== '' && hash_equals($login_password, $pw)) {
    $_SESSION['is_authenticated'] = true;
    // Keep session cookie settings modestly secure
    $cookieParams = session_get_cookie_params();
    setcookie(session_name(), session_id(), [
      'expires' => 0,
      'path' => $cookieParams['path'],
      'domain' => $cookieParams['domain'],
      'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
      'httponly' => true,
      'samesite' => 'Lax',
    ]);
    header('Location: ' . $redirect);
    exit;
  } else {
    $error = 'Falsches Passwort.';
  }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login</title>
  <link rel="shortcut icon" type="image/x-icon" href="robot.svg" />
  <link rel="stylesheet" href="style.css" type="text/css">
  <style>
    .login-box { max-width: 420px; margin: 10vh auto; padding: 24px; border: 1px solid #ccc; border-radius: 8px; background: #fff; }
    .login-box h1 { margin-top: 0; font-size: 20px; }
    .login-box form { display: flex; flex-direction: column; gap: 12px; }
    .login-box input[type="password"] { padding: 10px; font-size: 16px; }
    .login-box button { padding: 10px; font-size: 16px; cursor: pointer; }
    .error { color: #b00020; margin-bottom: 8px; }
  </style>
</head>
<body>
  <div class="login-box">
    <h1>Anmeldung</h1>
    <?php if ($error): ?>
      <div class="error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>
    <form method="post" action="login.php">
      <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8'); ?>">
      <label for="password">Passwort</label>
      <input id="password" name="password" type="password" autocomplete="current-password" autofocus required>
      <button type="submit">Einloggen</button>
    </form>
  </div>
</body>
</html>
