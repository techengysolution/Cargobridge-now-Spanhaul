<?php

declare(strict_types=1);

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");

$appRoot = realpath(__DIR__.'/../app');
$error = null;

try {
    if (! $appRoot || ! is_file($appRoot.'/.env')) {
        throw new RuntimeException('The CargoBridge settings file was not found.');
    }

    $envFile = $appRoot.'/.env';
    $contents = file_get_contents($envFile);
    if ($contents === false) {
        throw new RuntimeException('The CargoBridge settings file could not be read.');
    }

    $newKey = 'base64:'.base64_encode(random_bytes(32));
    if (preg_match('/^APP_KEY=.*$/m', $contents)) {
        $contents = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$newKey, $contents, 1);
    } else {
        $contents .= "\nAPP_KEY={$newKey}\n";
    }

    if (file_put_contents($envFile, $contents, LOCK_EX) === false) {
        throw new RuntimeException('The CargoBridge settings file could not be updated.');
    }
    @chmod($envFile, 0600);

    // Force Laravel to read the new key instead of an old cached configuration.
    @unlink($appRoot.'/bootstrap/cache/config.php');
    @unlink($appRoot.'/bootstrap/cache/packages.php');
    @unlink($appRoot.'/bootstrap/cache/services.php');

    register_shutdown_function(static function (): void { @unlink(__FILE__); });
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CargoBridge Repair</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f3f6fa;color:#172235;font-family:Arial,sans-serif}.card{width:min(520px,100%);padding:30px;background:#fff;border:1px solid #dfe5ed;border-radius:13px;box-shadow:0 18px 55px rgba(18,35,58,.12);text-align:center}.icon{width:52px;height:52px;margin:0 auto 14px;display:grid;place-items:center;border-radius:50%;background:#e8f7f1;color:#087653;font-size:24px;font-weight:800}.error .icon{background:#fff0f0;color:#c0373e}h1{font-size:22px;margin:0 0 8px}p{color:#69768a;font-size:13px;line-height:1.6;margin:0 0 18px}a{display:inline-flex;align-items:center;height:42px;padding:0 18px;background:#2563eb;color:#fff;border-radius:7px;text-decoration:none;font-size:12px;font-weight:800}</style></head><body><main class="card <?= $error ? 'error' : '' ?>"><div class="icon"><?= $error ? '!' : '✓' ?></div><h1><?= $error ? 'Repair could not finish' : 'CargoBridge repaired' ?></h1><p><?= htmlspecialchars($error ?: 'A new private application key was generated and the old configuration cache was cleared. This repair page has deleted itself.', ENT_QUOTES, 'UTF-8') ?></p><?php if (! $error): ?><a href="/login">Open staff login</a><?php endif; ?></main></body></html>
