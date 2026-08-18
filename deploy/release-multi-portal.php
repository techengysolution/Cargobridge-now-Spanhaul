<?php

declare(strict_types=1);

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");

$appRoot = realpath(__DIR__.'/../app');
$steps = [];
$error = null;

try {
    if (! $appRoot || ! is_file($appRoot.'/vendor/autoload.php')) {
        throw new RuntimeException('The private CargoBridge application folder was not found.');
    }
    if (! is_file($appRoot.'/database/migrations/2026_08_17_000200_create_multi_portal_access.php')
        || ! is_file($appRoot.'/database/migrations/2026_08_17_000300_create_whatsapp_integration_tables.php')
        || ! is_file($appRoot.'/database/migrations/2026_08_17_000400_create_loading_schedules.php')) {
        throw new RuntimeException('A portal, WhatsApp or loading-schedule migration was not uploaded. Extract the release ZIP again.');
    }

    foreach (glob($appRoot.'/bootstrap/cache/*.php') ?: [] as $file) { @unlink($file); }
    foreach (glob($appRoot.'/storage/framework/views/*.php') ?: [] as $file) { @unlink($file); }
    $steps[] = 'Cleared the previous route and configuration caches';

    require $appRoot.'/vendor/autoload.php';
    $app = require $appRoot.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
    $steps[] = 'Updated the database for portals, WhatsApp and loading schedules';

    if (! Illuminate\Support\Facades\Schema::hasTable('customer_access_codes')) {
        throw new RuntimeException('The customer portal table was not created.');
    }
    $owner = App\Models\User::where('role', 'system_admin')->first();
    if (! $owner) {
        throw new RuntimeException('The platform-owner account could not be assigned.');
    }
    $steps[] = 'Assigned the existing account to the platform-owner portal';

    if (! Illuminate\Support\Facades\Route::has('owner.dashboard')
        || ! Illuminate\Support\Facades\Route::has('customer.login')
        || ! Illuminate\Support\Facades\Route::has('owner.integrations.whatsapp')
        || ! Illuminate\Support\Facades\Route::has('webhooks.whatsapp.receive')
        || ! Illuminate\Support\Facades\Route::has('schedules.index')) {
        throw new RuntimeException('The portal, WhatsApp connector or loading-schedule routes are not available.');
    }
    if (! is_file(public_path('build/manifest.json'))) {
        throw new RuntimeException('The new compiled interface was not found in public_html/build.');
    }
    $steps[] = 'Verified the owner, shipping staff, customer and WhatsApp portals';

    Illuminate\Support\Facades\Artisan::call('optimize:clear');
    $steps[] = 'Release caches cleared successfully';

    file_put_contents($appRoot.'/storage/app/multi-portal-release.lock', 'Released '.date(DATE_ATOM)."\n", LOCK_EX);
    register_shutdown_function(static function (): void { @unlink(__FILE__); });
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CargoBridge Multi-Portal Release</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f3f6fa;color:#172235;font-family:Arial,sans-serif}.card{width:min(620px,100%);padding:30px;background:#fff;border:1px solid #dfe5ed;border-radius:13px;box-shadow:0 18px 55px rgba(18,35,58,.12)}.icon{width:52px;height:52px;margin:0 auto 14px;display:grid;place-items:center;border-radius:50%;background:#e8f7f1;color:#087653;font-size:24px;font-weight:800}.error .icon{background:#fff0f0;color:#c0373e}h1{text-align:center;font-size:22px;margin:0 0 8px}p{text-align:center;color:#69768a;font-size:13px;line-height:1.6;margin:0 0 18px}.steps{margin:20px 0;padding:0;list-style:none;border:1px solid #e2e7ee;border-radius:8px}.steps li{padding:10px 12px;border-bottom:1px solid #e8ecf1;font-size:12px;color:#4c5a6f}.steps li:last-child{border:0}.steps li:before{content:'✓';color:#087653;font-weight:800;margin-right:8px}.message{padding:12px;background:#fff0f0;color:#b9343b;border:1px solid #f0c1c3;border-radius:8px;font-size:12px;line-height:1.5}a{display:flex;align-items:center;justify-content:center;width:max-content;height:42px;padding:0 18px;margin:18px auto 0;background:#2563eb;color:#fff;border-radius:7px;text-decoration:none;font-size:12px;font-weight:800}</style></head><body><main class="card <?= $error ? 'error' : '' ?>"><div class="icon"><?= $error ? '!' : '✓' ?></div><h1><?= $error ? 'Release could not finish' : 'Portals and WhatsApp connector are ready' ?></h1><p><?= $error ? 'The release stopped safely. The exact issue is shown below.' : 'CargoBridge now separates platform ownership, shipping-company operations and customer access, with a secure Meta connection page.' ?></p><?php if($steps):?><ul class="steps"><?php foreach($steps as $step):?><li><?=htmlspecialchars($step,ENT_QUOTES,'UTF-8')?></li><?php endforeach;?></ul><?php endif;?><?php if($error):?><div class="message"><?=htmlspecialchars($error,ENT_QUOTES,'UTF-8')?></div><?php else:?><a href="/owner/integrations/whatsapp">Open WhatsApp connection</a><?php endif;?></main></body></html>
