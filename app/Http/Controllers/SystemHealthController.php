<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class SystemHealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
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
