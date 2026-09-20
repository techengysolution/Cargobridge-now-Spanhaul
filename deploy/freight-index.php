<?php
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
define('LARAVEL_START', microtime(true));

// Try multiple possible app locations (DirectAdmin structure)
$possible = [
    __DIR__ . '/../../spanhaul.techengysolutions.com/app',
    __DIR__ . '/../../cargo.techengysolutions.com/app',
    __DIR__ . '/../app',
    dirname(__DIR__, 2) . '/spanhaul.techengysolutions.com/app',
    dirname(__DIR__) . '/app',
];
$appRoot = null;
foreach ($possible as $p) {
    if (is_dir($p) && is_file($p . '/vendor/autoload.php')) {
        $appRoot = realpath($p);
        break;
    }
}
if (!$appRoot) {
    http_response_code(503);
    echo "App not found. Tried:<br>" . implode("<br>", $possible);
    exit;
}
if (file_exists($maintenance = $appRoot.'/storage/framework/maintenance.php')) {
    require $maintenance;
}
require $appRoot.'/vendor/autoload.php';
/** @var Application $app */
$app = require_once $appRoot.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
