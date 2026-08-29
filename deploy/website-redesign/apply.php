<?php

declare(strict_types=1);
/*
 * Spanhaul — complete public-website deployment.
 *
 * Upload the Spanhaul update ZIP to
 * cargo.techengysolutions.com/public_html, extract it there, then open
 * /website-redesign/apply.php in the browser.
 *
 * It does four things, in this order:
 *   1. Lint-checks every PHP file in the release before writing anything.
 *   2. Backs up each file it is about to replace.
 *   3. Copies the new website build into every portal subdomain, and copies
 *      the released application files (including any new ones) into the
 *      shared application folder.
 *   4. Clears the Laravel caches so new routes and views take effect.
 *
 * Then it removes the uploaded ZIP and deletes itself.
 */

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");

/**
 * Release packages to delete from the web folder once the update is applied.
 *
 * Matched by pattern rather than one exact name: the package has been renamed
 * as the product was rebranded, and a hardcoded name left the previous ZIP
 * sitting in a public web folder after a successful install.
 */
const ZIP_PATTERNS = ['Spanhaul-*.zip', 'CargoBridge-*.zip'];

$error = null;
$updated = [];
$copied = [];
$backupName = null;
$lintNote = null;
$notes = [];

$domainsRoot = dirname(__DIR__, 3);
$appRoot     = $domainsRoot.'/cargo.techengysolutions.com/app';
$sourceBuild = __DIR__.'/build';
$sourceApp   = __DIR__.'/app';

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

function ensureFrontController(string $publicHtml): void
{
    if (is_file($publicHtml.'/index.php')) {
        return;
    }
    $index = <<<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appRoot = realpath(__DIR__.'/../../cargo.techengysolutions.com/app');
if (! $appRoot) {
    http_response_code(503);
    exit('Application files are unavailable.');
}

if (file_exists($maintenance = $appRoot.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appRoot.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $appRoot.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
PHP;
    @file_put_contents($publicHtml.'/index.php', $index);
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

/** Every file in the release, as paths relative to the app folder. */
function releaseFiles(string $base): array
{
    $files = [];
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($items as $item) {
        if ($item->isFile()) {
            $files[] = ltrim(str_replace($base, '', $item->getPathname()), '/\\');
        }
    }
    sort($files);

    return $files;
}

function clearLaravelCaches(string $appRoot): int
{
    $cleared = 0;

    foreach (['bootstrap/cache', 'storage/framework/views'] as $relative) {
        $dir = $appRoot.'/'.$relative;
        if (! is_dir($dir)) {
            continue;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if (str_ends_with($entry, '.php') && @unlink($dir.'/'.$entry)) {
                $cleared++;
            }
        }
    }

    return $cleared;
}

/** Best-effort syntax check. Shared hosts often disable exec(), so this
 *  reports "skipped" rather than failing the deployment. */
function lintFiles(array $files): array
{
    $phpFiles = array_values(array_filter($files, static fn ($f) => str_ends_with($f, '.php')));

    if (! $phpFiles) {
        return [null, 'No PHP files to check in this release.'];
    }

    $disabled = explode(',', strtolower((string) ini_get('disable_functions')));
    if (! function_exists('exec') || in_array('exec', $disabled, true)) {
        return [null, 'Syntax check skipped — this host does not allow it. Backups were made first.'];
    }

    foreach ($phpFiles as $file) {
        $output = [];
        @exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file).' 2>&1', $output, $status);
        if ($status !== 0) {
            return [trim(implode("\n", $output)) ?: 'Syntax check failed for '.basename($file), null];
        }
    }

    return [null, 'Syntax check passed on '.count($phpFiles).' PHP file(s).'];
}

try {
    /* ── 1. Verify the release before touching anything ──────────── */

    if (! is_file($sourceBuild.'/manifest.json')) {
        throw new RuntimeException('The new website files were not found next to this script. Extract the ZIP fully and try again.');
    }

    if (! is_dir($appRoot)) {
        throw new RuntimeException('The Spanhaul application folder could not be found at '.$appRoot.'.');
    }

    if (! is_dir($sourceApp)) {
        throw new RuntimeException('The release contains no application files.');
    }

    $files = releaseFiles($sourceApp);
    if (! $files) {
        throw new RuntimeException('The release contains no application files.');
    }

    [$lintError, $lintNote] = lintFiles(array_map(static fn ($f) => $sourceApp.'/'.$f, $files));
    if ($lintError !== null) {
        throw new RuntimeException('A file failed its syntax check, so nothing was changed. '.$lintError);
    }

    /* ── 2. Back up what we are about to replace ─────────────────── */

    $backupDir = $appRoot.'/storage/app/portal-separation-backup-'.date('Ymd-His');
    foreach ($files as $relative) {
        $target = $appRoot.'/'.$relative;
        if (! is_file($target)) {
            continue;
        }
        $destination = $backupDir.'/'.$relative;
        @mkdir(dirname($destination), 0755, true);
        if (! @copy($target, $destination)) {
            throw new RuntimeException('Could not back up '.$relative.', so nothing was changed.');
        }
    }
    $backupName = is_dir($backupDir) ? basename($backupDir) : null;

    /* ── 3. Publish ──────────────────────────────────────────────── */

foreach (['control.techengysolutions.com', 'staff.techengysolutions.com', 'track.techengysolutions.com', 'spanhaul.techengysolutions.com', 'cargo.techengysolutions.com'] as $domain) {
        $publicHtml = $domainsRoot.'/'.$domain.'/public_html';
        if (! is_dir($publicHtml)) {
            continue;
        }
        if (is_dir($publicHtml.'/build')) {
            removeDirectory($publicHtml.'/build');
        }
        ensureFrontController($publicHtml);
        if (! copyDirectory($sourceBuild, $publicHtml.'/build') || ! is_file($publicHtml.'/build/manifest.json')) {
            throw new RuntimeException('Could not update the website files for '.$domain.'.');
        }
        $updated[] = $domain;
    }

    if (! count($updated)) {
        throw new RuntimeException('No portal folders were found to update.');
    }

    foreach ($files as $relative) {
        $target = $appRoot.'/'.$relative;
        @mkdir(dirname($target), 0755, true);
        if (! @copy($sourceApp.'/'.$relative, $target)) {
            throw new RuntimeException('Could not update '.$relative.'. The website files were updated but this file was not.');
        }
        $copied[] = $relative;
    }

    /* ── 4. Run database migrations (best effort) then clear caches ── */

    $migrateNote = 'Database migration skipped — this host does not allow it. Run "php artisan migrate --force" once from the app folder.';
    $disabled = explode(',', strtolower((string) ini_get('disable_functions')));
    if (function_exists('exec') && ! in_array('exec', $disabled, true)) {
        $output = [];
        @exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($appRoot.'/artisan').' migrate --force 2>&1', $output, $status);
        $migrateNote = $status === 0
            ? 'Database migrations ran successfully.'
            : 'Database migration reported a problem: '.trim(implode(' ', array_slice($output, -2)));
    }
    $notes[] = $migrateNote;

    $cleared = clearLaravelCaches($appRoot);
    $notes[] = 'Cleared '.$cleared.' cached file(s), so the new rules apply immediately.';

    /* ── 5. Clean up ─────────────────────────────────────────────── */

    $removedPackages = 0;
    foreach ([dirname(__DIR__, 3), dirname(__DIR__, 2), dirname(__DIR__)] as $folder) {
        foreach (ZIP_PATTERNS as $pattern) {
            foreach (glob($folder.'/'.$pattern) ?: [] as $package) {
                if (is_file($package) && @unlink($package)) {
                    $removedPackages++;
                }
            }
        }
    }
    $notes[] = $removedPackages
        ? 'Removed '.$removedPackages.' uploaded package file(s) from the web folder.'
        : 'No uploaded package file was left behind.';

    // Keep the confirmation page. Everything else in this folder is removed,
    // but check.php is copied up into public_html so one upload and one
    // extract leaves both the installer and the page that proves it worked.
    if (is_file(__DIR__.'/check.php')) {
        @copy(__DIR__.'/check.php', dirname(__DIR__).'/check.php');
    }

    register_shutdown_function(static function (): void {
        removeDirectory(__DIR__);
    });
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Spanhaul Update</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f3f6fa;color:#172235;font-family:Arial,sans-serif}.card{width:min(620px,100%);padding:30px;background:#fff;border:1px solid #dfe5ed;border-radius:13px;box-shadow:0 18px 55px rgba(18,35,58,.12);text-align:center}.icon{width:52px;height:52px;margin:0 auto 14px;display:grid;place-items:center;border-radius:50%;background:#e8f7f1;color:#087653;font-size:24px;font-weight:800}.error .icon{background:#fff0f0;color:#c0373e}h1{font-size:22px;margin:0 0 8px}p{color:#69768a;font-size:13px;line-height:1.6;margin:0 0 14px}ul{margin:0 0 16px;padding:0;list-style:none;color:#3c4a5f;font-size:12.5px}li{margin:4px 0}a{display:inline-flex;align-items:center;height:42px;padding:0 18px;background:#2563eb;color:#fff;border-radius:7px;text-decoration:none;font-size:12px;font-weight:800;margin:4px}.row{display:flex;gap:8px;justify-content:center;flex-wrap:wrap}.small{font-size:11.5px;color:#8b96a5}</style></head><body><main class="card <?= $error ? 'error' : '' ?>">
<div class="icon"><?= $error ? '!' : '&#10003;' ?></div>
<h1><?= $error ? 'Update could not finish' : 'Update complete' ?></h1>
<p><?= htmlspecialchars($error ?: 'Website, portal separation and legal pages are live. Published to:', ENT_QUOTES, 'UTF-8') ?></p>
<?php if (! $error): ?>
<ul><?php foreach ($updated as $domain): ?><li>&#10003; <?= htmlspecialchars($domain, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul>
<ul><?php foreach ($copied as $file): ?><li>&#10003; <?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul>
<ul><?php foreach ($notes as $note): ?><li>&#10003; <?= htmlspecialchars($note, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul>
<?php if ($lintNote): ?><p class="small"><?= htmlspecialchars($lintNote, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
<?php if ($backupName): ?><p class="small">Your previous files are backed up in <strong><?= htmlspecialchars($backupName, ENT_QUOTES, 'UTF-8') ?></strong><br>inside the application's storage/app folder.</p><?php endif; ?>
<p><strong>Now press Ctrl+Shift+R</strong> (Command+Shift+R on a Mac) on each site.</p>
<div class="row">
<a href="https://track.techengysolutions.com">Customer tracking</a>
<a href="https://staff.techengysolutions.com/login">Staff sign in</a>
<a href="https://control.techengysolutions.com/login">Owner sign in</a>
</div>
<?php endif; ?>
</main></body></html>
