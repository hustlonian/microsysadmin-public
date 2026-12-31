<?php
declare(strict_types=1);

use SysAdmin\Csrf;

require __DIR__ . '/store.php';
require __DIR__ . '/Csrf.php';
require __DIR__ . '/TotpService.php';

function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path): string { return '/' . $path; }
function config_value(string $key, string $default): string { return $default; }
function redirectTo(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}
function reject(int $status): never
{
    http_response_code($status);
    exit('Request unavailable.');
}

if (!is_file(__DIR__ . '/config.php') || !is_readable(__DIR__ . '/config.php')) {
    reject(503);
}
$config = require __DIR__ . '/config.php';
$local = PHP_SAPI === 'cli-server' && $_SERVER['REMOTE_ADDR'] === '127.0.0.1';
if (!$local && (($_SERVER['HTTPS'] ?? '') !== 'on' || $_SERVER['HTTP_HOST'] !== 'microsysadmin.com')) {
    reject(403);
}
if (!preg_match('/^[A-Z2-7]{32}$/D', $config['totp']) || trim($config['owner']) === ''
    || !password_get_info($config['hash'])['algo']) {
    reject(503);
}
$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
$method = $_SERVER['REQUEST_METHOD'];
$routes = ['/' => ['GET'], '/login' => ['GET', 'POST'], '/dashboard' => ['GET'],
           '/check' => ['POST'], '/logout' => ['POST']];
if (!isset($routes[$path])) {
    reject(404);
}
if (!in_array($method, $routes[$path], true)) {
    reject(405);
}
session_name($local ? 'msaLocal' : '__Host-msa');
if (!session_start(['save_handler' => 'files', 'save_path' => __DIR__ . '/sessions',
    'use_only_cookies' => 1, 'use_strict_mode' => 1, 'cookie_httponly' => 1,
    'cookie_path' => '/', 'cookie_domain' => '', 'cookie_secure' => !$local, 'cookie_samesite' => 'Strict'])) {
    reject(503);
}
$binding = hash('sha256', serialize([$config['owner'], $config['hash'], $config['totp']]));
if (($_SESSION['binding'] ?? '') !== $binding || ($_SESSION['deadline'] ?? 0) <= time()) {
    $_SESSION = ['binding' => $binding, 'deadline' => time() + 900];
}
if ($method === 'POST' && !Csrf::valid($_POST['_csrf'] ?? null)) {
    reject(419);
}
$signedIn = !empty($_SESSION['owner']);
if ($path === '/' || ($path === '/login' && $signedIn)) {
    redirectTo($signedIn ? '/dashboard' : '/login');
}
if ($path !== '/login' && !$signedIn) {
    redirectTo('/login');
}
if ($path === '/logout') {
    $_SESSION = [];
    session_destroy();
    audit(connection($config), 'Owner signed out');
    redirectTo('/login');
}
$db = connection($config);
if ($path === '/login') {
    $sharedHosting = true;
    $error = '';
    $mfaRequired = !empty($_SESSION['challenge']);
    if ($method === 'POST') {
        if (verifyFactor($db, $config, $mfaRequired)) {
            if (!session_regenerate_id(true)) {
                reject(503);
            }
            $_SESSION = ['binding' => $binding, 'deadline' => time() + ($mfaRequired ? 900 : 180),
                'challenge' => !$mfaRequired, 'owner' => $mfaRequired];
            redirectTo($mfaRequired ? '/dashboard' : '/login');
        }
        $error = 'Sign-in failed. Check your details or try again later.';
    }
    require __DIR__ . '/login.php';
    exit;
}
$_SESSION['deadline'] = time() + 900;
if ($path === '/check') {
    $db->beginTransaction();
    if ($db->exec('UPDATE msa_owner SET requested=UTC_TIMESTAMP() WHERE id=1 AND requested IS NULL')) {
        audit($db, 'Owner requested a health check');
    }
    $db->commit();
    redirectTo('/dashboard');
}
$status = $db->query('SELECT requested,checked FROM msa_owner WHERE id=1')->fetch();
if (!$status) {
    reject(503);
}
$events = $db->query('SELECT action,occurred FROM msa_events ORDER BY id DESC LIMIT 10');
require __DIR__ . '/dashboard.php';
