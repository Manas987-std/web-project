<?php // Course Term Project version 16122026
/*
 * MAIN WEB PAGE. It sends the HTML5 page shell; JavaScript (static/js) then builds each screen and talks to
 * api.php asynchronously with fetch(). Every time this page is loaded, one line is added to the visit log
 * logs/visits.log (a plain text file) with the current timestamp, the username and the browser's user agent.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/helpers.php';

/* ---------- visit log: timestamp | username | user agent ---------- */
start_session();
$username = $_SESSION['username'] ?? 'guest';                                  // 'guest' when nobody is signed in
$agent = str_replace(["\r", "\n", "\t"], ' ', (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));
$line = date('Y-m-d H:i:s') . ' UTC | ' . $username . ' | ' . mb_substr($agent, 0, 500) . PHP_EOL;
if (!is_dir(LOG_DIR)) @mkdir(LOG_DIR, 0775, true);
@file_put_contents(LOG_DIR . '/visits.log', $line, FILE_APPEND | LOCK_EX);
session_write_close();

/* ---------- security headers ---------- */
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; "
     . "media-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
if (PRODUCTION) header('Strict-Transport-Security: max-age=31536000');
// added to file links so browsers always load the newest CSS / JS (changes whenever a file is updated)
$v = max(array_map('filemtime', array_merge(glob(__DIR__ . '/static/css/*.css'), glob(__DIR__ . '/static/js/*.js'))));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="University of Sargodha Hostel Portal – mess attendance, billing, rooms and complaints.">
  <meta name="theme-color" content="#0b1b3a">
  <title>Hostel Portal – University of Sargodha</title>
  <link rel="icon" href="static/assets/University_Logo_transparent.png">
  <link rel="stylesheet" href="static/css/app.css?v=<?= $v ?>">
</head>
<body>
  <a class="skip" href="#content">Skip to main content</a>
  <div id="root" aria-live="polite"><div class="auth-main" style="min-height:100vh"><p>Loading the hostel portal…</p></div></div>
  <div class="toasts" id="toasts" aria-live="polite" aria-atomic="false"></div>

  <!-- HTML5 audio: a short chime after signing in and when a new notification arrives -->
  <audio id="chime" preload="auto">
    <source src="static/media/chime.ogg" type="audio/ogg">
    <source src="static/media/chime.m4a" type="audio/mp4">
  </audio>

  <noscript><p style="padding:24px">The hostel portal needs JavaScript. Please enable it in your browser.</p></noscript>
  <script src="static/js/validate.js?v=<?= $v ?>"></script>
  <script src="static/js/ui.js?v=<?= $v ?>"></script>
  <script src="static/js/pages.js?v=<?= $v ?>"></script>
  <script src="static/js/app.js?v=<?= $v ?>"></script>
</body>
</html>
