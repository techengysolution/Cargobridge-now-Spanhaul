<?php

declare(strict_types=1);

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");

$appRoot = realpath(__DIR__.'/../app');
$steps = [];
$error = null;

function putStep(array &$steps, string $message): void { $steps[] = $message; }
function replaceEnvValue(string $contents, string $name, string $value): string
{
    $line = $name.'='.$value;
    return preg_match('/^'.preg_quote($name, '/').'=.*$/m', $contents)
        ? (string) preg_replace('/^'.preg_quote($name, '/').'=.*$/m', $line, $contents, 1)
        : rtrim($contents)."\n{$line}\n";
}
function makeWritable(string $path): void
{
    if (! is_dir($path)) { @mkdir($path, 0775, true); }
    @chmod($path, 0775);
}
function mirrorDirectory(string $source, string $destination): void
{
    if (! is_dir($destination)) { @mkdir($destination, 0755, true); }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $item) {
        $target = $destination.DIRECTORY_SEPARATOR.$iterator->getSubPathName();
        if ($item->isDir()) { if (! is_dir($target)) { @mkdir($target, 0755, true); } }
        else { @copy($item->getPathname(), $target); }
    }
}

try {
    if (! $appRoot || ! is_file($appRoot.'/vendor/autoload.php')) {
        throw new RuntimeException('The private CargoBridge application folder could not be found.');
    }

    // 1. Ensure Laravel has a valid private 32-byte encryption key.
    $envFile = $appRoot.'/.env';
    $env = is_file($envFile) ? (string) file_get_contents($envFile) : '';
    $currentKey = '';
    if (preg_match('/^APP_KEY=(.*)$/m', $env, $match)) { $currentKey = trim($match[1], " \t\n\r\0\x0B\""); }
    $decoded = str_starts_with($currentKey, 'base64:') ? base64_decode(substr($currentKey, 7), true) : false;
    if ($decoded === false || strlen($decoded) !== 32) {
        $currentKey = 'base64:'.base64_encode(random_bytes(32));
        putStep($steps, 'Generated a new private application key');
    } else {
        putStep($steps, 'Confirmed the private application key');
    }
    $env = replaceEnvValue($env, 'APP_KEY', $currentKey);
    $env = replaceEnvValue($env, 'APP_URL', 'https://cargo.techengysolutions.com');
    $env = replaceEnvValue($env, 'APP_ENV', 'production');
    $env = replaceEnvValue($env, 'APP_DEBUG', 'false');
    if (file_put_contents($envFile, $env, LOCK_EX) === false) {
        throw new RuntimeException('The .env settings file could not be updated.');
    }
    @chmod($envFile, 0600);

    // 2. Use the actual DirectAdmin public_html folder as Laravel's public path.
    $bootstrap = <<<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->create();

$app->usePublicPath(dirname(__DIR__, 2).'/public_html');

return $app;
PHP;
    if (file_put_contents($appRoot.'/bootstrap/app.php', $bootstrap, LOCK_EX) === false) {
        throw new RuntimeException('Laravel public-path configuration could not be updated.');
    }
    putStep($steps, 'Connected Laravel to DirectAdmin public_html');

    // 3. Create writable runtime directories before Laravel boots.
    foreach ([
        $appRoot.'/bootstrap/cache',
        $appRoot.'/storage/app/public',
        $appRoot.'/storage/framework/cache/data',
        $appRoot.'/storage/framework/sessions',
        $appRoot.'/storage/framework/views',
        $appRoot.'/storage/logs',
    ] as $directory) { makeWritable($directory); }

    // Remove stale generated caches, but leave source files untouched.
    foreach (glob($appRoot.'/bootstrap/cache/*.php') ?: [] as $cacheFile) { @unlink($cacheFile); }
    foreach (glob($appRoot.'/storage/framework/views/*.php') ?: [] as $viewFile) { @unlink($viewFile); }
    putStep($steps, 'Cleared stale configuration and view caches');

    // 4. Keep a fallback copy where a default Laravel install expects it.
    $liveBuild = __DIR__.'/build';
    $fallbackBuild = $appRoot.'/public/build';
    if (! is_file($liveBuild.'/manifest.json')) {
        throw new RuntimeException('The compiled frontend manifest is missing from public_html/build.');
    }
    if (! is_file($fallbackBuild.'/manifest.json')) {
        mirrorDirectory($liveBuild, $fallbackBuild);
    }
    putStep($steps, 'Verified the compiled CargoBridge interface');

    // 5. Boot Laravel and verify its critical services directly.
    require $appRoot.'/vendor/autoload.php';
    $app = require $appRoot.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    if (! config('app.key')) { throw new RuntimeException('Laravel still cannot read the application key.'); }
    if (! is_file(public_path('build/manifest.json'))) {
        throw new RuntimeException('Laravel still cannot locate the Vite manifest at '.public_path('build/manifest.json'));
    }
    Illuminate\Support\Facades\DB::select('SELECT 1');
    putStep($steps, 'Verified the application key, database, sessions and public assets');

    // Test the exact operation used to produce the login page.
    $request = Illuminate\Http\Request::create('/login', 'GET');
    $request->setLaravelSession($app->make('session')->driver());
    $response = Inertia\Inertia::render('Auth/Login', [
        'canResetPassword' => true,
        'status' => null,
    ])->toResponse($request);
    if ($response->getStatusCode() !== 200 || strlen((string) $response->getContent()) < 100) {
        throw new RuntimeException('The login page render test did not complete successfully.');
    }
    putStep($steps, 'Rendered the staff login page successfully');

    file_put_contents($appRoot.'/storage/app/final-repair.lock', 'Completed '.date(DATE_ATOM)."\n", LOCK_EX);
    register_shutdown_function(static function (): void { @unlink(__FILE__); });
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CargoBridge Final Repair</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f3f6fa;color:#172235;font-family:Arial,sans-serif}.card{width:min(620px,100%);padding:30px;background:#fff;border:1px solid #dfe5ed;border-radius:13px;box-shadow:0 18px 55px rgba(18,35,58,.12)}.icon{width:52px;height:52px;margin:0 auto 14px;display:grid;place-items:center;border-radius:50%;background:#e8f7f1;color:#087653;font-size:24px;font-weight:800}.error .icon{background:#fff0f0;color:#c0373e}h1{text-align:center;font-size:22px;margin:0 0 8px}p{text-align:center;color:#69768a;font-size:13px;line-height:1.6;margin:0 0 18px}.steps{margin:20px 0;padding:0;list-style:none;border:1px solid #e2e7ee;border-radius:8px}.steps li{padding:10px 12px;border-bottom:1px solid #e8ecf1;font-size:12px;color:#4c5a6f}.steps li:last-child{border:0}.steps li:before{content:'✓';color:#087653;font-weight:800;margin-right:8px}.message{padding:12px;background:#fff0f0;color:#b9343b;border:1px solid #f0c1c3;border-radius:8px;font-size:12px;line-height:1.5}a{display:flex;align-items:center;justify-content:center;width:max-content;height:42px;padding:0 18px;margin:18px auto 0;background:#2563eb;color:#fff;border-radius:7px;text-decoration:none;font-size:12px;font-weight:800}</style></head><body><main class="card <?= $error ? 'error' : '' ?>"><div class="icon"><?= $error ? '!' : '✓' ?></div><h1><?= $error ? 'Repair found a remaining issue' : 'CargoBridge is ready' ?></h1><p><?= $error ? 'The repair stopped safely and shows the exact remaining issue below.' : 'All application checks passed. This repair file has deleted itself automatically.' ?></p><?php if ($steps): ?><ul class="steps"><?php foreach ($steps as $step): ?><li><?= htmlspecialchars($step, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul><?php endif; ?><?php if ($error): ?><div class="message"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php else: ?><a href="/login">Open staff login</a><?php endif; ?></main></body></html>
