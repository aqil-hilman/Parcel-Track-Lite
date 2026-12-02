<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
date_default_timezone_set('UTC');
foreach (['logs', 'proofs', 'sessions', 'state'] as $directory) {
    $path = APP_ROOT . '/storage/' . $directory;
    if (!is_dir($path)) {
        @mkdir($path, 0700, true);
    }
}
ini_set('error_log', APP_ROOT . '/storage/logs/php.log');

function technical_error(Throwable $error): string
{
    $reference = bin2hex(random_bytes(6));
    // No request bodies, query parameters, passwords, addresses or stack arguments (P4, P5).
    error_log(json_encode(['reference' => $reference, 'type' => get_class($error),
        'code' => $error->getCode(), 'file' => basename($error->getFile()), 'line' => $error->getLine()]));
    return $reference;
}

$configPath = APP_ROOT . '/config/local.php';
if (!is_file($configPath)) {
    if (PHP_SAPI === 'cli') {
        throw new RuntimeException('Create config/local.php first (scripts/setup.php locally, or scripts/prepare-hosting.php for hosting).');
    }
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>ParcelTrack setup</title><body style="font-family:system-ui;max-width:600px;margin:10vh auto;padding:24px"><h1>ParcelTrack is being prepared</h1><p>The application configuration is not ready. Ask the project owner to complete the setup instructions.</p></body></html>';
    exit;
}
$GLOBALS['app_config'] = require $configPath;
function config(string $name, mixed $default = null): mixed
{
    return $GLOBALS['app_config'][$name] ?? $default;
}

/**
 * True when the visitor reached the site over HTTPS. Shared hosts such as InfinityFree
 * terminate TLS on a front proxy, so PHP may only see port 443 or a forwarded header.
 */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') { return true; }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') { return true; }
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') { return true; }
    return str_contains((string) ($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"');
}

require __DIR__ . '/database.php';
require __DIR__ . '/security.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/retention.php';
require __DIR__ . '/actions.php';
require __DIR__ . '/pages.php';

if (PHP_SAPI !== 'cli') {
    // Turn on only after the free SSL certificate is active, otherwise the site cannot be reached.
    if (config('force_https', false) && !is_https()) {
        if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
            header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
            exit;
        }
        http_response_code(403);
        exit('Use the HTTPS address of this site.');
    }
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self' data:; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; object-src 'none'");
    header('Cache-Control: no-store, private');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=15552000');
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    // Private session folder inside the app (shared hosting has no private /tmp of its own).
    // Garbage collection is enabled because there is no cron job to clean old files.
    $sessionPath = APP_ROOT . '/storage/sessions';
    if (is_dir($sessionPath) && is_writable($sessionPath)) {
        ini_set('session.save_path', $sessionPath);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '50');
        ini_set('session.gc_maxlifetime', '1800');
    }
    session_name((string) config('session_name', 'parceltrack_session'));
    session_set_cookie_params(['lifetime' => 0, 'path' => base_path() . '/',
        'secure' => is_https() || (bool) config('force_https', false),
        'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    if (isset($_SESSION['last_active']) && time() - (int) $_SESSION['last_active'] > 1800) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_active'] = time();
}
