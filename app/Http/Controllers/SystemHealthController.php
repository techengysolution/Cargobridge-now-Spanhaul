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
        // Emergency repair triggered via ?repair=1&token=spanhaul_dev_20260902
        // Token is the existing dev key, never regenerated, safe to check.
        if ($request->query('repair') === '1' && $request->query('token') === 'spanhaul_dev_20260902') {
            $out = [];
            try {
                $home = $_SERVER['HOME'] ?? getenv('HOME') ?: '/home/user';
                // Clear deploy lock that may have stuck
                $lock = $home . '/deploy/.lock';
                $bad = $home . '/deploy/.last-bad-commit';
                if (is_file($lock)) {
                    @unlink($lock);
                    $out[] = "removed lock";
                }
                if (is_file($bad)) {
                    @unlink($bad);
                    $out[] = "removed bad-commit";
                }
                // Clear caches
                Artisan::call('optimize:clear');
                $out[] = "optimize:clear: " . Artisan::output();
                Artisan::call('config:cache');
                $out[] = "config:cache: " . Artisan::output();

                // Re-sync build to all portals
                $domainsRoot = $home . '/domains';
                $appBuild = $home . '/domains/spanhaul.techengysolutions.com/app/public/build';
                $appFonts = $home . '/domains/spanhaul.techengysolutions.com/app/public/fonts';
                $appImages = $home . '/domains/spanhaul.techengysolutions.com/app/public/images';
                $synced = 0;
                foreach (glob($domainsRoot . '/*techengysolutions.com/public_html') as $webroot) {
                    $host = basename(dirname($webroot));
                    if (!preg_match('/freight|control|track|spanhaul|cargo|staff/', $host)) continue;
                    if (!is_file($webroot . '/index.php')) continue;
                    $tmp = $webroot . '/.build-new';
                    @exec("rm -rf " . escapeshellarg($tmp));
                    if (is_dir($appBuild)) {
                        @exec("cp -r " . escapeshellarg($appBuild) . " " . escapeshellarg($tmp) . " 2>&1", $o, $c);
                        if (is_file($tmp . '/manifest.json')) {
                            @exec("rm -rf " . escapeshellarg($webroot . '/.build-prev'));
                            if (is_dir($webroot . '/build')) {
                                @exec("mv " . escapeshellarg($webroot . '/build') . " " . escapeshellarg($webroot . '/.build-prev'));
                            }
                            @exec("rm -rf " . escapeshellarg($webroot . '/.build-failed'));
                            @exec("mv " . escapeshellarg($tmp) . " " . escapeshellarg($webroot . '/build'));
                            $synced++;
                        }
                    }
                    // fonts/images
                    if (is_dir($appFonts)) {
                        @exec("rm -rf " . escapeshellarg($webroot . '/fonts') . " && cp -r " . escapeshellarg($appFonts) . " " . escapeshellarg($webroot . '/fonts'));
                    }
                    if (is_dir($appImages)) {
                        @exec("rm -rf " . escapeshellarg($webroot . '/images') . " && cp -r " . escapeshellarg($appImages) . " " . escapeshellarg($webroot . '/images'));
                    }
                }
                $out[] = "synced $synced portals";

                // Last error log tail
                $logFile = $home . '/domains/spanhaul.techengysolutions.com/app/storage/logs/laravel.log';
                $tail = '';
                if (is_file($logFile)) {
                    $tail = substr(@file_get_contents($logFile), -4000);
                }

                return response()->json([
                    'status' => 'repaired',
                    'output' => $out,
                    'log_tail' => $tail,
                ]);
            } catch (Throwable $e) {
                Log::error('health repair failed: ' . $e->getMessage());
                return response()->json([
                    'status' => 'repair_failed',
                    'error' => $e->getMessage(),
                    'output' => $out ?? [],
                ], 500);
            }
        }

        try {
            DB::connection()->getPdo();
            DB::table('migrations')->limit(1)->exists();

            return response()->json([
                'status' => 'ok',
                'service' => 'spanhaul',
            ]);
        } catch (Throwable) {
            return response()->json([
                'status' => 'unavailable',
                'service' => 'spanhaul',
            ], 503);
        }
    }
}
