<?php
// Upload to spanhaul.techengysolutions.com/public_html/fix-freight.php
// Visit https://spanhaul.techengysolutions.com/fix-freight.php
// It will fix freight.techengysolutions.com placeholder
header('Content-Type: text/html; charset=utf-8');
echo "<h2>Fixing freight subdomain...</h2><pre>";
$domainsRoot = dirname(__DIR__, 2);
if (!is_dir($domainsRoot)) $domainsRoot = $_SERVER['HOME'] . '/domains';
$freight = $domainsRoot . '/freight.techengysolutions.com/public_html';
$spanhaulApp = $domainsRoot . '/spanhaul.techengysolutions.com/app';
$spanhaulPublic = $spanhaulApp . '/public';

echo "Domains root: $domainsRoot\n";
echo "Freight: $freight\n";

if (!is_dir($freight)) {
    echo "FAIL: freight folder not found. Create subdomain freight in DirectAdmin first.\n";
    exit;
}

// Remove placeholder
@unlink($freight . '/index.html');
@unlink($freight . '/index.htm');
echo "Removed placeholder\n";

// Create index.php
$indexPhp = <<<'INDEX'
<?php
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
define('LARAVEL_START', microtime(true));
$possible = [
    __DIR__ . '/../../spanhaul.techengysolutions.com/app',
    __DIR__ . '/../../cargo.techengysolutions.com/app',
    __DIR__ . '/../app',
    dirname(__DIR__, 2) . '/spanhaul.techengysolutions.com/app',
];
$appRoot = null;
foreach ($possible as $p) {
    if (is_dir($p) && is_file($p . '/vendor/autoload.php')) { $appRoot = realpath($p); break; }
}
if (!$appRoot) { http_response_code(503); echo "App not found"; exit; }
if (file_exists($maintenance = $appRoot.'/storage/framework/maintenance.php')) { require $maintenance; }
require $appRoot.'/vendor/autoload.php';
/** @var Application $app */
$app = require_once $appRoot.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
INDEX;

file_put_contents($freight . '/index.php', $indexPhp);
echo "Created index.php\n";

// .htaccess
$htaccess = "<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule ^ index.php [L]\n</IfModule>\n";
if (!is_file($freight . '/.htaccess')) {
    file_put_contents($freight . '/.htaccess', $htaccess);
    echo "Created .htaccess\n";
}

// Copy build
$buildSrc = $spanhaulApp . '/public/build';
if (!is_dir($buildSrc)) $buildSrc = __DIR__ . '/build';
if (is_dir($buildSrc)) {
    exec("rm -rf " . escapeshellarg($freight . '/build') . " && cp -r " . escapeshellarg($buildSrc) . " " . escapeshellarg($freight . '/build'), $out, $code);
    echo $code===0 ? "Copied build\n" : "FAIL copy build\n";
    exec("cp -r " . escapeshellarg($spanhaulApp . '/public/fonts') . " " . escapeshellarg($freight . '/fonts') . " 2>&1");
    exec("cp -r " . escapeshellarg($spanhaulApp . '/public/images') . " " . escapeshellarg($freight . '/images') . " 2>&1");
    echo "Copied fonts/images\n";
} else {
    echo "Build source not found at $buildSrc\n";
}

echo "\nDONE\n";
echo "</pre><h3><a href='https://freight.techengysolutions.com/login'>Open freight login now</a></h3>";
