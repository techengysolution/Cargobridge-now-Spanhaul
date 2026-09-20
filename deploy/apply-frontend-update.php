<?php

declare(strict_types=1);
/*
 * CargoBridge frontend update (password visibility toggle).
 * Upload the ZIP to cargo.techengysolutions.com/public_html, extract it,
 * then open /update-frontend/apply.php in the browser. It copies the new
 * frontend build into every portal subdomain, verifies it, cleans up the
 * uploaded ZIP and deletes itself.
 */

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");

$error = null;
$updated = [];
$domainsRoot = dirname(__DIR__, 3);
$sourceBuild = __DIR__.'/build';

function removeDirectory(string $path): void
{
    if (! is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $full = $path.'/'.$entry;
        is_dir($full) ? removeDirectory($full) : @unlink($full);
    }
    @rmdir($path);
}

function copyDirectory(string $from, string $to): bool
{
    @mkdir($to, 0755, true);
    $ok = true;
    foreach (scandir($from) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $src = $from.'/'.$entry;
        $dst = $to.'/'.$entry;
        if (is_dir($src)) {
            $ok = copyDirectory($src, $dst) && $ok;
        } else {
            $ok = (@copy($src, $dst) !== false) && $ok;
        }
    }
    return $ok;
}

try {
    if (! is_file($sourceBuild.'/manifest.json')) {
        throw new RuntimeException('The new frontend build folder was not found next to this script.');
    }

    $portals = [
        'control.techengysolutions.com',
        'freight.techengysolutions.com',
        'track.techengysolutions.com',
        'cargo.techengysolutions.com',
    ];
    foreach ($portals as $domain) {
        $publicHtml = $domainsRoot.'/'.$domain.'/public_html';
        if (! is_dir($publicHtml)) {
            continue;
        }
        if (is_dir($publicHtml.'/build')) {
            removeDirectory($publicHtml.'/build');
        }
        if (! copyDirectory($sourceBuild, $publicHtml.'/build') || ! is_file($publicHtml.'/build/manifest.json')) {
            throw new RuntimeException('Could not update the frontend files for '.$domain.'.');
        }
        $updated[] = $domain;
    }
    if (! count($updated)) {
        throw new RuntimeException('No portal folders were found to update.');
    }

    @unlink(dirname(__DIR__, 3).'/CargoBridge-Password-Visibility-Update.zip');
    @unlink(dirname(__DIR__, 2).'/CargoBridge-Password-Visibility-Update.zip');
    @unlink(dirname(__DIR__).'/CargoBridge-Password-Visibility-Update.zip');

    register_shutdown_function(static function (): void { removeDirectory(__DIR__); });
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CargoBridge Update</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f3f6fa;color:#172235;font-family:Arial,sans-serif}.card{width:min(560px,100%);padding:30px;background:#fff;border:1px solid #dfe5ed;border-radius:13px;box-shadow:0 18px 55px rgba(18,35,58,.12);text-align:center}.icon{width:52px;height:52px;margin:0 auto 14px;display:grid;place-items:center;border-radius:50%;background:#e8f7f1;color:#087653;font-size:24px;font-weight:800}.error .icon{background:#fff0f0;color:#c0373e}h1{font-size:22px;margin:0 0 8px}p{color:#69768a;font-size:13px;line-height:1.6;margin:0 0 14px}ul{margin:0 0 16px;padding:0;list-style:none;color:#3c4a5f;font-size:12.5px}li{margin:4px 0}a{display:inline-flex;align-items:center;height:42px;padding:0 18px;background:#2563eb;color:#fff;border-radius:7px;text-decoration:none;font-size:12px;font-weight:800}</style></head><body><main class="card <?= $error ? 'error' : '' ?>">
<div class="icon"><?= $error ? '!' : '&#10003;' ?></div>
<h1><?= $error ? 'Update could not finish' : 'Password visibility added' ?></h1>
<p><?= htmlspecialchars($error ?: 'Every password field now has a show/hide eye button. Updated portals:', ENT_QUOTES, 'UTF-8') ?></p>
<?php if (! $error): ?>
<ul><?php foreach ($updated as $domain): ?><li>&#10003; <?= htmlspecialchars($domain, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul>
<p><strong>Press Ctrl+Shift+R</strong> (or clear your browser cache) on each portal to see the change. The uploaded ZIP and this update folder have been removed.</p>
<a href="https://control.techengysolutions.com/login">Open the owner login</a>
<?php endif; ?>
</main></body></html>
