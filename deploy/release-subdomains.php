<?php

declare(strict_types=1);

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'");

$appRoot = realpath(__DIR__.'/../app');
$domainsRoot = dirname(__DIR__, 2);
$steps = [];
$error = null;

function replaceEnvSetting(string $contents, string $name, string $value): string
{
    $line = $name.'="'.str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', '', ''], $value).'"';
    $pattern = '/^'.preg_quote($name, '/').'=.*$/m';
    return preg_match($pattern, $contents) ? (string) preg_replace($pattern, $line, $contents, 1) : rtrim($contents)."\n{$line}\n";
}

try {
    if (! $appRoot || ! is_file($appRoot.'/vendor/autoload.php')) {
        throw new RuntimeException('The private CargoBridge application was not found.');
    }

    $portals = [
        'control.techengysolutions.com',
        'freight.techengysolutions.com',
        'track.techengysolutions.com',
    ];
    foreach ($portals as $domain) {
        if (! is_file($domainsRoot.'/'.$domain.'/public_html/index.php') || ! is_file($domainsRoot.'/'.$domain.'/public_html/build/manifest.json')) {
            throw new RuntimeException("The public files for {$domain} are missing. Extract the subdomain release ZIP from the DirectAdmin domains folder.");
        }
    }
    $steps[] = 'Verified the three DirectAdmin subdomain folders and frontend assets';

    $envFile = $appRoot.'/.env';
    $env = is_file($envFile) ? (string) file_get_contents($envFile) : '';
    foreach ([
        'APP_URL' => 'https://control.techengysolutions.com',
        'SESSION_DOMAIN' => '.techengysolutions.com',
        'SESSION_SECURE_COOKIE' => 'true',
        'SESSION_SAME_SITE' => 'lax',
        'PORTAL_OWNER_DOMAIN' => 'control.techengysolutions.com',
        'PORTAL_STAFF_DOMAIN' => 'freight.techengysolutions.com',
        'PORTAL_CUSTOMER_DOMAIN' => 'track.techengysolutions.com',
        'PORTAL_LEGACY_DOMAIN' => 'cargo.techengysolutions.com',
    ] as $name => $value) {
        $env = replaceEnvSetting($env, $name, $value);
    }
    if (file_put_contents($envFile, $env, LOCK_EX) === false) {
        throw new RuntimeException('The application environment could not be updated.');
    }
    @chmod($envFile, 0600);
    $steps[] = 'Enabled secure login sessions across all CargoBridge subdomains';

    foreach (glob($appRoot.'/bootstrap/cache/*.php') ?: [] as $file) { @unlink($file); }
    foreach (glob($appRoot.'/storage/framework/views/*.php') ?: [] as $file) { @unlink($file); }

    require $appRoot.'/vendor/autoload.php';
    $app = require $appRoot.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
    Illuminate\Support\Facades\Artisan::call('optimize:clear');
    $steps[] = 'Updated the application routes and database without deleting existing data';

    foreach (['owner.dashboard', 'staff.login', 'customer.login', 'tracking.home'] as $routeName) {
        if (! Illuminate\Support\Facades\Route::has($routeName)) {
            throw new RuntimeException("The required {$routeName} portal route is unavailable.");
        }
    }
    $steps[] = 'Verified owner, shipping staff and customer portal routes';

    file_put_contents($appRoot.'/storage/app/subdomain-release.lock', 'Released '.date(DATE_ATOM)."\n", LOCK_EX);
    register_shutdown_function(static function (): void { @unlink(__FILE__); });
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CargoBridge Subdomain Release</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f3f6fa;color:#172235;font-family:Arial,sans-serif}.card{width:min(650px,100%);padding:30px;background:#fff;border:1px solid #dfe5ed;border-radius:13px;box-shadow:0 18px 55px rgba(18,35,58,.12)}.icon{width:52px;height:52px;margin:0 auto 14px;display:grid;place-items:center;border-radius:50%;background:#e8f7f1;color:#087653;font-size:24px;font-weight:800}.error .icon{background:#fff0f0;color:#c0373e}h1{text-align:center;font-size:22px;margin:0 0 8px}p{text-align:center;color:#69768a;font-size:13px;line-height:1.6}.steps{margin:20px 0;padding:0;list-style:none;border:1px solid #e2e7ee;border-radius:8px}.steps li{padding:10px 12px;border-bottom:1px solid #e8ecf1;font-size:12px}.steps li:last-child{border:0}.steps li:before{content:'✓';color:#087653;font-weight:800;margin-right:8px}.message{padding:12px;background:#fff0f0;color:#b9343b;border:1px solid #f0c1c3;border-radius:8px;font-size:12px}a{display:flex;align-items:center;justify-content:center;width:max-content;height:42px;padding:0 18px;margin:18px auto 0;background:#2563eb;color:#fff;border-radius:7px;text-decoration:none;font-size:12px;font-weight:800}</style></head><body><main class="card <?= $error ? 'error' : '' ?>"><div class="icon"><?= $error ? '!' : '✓' ?></div><h1><?= $error ? 'Subdomain release could not finish' : 'Three CargoBridge portals are ready' ?></h1><p><?= $error ? 'The release stopped safely. The exact issue is shown below.' : 'Owner, shipping-company staff and customer experiences now use separate secure addresses.' ?></p><?php if($steps):?><ul class="steps"><?php foreach($steps as $step):?><li><?=htmlspecialchars($step,ENT_QUOTES,'UTF-8')?></li><?php endforeach;?></ul><?php endif;?><?php if($error):?><div class="message"><?=htmlspecialchars($error,ENT_QUOTES,'UTF-8')?></div><?php else:?><a href="https://control.techengysolutions.com/login">Open owner portal</a><?php endif;?></main></body></html>
