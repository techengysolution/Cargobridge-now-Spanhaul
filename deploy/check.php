<?php

declare(strict_types=1);
/*
 * Spanhaul — deployment check (READ ONLY).
 *
 * It changes nothing. It only reports what is currently on the server so
 * we can see whether the update actually landed.
 *
 * UPLOAD-AND-DELETE, NON-NEGOTIABLE. While this file sits in ANY public_html,
 * the paths and deployment state it prints are readable by anyone on the
 * internet — there is no token and no auth, by design. A copy stayed at
 * spanhaul.techengysolutions.com for eleven days (2 Sep → 13 Sep 2026) and
 * was found by audit; it now lives in ~/backups/webroot-strays-20260913/.
 * So: upload to the target host's public_html, open it, finish the check,
 * delete it, and prove the delete —
 *     curl -s -o /dev/null -w '%{http_code}\n' https://<host>/check.php
 *     → 404 on every synced host before this task is called done.
 */

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

/** Walk up the folder tree until we find the DirectAdmin "domains" folder,
 *  so this works no matter where it was uploaded. */
function findDomainsRoot(string $start): ?string
{
    $dir = $start;
    for ($i = 0; $i < 10; $i++) {
        if (is_dir($dir.'/domains')) {
            return $dir.'/domains';
        }
        $parent = dirname($dir);
        if ($parent === $dir) {
            return null;
        }
        $dir = $parent;
    }

    return null;
}

$rows = [];
$verdict = null;

$domainsRoot = findDomainsRoot(__DIR__);
$appRoot = $domainsRoot ? $domainsRoot.'/cargo.techengysolutions.com/app' : null;

$rows[] = ['Where this file is', __DIR__, 'info'];
$rows[] = ['Found the "domains" folder', $domainsRoot ?: 'NOT FOUND', $domainsRoot ? 'ok' : 'bad'];
$rows[] = ['Application folder', $appRoot && is_dir($appRoot) ? $appRoot : 'NOT FOUND', $appRoot && is_dir($appRoot) ? 'ok' : 'bad'];

/* Did the installer run? It deletes its own folder when it finishes. */
$installerRan = ! is_dir(__DIR__.'/website-redesign');
$rows[] = ['Installer folder "website-redesign"', $installerRan ? 'gone — installer ran or was never extracted' : 'still here — installer has NOT finished', $installerRan ? 'ok' : 'warn'];

/* The frontend build in each portal. */
$expectedCss = null;
foreach (['control', 'staff', 'track', 'cargo'] as $name) {
    $domain = $name.'.techengysolutions.com';
    $build = ($domainsRoot ? $domainsRoot.'/'.$domain.'/public_html/build' : null);

    if (! $build || ! is_dir($build)) {
        $rows[] = [$domain.' — website files', 'no build folder', 'warn'];
        continue;
    }

    $manifest = $build.'/manifest.json';
    if (! is_file($manifest)) {
        $rows[] = [$domain.' — website files', 'build folder exists but manifest.json is missing', 'bad'];
        continue;
    }

    $data = json_decode((string) file_get_contents($manifest), true) ?: [];
    $app = $data['resources/js/app.jsx'] ?? null;
    $cssFile = $app['css'][0] ?? null;

    if ($cssFile && is_file($build.'/'.$cssFile)) {
        $css = (string) file_get_contents($build.'/'.$cssFile);
        $isNew = str_contains($css, '--cb-gold');
        $expectedCss = $expectedCss ?? $isNew;
        $rows[] = [
            $domain.' — website files',
            basename($cssFile).' · '.date('j M, H:i', (int) filemtime($build.'/'.$cssFile)).($isNew ? ' · NEW DESIGN' : ' · OLD DESIGN'),
            $isNew ? 'ok' : 'bad',
        ];
    } else {
        $rows[] = [$domain.' — website files', 'manifest found but no stylesheet listed', 'bad'];
    }
}

/* The two application files. */
if ($appRoot && is_dir($appRoot)) {
    $blade = $appRoot.'/resources/views/app.blade.php';
    $routes = $appRoot.'/routes/web.php';

    $bladeContents = is_file($blade) ? (string) file_get_contents($blade) : '';
    $currentFonts = str_contains($bladeContents, 'Space+Grotesk') && str_contains($bladeContents, 'family=Inter');
    $rows[] = [
        'Fonts file (app.blade.php)',
        is_file($blade)
            ? ($currentFonts ? 'NEW — Space Grotesk + Inter installed' : 'OLD — current brand fonts not found')
            : 'missing',
        $currentFonts ? 'ok' : 'bad',
    ];

    $rows[] = [
        'New website page (routes/web.php)',
        is_file($routes)
            ? (str_contains((string) file_get_contents($routes), 'marketing.about') ? 'NEW — /about page is registered' : 'OLD — /about page not present')
            : 'missing',
        is_file($routes) && str_contains((string) file_get_contents($routes), 'marketing.about') ? 'ok' : 'bad',
    ];

    /* Only the config/route cache can hide an update. Compiled views are
       regenerated on every page visit and are always present once anyone
       has looked at the site — they are harmless, so they get their own,
       non-alarming row. */
    $configCache = 0;
    $viewCache = 0;
    $bootstrapCache = $appRoot.'/bootstrap/cache';
    if (is_dir($bootstrapCache)) {
        foreach (scandir($bootstrapCache) ?: [] as $entry) {
            // packages.php and services.php are Laravel's normal package
            // discovery manifests. Only these optimized caches can conceal
            // newly deployed configuration or routes.
            if ($entry === 'config.php' || $entry === 'events.php' || preg_match('/^routes-.+\.php$/', $entry)) {
                $configCache++;
            }
        }
    }

    $viewDirectory = $appRoot.'/storage/framework/views';
    if (is_dir($viewDirectory)) {
        foreach (scandir($viewDirectory) ?: [] as $entry) {
            if (str_ends_with($entry, '.php')) {
                $viewCache++;
            }
        }
    }

    $rows[] = [
        'Config / route cache',
        $configCache.' file(s)'.($configCache ? ' — these CAN hide an update' : ' — clear, update is live'),
        $configCache ? 'warn' : 'ok',
    ];
    $rows[] = [
        'Compiled views',
        $viewCache.' file(s) — normal; they regenerate whenever a page loads',
        'ok',
    ];

    /* Backups made by the installer. */
    $backups = [];
    $backupRoot = $appRoot.'/storage/app';
    if (is_dir($backupRoot)) {
        foreach (scandir($backupRoot) ?: [] as $entry) {
            // The installer's backup folder name has changed over releases,
            // so accept any of them rather than reporting a false "none".
            if (preg_match('/^(?:website-redesign|portal-separation)-backup-/', $entry)) {
                $backups[] = $entry;
            }
        }
    }
    /* The features this release ships, checked against the app folder. */
    $read = fn ($path) => is_file($path) ? (string) file_get_contents($path) : '';
    $checks = [
        ['Company self-service settings', is_file($appRoot.'/app/Http/Controllers/CompanySettingsController.php')],
        ['Companies manage own importers', str_contains($read($appRoot.'/app/Http/Controllers/CustomerController.php'), 'public function toggle')],
        ['Packing-list bulk receive', str_contains($read($appRoot.'/app/Http/Controllers/WarehouseReceiveController.php'), 'public function bulk')],
        ['Attach received cargo to a shipment', str_contains($read($appRoot.'/app/Http/Controllers/ShipmentBatchController.php'), 'public function attach')],
        ['Ready-for-collection step', str_contains($read($appRoot.'/app/Http/Controllers/ShipmentBatchController.php'), 'ready_for_collection')],
        ['Unregistered-cargo matching (shipping mark)', is_file($appRoot.'/database/migrations/2026_08_26_000100_add_shipping_mark_to_packages.php')],
        ['Filtered staff package export', str_contains($read($appRoot.'/routes/web.php'), "name('packages.export')")],
    ];
    foreach ($checks as [$label, $present]) {
        $rows[] = [$label, $present ? 'installed' : 'NOT installed', $present ? 'ok' : 'bad'];
    }

    $rows[] = ['Backups made by the installer', $backups ? implode(', ', $backups) : 'none found', $backups ? 'ok' : 'warn'];
}

$bad = 0;
foreach ($rows as [$label, $value, $state]) {
    if ($state === 'bad') {
        $bad++;
    }
}

$verdict = $bad === 0
    ? 'Everything looks correctly installed. If the site still looks old, it is your browser cache — press Ctrl+Shift+R (Mac: Command+Shift+R).'
    : $bad.' item(s) need attention. Send this whole page to your developer.';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Spanhaul — deployment check</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:28px 18px;background:#f3f6fa;color:#172235;font-family:Arial,Helvetica,sans-serif;line-height:1.5}
main{width:min(860px,100%);margin:0 auto}
h1{font-size:21px;margin:0 0 6px}
.sub{color:#69768a;font-size:13px;margin:0 0 20px}
.verdict{padding:15px 17px;border-radius:10px;font-size:13.5px;font-weight:700;margin-bottom:18px}
.verdict.good{background:#e8f7f1;color:#087653;border:1px solid #bfe6d8}
.verdict.bad{background:#fff0f0;color:#b23a41;border:1px solid #f2cccc}
table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #dfe5ed;border-radius:11px;overflow:hidden;font-size:13px}
th{text-align:left;background:#f7f9fc;color:#5a6879;font-size:11px;letter-spacing:.08em;text-transform:uppercase;padding:11px 14px;border-bottom:1px solid #e6ebf2}
td{padding:11px 14px;border-bottom:1px solid #eef2f7;vertical-align:top;word-break:break-word}
tr:last-child td{border-bottom:0}
td:first-child{color:#3c4a5f;font-weight:700;width:34%}
.tag{display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:800;letter-spacing:.03em}
.tag.ok{background:#e8f7f1;color:#087653}
.tag.bad{background:#fff0f0;color:#b23a41}
.tag.warn{background:#fff6e5;color:#9a6a10}
.tag.info{background:#eef2f7;color:#5a6879}
p.note{margin:18px 0 0;font-size:12.5px;color:#8b96a5}
code{background:#eef2f7;padding:1px 5px;border-radius:4px;font-size:12px}
</style>
</head>
<body>
<main>
    <h1>Spanhaul — deployment check</h1>
    <p class="sub">Read only. This page changes nothing on your server. Checked at <?= date('j F Y, H:i') ?>.</p>

    <div class="verdict <?= $bad === 0 ? 'good' : 'bad' ?>"><?= htmlspecialchars($verdict, ENT_QUOTES, 'UTF-8') ?></div>

    <table>
        <thead><tr><th>What</th><th>Status</th><th>Result</th></tr></thead>
        <tbody>
        <?php foreach ($rows as [$label, $value, $state]): ?>
            <tr>
                <td><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></td>
                <td><span class="tag <?= $state ?>"><?= strtoupper($state) ?></span></td>
                <td><?= htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <p class="note">
        <strong>When you are finished:</strong> delete <code>check.php</code> from the
        <code>public_html</code> folder. It is a diagnostic tool, not part of the website.
    </p>
</main>
</body>
</html>
