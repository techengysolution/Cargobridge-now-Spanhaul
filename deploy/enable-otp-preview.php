<?php

declare(strict_types=1);
/*
 * CargoBridge one-time switch: show customer login codes on screen (test mode).
 * Upload to cargo.techengysolutions.com/public_html, open in browser, it
 * enables CUSTOMER_OTP_PREVIEW=true, clears the config cache, shows the PHP
 * path + cron command for DirectAdmin, then deletes itself.
 */

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");

$appRoot = realpath(__DIR__.'/../app');
$error = null;
$phpCli = null;

try {
    if (! $appRoot || ! is_file($appRoot.'/.env')) {
        throw new RuntimeException('The CargoBridge settings file was not found. Upload this file to the cargo subdomain public_html folder.');
    }

    $envFile = $appRoot.'/.env';
    $contents = file_get_contents($envFile);
    if ($contents === false) {
        throw new RuntimeException('The CargoBridge settings file could not be read.');
    }

    $set = static function (string &$contents, string $key, string $value): void {
        $line = $key.'='.$value;
        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
        if (preg_match($pattern, $contents)) {
            $contents = preg_replace($pattern, $line, $contents, 1);
        } else {
            $contents = rtrim($contents)."\n".$line."\n";
        }
    };

    $set($contents, 'CUSTOMER_OTP_PREVIEW', 'true');
    $set($contents, 'NOTIFICATION_SIMULATION', 'true');

    if (file_put_contents($envFile, $contents, LOCK_EX) === false) {
        throw new RuntimeException('The CargoBridge settings file could not be updated.');
    }
    @chmod($envFile, 0600);

    // Force Laravel to read the new settings instead of an old cached configuration.
    @unlink($appRoot.'/bootstrap/cache/config.php');
    @unlink($appRoot.'/bootstrap/cache/packages.php');
    @unlink($appRoot.'/bootstrap/cache/services.php');

    // Detect the PHP command line binary for the DirectAdmin cron job.
    $candidates = [];
    foreach ([84, 83, 82, 81, 80, 74, 73, 72] as $v) {
        $candidates[] = "/usr/local/php{$v}/bin/php";
    }
    foreach ([84, 83, 82, 81, 80, 74, 73, 72] as $v) {
        $candidates[] = "/opt/alt/php{$v}/usr/bin/php";
    }
    $candidates[] = '/usr/local/bin/php';
    $candidates[] = '/usr/bin/php';
    $derived = preg_replace('#/(s?bin)/(php-fpm|php-cgi|php[0-9.]*)$#', '/bin/php', (string) PHP_BINARY);
    if ($derived) {
        $candidates[] = $derived;
    }
    foreach (array_unique($candidates) as $candidate) {
        if (is_file($candidate) && is_executable($candidate)) {
            $phpCli = $candidate;
            break;
        }
    }

    register_shutdown_function(static function (): void { @unlink(__FILE__); });
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}

$cronCommand = ($phpCli ?: '/usr/local/php83/bin/php').' '.$appRoot.'/artisan schedule:run >> '.$appRoot.'/storage/logs/scheduler.log 2>&1';
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CargoBridge Test Switch</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f3f6fa;color:#172235;font-family:Arial,sans-serif}.card{width:min(640px,100%);padding:30px;background:#fff;border:1px solid #dfe5ed;border-radius:13px;box-shadow:0 18px 55px rgba(18,35,58,.12);text-align:center}.icon{width:52px;height:52px;margin:0 auto 14px;display:grid;place-items:center;border-radius:50%;background:#e8f7f1;color:#087653;font-size:24px;font-weight:800}.error .icon{background:#fff0f0;color:#c0373e}h1{font-size:22px;margin:0 0 8px}p{color:#69768a;font-size:13px;line-height:1.6;margin:0 0 14px}a{display:inline-flex;align-items:center;height:42px;padding:0 18px;background:#2563eb;color:#fff;border-radius:7px;text-decoration:none;font-size:12px;font-weight:800}.cron{margin:18px 0 6px;padding:16px;background:#0f1c2e;color:#9fe8c0;border-radius:9px;font:12px/1.7 monospace;text-align:left;word-break:break-all}.cron b{color:#fff;display:block;margin-bottom:6px}.small{font-size:11px;color:#8b97a8}</style></head><body><main class="card <?= $error ? 'error' : '' ?>">
<div class="icon"><?= $error ? '!' : '&#10003;' ?></div>
<h1><?= $error ? 'Switch could not finish' : 'Test mode is on' ?></h1>
<p><?= htmlspecialchars($error ?: 'Customer login codes will now appear on the verification screen while testing. Real WhatsApp sending stays switched off. This page has deleted itself.', ENT_QUOTES, 'UTF-8') ?></p>
<?php if (! $error): ?>
<a href="https://track.techengysolutions.com/login">Open customer login</a>
<div class="cron"><b>Ready for the scheduler step &mdash; PHP path detected:</b><?= htmlspecialchars($phpCli ?: 'not found, tell the assistant', ENT_QUOTES, 'UTF-8') ?><br><br><b>DirectAdmin cron command (runs every minute):</b><?= htmlspecialchars($cronCommand, ENT_QUOTES, 'UTF-8') ?></div>
<p class="small">Copy these two lines and keep them for the cron setup step.</p>
<?php endif; ?>
</main></body></html>
