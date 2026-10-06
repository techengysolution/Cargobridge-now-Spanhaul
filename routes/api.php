<?php

use App\Http\Controllers\Api\V1\PackageController;
use Illuminate\Support\Facades\Route;

/**
 * /api/v1 — the customer integration surface (see docs/INTEGRATION-PLAN.md).
 *
 * Versioned and explicit: every route sits under v1, every route names its
 * scope. Nothing here is a portal page in JSON form, and nothing here ever
 * reveals more than the public tracking page does.
 */

Route::prefix('v1')->middleware(['api.auth', 'api.scope:read:packages'])->group(function () {
    Route::get('/packages', [PackageController::class, 'index']);
    Route::get('/packages/{ref}', [PackageController::class, 'show']);
});
