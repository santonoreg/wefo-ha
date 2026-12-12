<?php
// Router for PHP's built-in web server (php -S ... router.php).
//  - Only the Supervisor's ingress proxy (172.30.32.2) and the container itself may connect: the app has no login of its own,
//    Home Assistant's login is the gate. (WEFO_ALLOW_ANY=1 lifts this for local development.)
//  - Serves index.html at "/", static files as they are, runs the api/*.php endpoints, hides libraries and dotfiles.
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($ip, ['172.30.32.2', '127.0.0.1', '::1'], true) && getenv('WEFO_ALLOW_ANY') !== '1') {
    http_response_code(403);
    exit('Forbidden');
}
$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if ($path === '' || $path === '/') {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    readfile(__DIR__ . '/index.html');
    return true;
}
$file = realpath(__DIR__ . $path);
$root = realpath(__DIR__);
if ($file === false || $root === false || strncmp($file, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) !== 0 || !is_file($file)
    || preg_match('#(^|/)\.|_lib\.php$|(^|/)(router|index|db)\.php$|^/(tools|data)/#', $path)) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":"Not found"}';
    return true;
}
return false;   // let the built-in server serve the file / run the script
