<?php

declare(strict_types=1);

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

// Replace this placeholder with a fresh random value when preparing a new deployment.
const SETUP_CODE = 'REPLACE_WITH_A_UNIQUE_RANDOM_SETUP_CODE';

$appRoot = realpath(__DIR__.'/../app');
$lockFile = ($appRoot ?: __DIR__.'/../app').'/storage/app/installation.lock';
$error = null;
$success = false;

function envQuote(string $value): string
{
    return '"'.str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', '', ''], $value).'"';
}

if (file_exists($lockFile)) {
    http_response_code(410);
    exit('CargoBridge is already installed. This setup page is disabled.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (! $appRoot || ! file_exists($appRoot.'/vendor/autoload.php')) {
            throw new RuntimeException('The private application files were not found. Extract the upload ZIP in the cargo subdomain folder first.');
        }

        if (! hash_equals(SETUP_CODE, (string) ($_POST['setup_code'] ?? ''))) {
            throw new RuntimeException('The setup code is incorrect.');
        }

        $database = trim((string) ($_POST['database'] ?? ''));
        $dbUser = trim((string) ($_POST['db_user'] ?? ''));
        $dbPassword = (string) ($_POST['db_password'] ?? '');
        $company = trim((string) ($_POST['company'] ?? ''));
        $adminName = trim((string) ($_POST['admin_name'] ?? ''));
        $adminEmail = trim((string) ($_POST['admin_email'] ?? ''));
        $adminPassword = (string) ($_POST['admin_password'] ?? '');
        $adminConfirmation = (string) ($_POST['admin_password_confirmation'] ?? '');

        if (! preg_match('/^[A-Za-z0-9_]+$/', $database) || ! preg_match('/^[A-Za-z0-9_]+$/', $dbUser)) {
            throw new RuntimeException('The database name or username contains unexpected characters.');
        }
        if ($dbPassword === '' || $company === '' || $adminName === '' || ! filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Complete every required field and enter a valid administrator email.');
        }
        if (strlen($adminPassword) < 12 || $adminPassword !== $adminConfirmation) {
            throw new RuntimeException('The administrator passwords must match and contain at least 12 characters.');
        }

        $appKey = 'base64:'.base64_encode(random_bytes(32));
        $env = implode("\n", [
            'APP_NAME='.envQuote('CargoBridge'),
            'APP_ENV=production',
            'APP_KEY='.$appKey,
            'APP_DEBUG=false',
            'APP_URL=https://cargo.techengysolutions.com',
            'APP_LOCALE=en',
            'APP_FALLBACK_LOCALE=en',
            'APP_TIMEZONE=Africa/Accra',
            '',
            'LOG_CHANNEL=stack',
            'LOG_LEVEL=warning',
            '',
            'DB_CONNECTION=mysql',
            'DB_HOST=localhost',
            'DB_PORT=3306',
            'DB_DATABASE='.envQuote($database),
            'DB_USERNAME='.envQuote($dbUser),
            'DB_PASSWORD='.envQuote($dbPassword),
            '',
            'SESSION_DRIVER=database',
            'SESSION_LIFETIME=120',
            'SESSION_ENCRYPT=true',
            'SESSION_SECURE_COOKIE=true',
            'SESSION_SAME_SITE=lax',
            'CACHE_STORE=database',
            'QUEUE_CONNECTION=database',
            '',
            'MAIL_MAILER=log',
            'MAIL_FROM_ADDRESS=notifications@techengysolutions.com',
            'MAIL_FROM_NAME='.envQuote('TechEngy Cargo'),
            'NOTIFICATION_SIMULATION=true',
            'FILESYSTEM_DISK=public',
            '',
        ]);

        if (file_put_contents($appRoot.'/.env', $env, LOCK_EX) === false) {
            throw new RuntimeException('The settings file could not be written. Check the app folder permissions.');
        }
        @chmod($appRoot.'/.env', 0600);
        // Remove any stale cached configuration so Laravel reads the new key.
        @unlink($appRoot.'/bootstrap/cache/config.php');

        require $appRoot.'/vendor/autoload.php';
        $app = require $appRoot.'/bootstrap/app.php';
        $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
        $kernel->bootstrap();

        // This is a dedicated new CargoBridge database. A failed first attempt may
        // leave partial tables, so rebuild the empty schema before creating data.
        Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

        $companyRecord = App\Models\Company::firstOrCreate(
            ['slug' => Illuminate\Support\Str::slug($company)],
            [
                'name' => $company,
                'support_email' => $adminEmail,
                'ghana_office_address' => 'Accra, Ghana',
                'china_warehouse_address' => 'Guangzhou, China',
                'timezone' => 'Africa/Accra',
                'status' => 'active',
            ]
        );

        App\Models\Warehouse::firstOrCreate(
            ['company_id' => $companyRecord->id, 'code' => 'CAN-01'],
            ['name' => 'Guangzhou Warehouse', 'country_code' => 'CN', 'city' => 'Guangzhou', 'timezone' => 'Asia/Shanghai', 'is_active' => true]
        );

        if (App\Models\User::where('email', $adminEmail)->exists()) {
            throw new RuntimeException('An administrator with that email already exists.');
        }

        App\Models\User::create([
            'company_id' => null,
            'name' => $adminName,
            'email' => $adminEmail,
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => Illuminate\Support\Facades\Hash::make($adminPassword),
        ]);

        @mkdir($appRoot.'/storage/app/public', 0775, true);
        @mkdir($appRoot.'/storage/framework/cache/data', 0775, true);
        @mkdir($appRoot.'/storage/framework/sessions', 0775, true);
        @mkdir($appRoot.'/storage/framework/views', 0775, true);
        @chmod($appRoot.'/storage', 0775);
        @chmod($appRoot.'/bootstrap/cache', 0775);
        if (! file_exists(__DIR__.'/storage')) {
            @symlink($appRoot.'/storage/app/public', __DIR__.'/storage');
        }

        Illuminate\Support\Facades\Artisan::call('config:cache');
        Illuminate\Support\Facades\Artisan::call('route:cache');
        Illuminate\Support\Facades\Artisan::call('view:cache');

        file_put_contents($lockFile, 'Installed '.date(DATE_ATOM)."\n", LOCK_EX);
        register_shutdown_function(static function (): void { @unlink(__FILE__); });
        $success = true;
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CargoBridge Setup</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f3f6fa;color:#172235;font-family:Inter,Arial,sans-serif}.page{min-height:100vh;display:grid;place-items:center;padding:24px}.card{width:min(720px,100%);background:#fff;border:1px solid #dfe5ed;border-radius:14px;box-shadow:0 18px 55px rgba(18,35,58,.12);overflow:hidden}.head{padding:25px 28px;background:#0b1728;color:#fff}.head small{color:#79a8ff;font-size:10px;font-weight:800;letter-spacing:1.4px}.head h1{margin:8px 0 5px;font-size:25px}.head p{margin:0;color:#9dacc0;font-size:12px}.body{padding:25px 28px}.notice{padding:12px 14px;margin-bottom:18px;border-radius:8px;font-size:12px;line-height:1.5}.error{background:#fff0f0;color:#b9343b;border:1px solid #f0c1c3}.success{background:#eaf8f2;color:#087653;border:1px solid #bfe4d4}.grid{display:grid;grid-template-columns:1fr 1fr;gap:15px}.full{grid-column:1/-1}label{display:flex;flex-direction:column;gap:6px;font-size:11px;font-weight:700;color:#526075}input{height:42px;border:1px solid #d7dee7;border-radius:7px;padding:0 10px;font-size:13px;outline:none}input:focus{border-color:#6f98e8;box-shadow:0 0 0 3px rgba(37,99,235,.08)}.hint{font-size:10px;color:#8490a1;font-weight:400}.actions{margin-top:22px;padding-top:18px;border-top:1px solid #e5e9ef;display:flex;align-items:center;justify-content:space-between;gap:15px}.actions span{font-size:10px;color:#7d8999}.button{height:43px;border:0;border-radius:7px;padding:0 18px;background:#2563eb;color:#fff;font-size:12px;font-weight:800;cursor:pointer}.button:hover{background:#1d4ed8}.done{text-align:center;padding:28px}.done h2{font-size:21px;margin:0 0 8px}.done p{font-size:12px;color:#69768a;line-height:1.6}.done a{display:inline-flex;align-items:center;height:42px;padding:0 17px;margin-top:10px;background:#2563eb;color:#fff;border-radius:7px;text-decoration:none;font-size:12px;font-weight:800}@media(max-width:620px){.grid{grid-template-columns:1fr}.full{grid-column:auto}.card{border-radius:10px}.head,.body{padding:21px}.actions{align-items:stretch;flex-direction:column}.button{width:100%}}
    </style>
</head>
<body><main class="page"><section class="card">
    <header class="head"><small>TECHENGY CARGO</small><h1>CargoBridge installation</h1><p>Secure one-time setup for cargo.techengysolutions.com</p></header>
    <div class="body">
    <?php if ($success): ?>
        <div class="done"><h2>Installation completed</h2><p>The database, company workspace and administrator account are ready. This setup file has been disabled automatically.</p><a href="/login">Open staff login</a></div>
    <?php else: ?>
        <?php if ($error): ?><div class="notice error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
        <form method="post" autocomplete="off">
            <div class="grid">
                <label class="full">One-time setup code<input name="setup_code" required><span class="hint">Use the code supplied with your deployment instructions.</span></label>
                <label>Database host<input value="localhost" disabled></label>
                <label>Database name<input name="database" value="techengy_cargo" required></label>
                <label>Database username<input name="db_user" value="techengy_cargo_app" required></label>
                <label>Database password<input name="db_password" type="password" required></label>
                <label class="full">Shipping company name<input name="company" value="TechEngy Cargo & Logistics" required></label>
                <label>Administrator full name<input name="admin_name" required></label>
                <label>Administrator email<input name="admin_email" type="email" required></label>
                <label>Administrator password<input name="admin_password" type="password" minlength="12" required><span class="hint">At least 12 characters; do not reuse your DirectAdmin password.</span></label>
                <label>Confirm administrator password<input name="admin_password_confirmation" type="password" minlength="12" required></label>
            </div>
            <div class="actions"><span>Your passwords are submitted only to your own server.</span><button class="button" type="submit">Install CargoBridge</button></div>
        </form>
    <?php endif; ?>
    </div>
</section></main></body>
</html>
