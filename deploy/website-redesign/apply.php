<?php

declare(strict_types=1);
/*
 * CargoBridge — public website redesign deployment.
 *
 * Upload CargoBridge-Website-Redesign-Update.zip to
 * cargo.techengysolutions.com/public_html, extract it there, then open
 * /website-redesign/apply.php in the browser.
 *
 * It does four things, in this order:
 *   1. Checks the new build and the two changed PHP files, and lint-checks
 *      the PHP before anything is written.
 *   2. Backs up the two files it is about to replace.
 *   3. Copies the new frontend build into every portal subdomain, and the
 *      two PHP files into the shared application folder.
 *   4. Clears the Laravel caches so the new fonts and the new /about page
 *      actually take effect.
 *
 * Then it removes the uploaded ZIP and deletes itself.
 */

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");

const ZIP_NAME = 'CargoBridge-Website-Redesign-Update.zip';

$error = null;
$updated = [];
$backupDir = null;
$lintNote = null;
$notes = [];

$domainsRoot = dirname(__DIR__, 3);
$appRoot     = $domainsRoot.'/cargo.techengysolutions.com/app';
$sourceBuild = __DIR__.'/build';

/** The two application files this release changes. */
$phpFiles = [
    'resources/views/app.blade.php',
    'routes/web.php',
];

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

/** Delete Laravel's compiled caches so new routes and new Blade views load. */
function clearLaravelCaches(string $appRoot): array
{
    $cleared = 0;

    foreach (['bootstrap/cache', 'storage/framework/views'] as $relative) {
        $dir = $appRoot.'/'.$relative;
        if (! is_dir($dir)) {
            continue;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if (! str_ends_with($entry, '.php')) {
                continue;
            }
            if (@unlink($dir.'/'.$entry)) {
                $cleared++;
            }
        }
    }

    return [$cleared];
}

/** Best-effort syntax check. Shared hosts often disable exec(), so this
 *  reports "skipped" rather than failing the deployment. */
function lintPhpFiles(array $files): array
{
    $disabled = explode(',', strtolower((string) ini_get('disable_functions')));
    $canExec = function_exists('exec') && ! in_array('exec', $disabled, true);

    if (! $canExec) {
        return [null, 'Syntax check skipped — this host does not allow it. Backups were made first.'];
    }

    foreach ($files as $file) {
        $output = [];
        @exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file).' 2>&1', $output, $status);
        if ($status !== 0) {
            return [trim(implode("\n", $output)) ?: 'Syntax check failed for '.$file, null];
        }
    }

    return [null, 'Syntax check passed on both PHP files.'];
}

try {
    /* ── 1. Verify the upload before touching anything ───────────── */

    if (! is_file($sourceBuild.'/manifest.json')) {
        throw new RuntimeException('The new website files were not found next to this script. Extract the ZIP fully and try again.');
    }

    if (! is_dir($appRoot)) {
        throw new RuntimeException('The CargoBridge application folder could not be found at '.$appRoot.'.');
    }

    foreach ($phpFiles as $relative) {
        if (! is_file(__DIR__.'/app/'.$relative)) {
            throw new RuntimeException('The release is missing '.$relative.'.');
        }
    }

    [$lintError, $lintNote] = lintPhpFiles(array_map(
        static fn ($relative) => __DIR__.'/app/'.$relative,
        $phpFiles
    ));

    if ($lintError !== null) {
        throw new RuntimeException('A file failed its syntax check, so nothing was changed. '.$lintError);
    }

    /* ── 2. Back up what we are about to replace ─────────────────── */

    $backupDir = $appRoot.'/storage/app/website-redesign-backup-'.date('Ymd-His');
    foreach ($phpFiles as $relative) {
        $target = $appRoot.'/'.$relative;
        if (! is_file($target)) {
            continue;
        }
        $destination = $backupDir.'/'.$relative;
        @mkdir(dirname($destination), 0755, true);
        if (! @copy($target, $destination)) {
            throw new RuntimeException('Could not create a backup of '.$relative.', so nothing was changed.');
        }
    }

    /* ── 3. Publish the new website ──────────────────────────────── */

    $portals = [
        'control.techengysolutions.com',
        'staff.techengysolutions.com',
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
            throw new RuntimeException('Could not update the website files for '.$domain.'.');
        }
        $updated[] = $domain;
    }

    if (! count($updated)) {
        throw new RuntimeException('No portal folders were found to update.');
    }

    foreach ($phpFiles as $relative) {
        if (! @copy(__DIR__.'/app/'.$relative, $appRoot.'/'.$relative)) {
            throw new RuntimeException('Could not update '.$relative.'. The website files were updated but this file was not.');
        }
    }

    /* ── 4. Clear caches ─────────────────────────────────────────── */

    [$cleared] = clearLaravelCaches($appRoot);
    $notes[] = 'Cleared '.$cleared.' cached file(s), so the new page and fonts load immediately.';

    /* ── 5. Clean up ─────────────────────────────────────────────── */

    foreach ([dirname(__DIR__, 3), dirname(__DIR__, 2), dirname(__DIR__)] as $folder) {
        @unlink($folder.'/'.ZIP_NAME);
    }

    register_shutdown_function(static function (): void {
        removeDirectory(__DIR__);
    });
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CargoBridge Update</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f3f6fa;color:#172235;font-family:Arial,sans-serif}.card{width:min(600px,100%);padding:30px;background:#fff;border:1px solid #dfe5ed;border-radius:13px;box-shadow:0 18px 55px rgba(18,35,58,.12);text-align:center}.icon{width:52px;height:52px;margin:0 auto 14px;display:grid;place-items:center;border-radius:50%;background:#e8f7f1;color:#087653;font-size:24px;font-weight:800}.error .icon{background:#fff0f0;color:#c0373e}h1{font-size:22px;margin:0 0 8px}p{color:#69768a;font-size:13px;line-height:1.6;margin:0 0 14px}ul{margin:0 0 16px;padding:0;list-style:none;color:#3c4a5f;font-size:12.5px}li{margin:4px 0}a{display:inline-flex;align-items:center;height:42px;padding:0 18px;background:#2563eb;color:#fff;border-radius:7px;text-decoration:none;font-size:12px;font-weight:800;margin:4px}.row{display:flex;gap:8px;justify-content:center;flex-wrap:wrap}.small{font-size:11.5px;color:#8b96a5}</style></head><body><main class="card <?= $error ? 'error' : '' ?>">
<div class="icon"><?= $error ? '!' : '&#10003;' ?></div>
<h1><?= $error ? 'Update could not finish' : 'New website is live' ?></h1>
<p><?= htmlspecialchars($error ?: 'The redesigned CargoBridge website has been published to:', ENT_QUOTES, 'UTF-8') ?></p>
<?php if (! $error): ?>
<ul><?php foreach ($updated as $domain): ?><li>&#10003; <?= htmlspecialchars($domain, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul>
<ul><?php foreach ($notes as $note): ?><li>&#10003; <?= htmlspecialchars($note, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul>
<?php if ($lintNote): ?><p class="small"><?= htmlspecialchars($lintNote, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
<?php if ($backupDir): ?><p class="small">Your previous files are backed up in<br><strong><?= htmlspecialchars(basename($backupDir), ENT_QUOTES, 'UTF-8') ?></strong><br>inside the application's storage/app folder.</p><?php endif; ?>
<p><strong>Now press Ctrl+Shift+R</strong> (Command+Shift+R on a Mac) on each site to clear your browser's memory of the old design.</p>
<div class="row">
<a href="https://track.techengysolutions.com">Open customer tracking</a>
<a href="https://track.techengysolutions.com/about">Open the new website page</a>
</div>
<?php endif; ?>
</main></body></html>
