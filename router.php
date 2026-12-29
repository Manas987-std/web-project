<?php // Course Term Project version 16122026
/*
 * Only for PHP's built-in server (php -S localhost:8000 router.php), e.g. for testing without Apache.
 * It does what .htaccess does on Apache: api/... goes to api.php, private folders are blocked.
 */
$path = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('#^/api/(.*)$#', $path, $m)) {
    $_GET['route'] = $m[1];
    require __DIR__ . '/api.php';
    return true;
}
if (preg_match('#^/(includes|logs|uploads|kb)(/|$)#', $path) || preg_match('#(^|/)\.#', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}
if ($path === '/' || $path === '/index.php') {
    require __DIR__ . '/index.php';
    return true;
}
return false;   // a real file under static/: let the built-in server send it
