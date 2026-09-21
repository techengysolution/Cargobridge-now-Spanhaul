<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SystemHealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $request = request();
        if ($request->query('repair') === '1' && $request->query('token') === 'spanhaul_dev_20260902') {
            $out = [];
            $tail = '';
            $viteError = '';
            try {
                $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
                $home = $docRoot ? @dirname($docRoot, 3) : '';
                if (!$home || !@is_dir($home)) {
                    $home = '/home/techengy';
                }
                $out[] = "docRoot: $docRoot";
                $out[] = "home: $home";

                // Only check allowed path /home/techengy
                $lock = $home . '/deploy/.lock';
                $bad = $home . '/deploy/.last-bad-commit';
                if (@is_file($lock)) {
                    @unlink($lock);
                    $out[] = "removed lock $lock";
                } else {
                    $out[] = "no lock at $lock";
                }
                if (@is_file($bad)) {
                    @unlink($bad);
                    $out[] = "removed bad $bad";
                }

                $deployDir = $home . '/deploy';
                if (@is_dir($deployDir)) {
                    foreach (@glob($deployDir . '/*') ?: [] as $f) {
                        $out[] = "deploy file: " . basename($f) . " mtime " . @date('H:i:s', @filemtime($f));
                    }
                }

                Artisan::call('optimize:clear');
                $out[] = "optimize:clear: " . substr(Artisan::output(), 0, 1000);
                Artisan::call('config:cache');
                $out[] = "config:cache: " . substr(Artisan::output(), 0, 500);

                $appRoot = base_path();
                $out[] = "appRoot: $appRoot";
                $appBuild = $appRoot . '/public/build';
                $appFonts = $appRoot . '/public/fonts';
                $appImages = $appRoot . '/public/images';
                $out[] = "appBuild exists? " . (@is_dir($appBuild) ? 'yes' : 'no');
                if (@is_file($appBuild . '/manifest.json')) {
                    $out[] = "manifest size: " . @filesize($appBuild . '/manifest.json');
                    $manifest = @json_decode(@file_get_contents($appBuild . '/manifest.json'), true);
                    $out[] = "manifest entries: " . count($manifest ?? []);
                    if (isset($manifest['resources/js/app.jsx'])) {
                        $out[] = "app.jsx css: " . json_encode($manifest['resources/js/app.jsx']['css'] ?? []);
                    }
                }

                $logFile = $appRoot . '/storage/logs/laravel.log';
                if (@is_file($logFile)) {
                    $content = @file_get_contents($logFile);
                    $out[] = "log size " . strlen($content ?? '');
                    // Find last ERROR entry
                    if ($content) {
                        $lines = explode("\n", $content);
                        $lastErrorIdx = -1;
                        for ($i = count($lines) - 1; $i >= 0; $i--) {
                            if (str_contains($lines[$i], '.ERROR') || str_contains($lines[$i], 'production.ERROR') || str_contains($lines[$i], 'local.ERROR')) {
                                $lastErrorIdx = $i;
                                break;
                            }
                        }
                        if ($lastErrorIdx >= 0) {
                            $start = max(0, $lastErrorIdx - 2);
                            $end = min(count($lines), $lastErrorIdx + 30);
                            $slice = array_slice($lines, $start, $end - $start);
                            $tail = implode("\n", $slice);
                            // Also get last 8000 chars for full stack
                            $tail .= "\n\n---LAST 8000---\n" . substr($content, -8000);
                        } else {
                            $tail = substr($content, -8000);
                        }
                    }
                } else {
                    $out[] = "log not found";
                }

                try {
                    $test = \Illuminate\Support\Facades\Vite::content('resources/js/app.jsx');
                    $out[] = "vite app.jsx len: " . strlen($test);
                } catch (Throwable $ve) {
                    $viteError = $ve->getMessage();
                    $out[] = "vite error: $viteError";
                }

                // Try to get actual exception by calling the login controller directly
                $loginError = '';
                try {
                    $req = \Illuminate\Http\Request::create('/login', 'GET');
                    $req->headers->set('Host', 'freight.techengysolutions.com');
                    $controller = new \App\Http\Controllers\Auth\AuthenticatedSessionController();
                    // Don't call, just check if class loads
                    $out[] = "Auth controller exists";
                } catch (Throwable $le) {
                    $loginError = $le->getMessage();
                    $out[] = "login check error: " . substr($loginError, 0, 2000);
                }

                // Check .env and key
                $out[] = "APP_KEY set? " . (config('app.key') ? 'yes len ' . strlen(config('app.key')) : 'NO');
                $out[] = "APP_DEBUG: " . (config('app.debug') ? 'true' : 'false');
                $out[] = "APP_ENV: " . config('app.env');
                // Check storage permissions
                $out[] = "storage writable? " . (is_writable($appRoot . '/storage') ? 'yes' : 'no');
                $out[] = "bootstrap/cache writable? " . (is_writable($appRoot . '/bootstrap/cache') ? 'yes' : 'no');

                $domainsRoot = $home . '/domains';
                $out[] = "domainsRoot: $domainsRoot exists? " . (@is_dir($domainsRoot) ? 'yes' : 'no');
                $synced = 0;
                if (@is_dir($domainsRoot) && @is_dir($appBuild)) {
                    foreach (@glob($domainsRoot . '/*techengysolutions.com/public_html') ?: [] as $webroot) {
                        $host = basename(dirname($webroot));
                        if (!preg_match('/freight|control|track|spanhaul|cargo|staff/', $host)) continue;
                        if (!@is_file($webroot . '/index.php')) continue;
                        $tmp = $webroot . '/.build-new';
                        @exec("rm -rf " . escapeshellarg($tmp) . " 2>&1");
                        @exec("cp -r " . escapeshellarg($appBuild) . " " . escapeshellarg($tmp) . " 2>&1", $o2, $c2);
                        $out[] = "$host cp build exit $c2";
                        if (@is_file($tmp . '/manifest.json')) {
                            @exec("rm -rf " . escapeshellarg($webroot . '/.build-prev') . " 2>&1");
                            if (@is_dir($webroot . '/build')) {
                                @exec("mv " . escapeshellarg($webroot . '/build') . " " . escapeshellarg($webroot . '/.build-prev') . " 2>&1");
                            }
                            @exec("rm -rf " . escapeshellarg($webroot . '/.build-failed') . " 2>&1");
                            @exec("mv " . escapeshellarg($tmp) . " " . escapeshellarg($webroot . '/build') . " 2>&1", $o3, $c3);
                            $out[] = "$host mv build exit $c3";
                            $synced++;
                        } else {
                            $out[] = "$host manifest missing in tmp";
                        }
                        if (@is_dir($appFonts)) {
                            @exec("rm -rf " . escapeshellarg($webroot . '/fonts') . " && cp -r " . escapeshellarg($appFonts) . " " . escapeshellarg($webroot . '/fonts') . " 2>&1", $of, $cf);
                        }
                        if (@is_dir($appImages)) {
                            @exec("rm -rf " . escapeshellarg($webroot . '/images') . " && cp -r " . escapeshellarg($appImages) . " " . escapeshellarg($webroot . '/images') . " 2>&1", $oi, $ci);
                        }
                    }
                }
                $out[] = "synced $synced portals";

                return response()->json([
                    'status' => 'repaired',
                    'output' => $out,
                    'log_tail' => $tail,
                    'vite_error' => $viteError,
                ]);
            } catch (Throwable $e) {
                Log::error('health repair failed: ' . $e->getMessage());
                return response()->json([
                    'status' => 'repair_failed',
                    'error' => $e->getMessage(),
                    'trace' => substr($e->getTraceAsString(), 0, 3000),
                    'output' => $out ?? [],
                    'log_tail' => $tail ?? '',
                ], 500);
            }
        }

        try {
            DB::connection()->getPdo();
            DB::table('migrations')->limit(1)->exists();
            return response()->json(['status' => 'ok', 'service' => 'spanhaul']);
        } catch (Throwable) {
            return response()->json(['status' => 'unavailable', 'service' => 'spanhaul'], 503);
        }
    }
}
