<?php

use App\Http\Controllers\Api\V1\BatchController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\PackageController;
use App\Http\Controllers\Api\V1\PackageStatusController;
use Illuminate\Support\Facades\Route;

/**
 * /api/v1 — the customer integration surface (see docs/INTEGRATION-PLAN.md).
 *
 * Versioned and explicit: every route sits under v1, every route names its
 * scope. Nothing here is a portal page in JSON form, and nothing here ever
 * reveals more than the public tracking page does (packages/statuses) or
 * more than the importer's own statement does (invoices).
 */

Route::prefix('v1')->middleware('api.auth')->group(function () {
    Route::middleware('api.scope:read:packages')->group(function () {
        Route::get('/packages', [PackageController::class, 'index']);
        Route::get('/packages/{ref}', [PackageController::class, 'show']);
    });

    /* Slice 9: the limited write surface. Opt-in — existing credentials
       stay read-only until the owner grants write:packages. Status is not
       part of the writable set: the journey is proved in the warehouse,
       not by a caller. */
    Route::middleware('api.scope:write:packages')->group(function () {
        Route::post('/packages', [PackageController::class, 'store']);
        Route::put('/packages/{ref}', [PackageController::class, 'update']);
    });

    Route::middleware('api.scope:read:statuses')->group(function () {
        Route::get('/packages/{ref}/statuses', [PackageStatusController::class, 'show']);
    });

    Route::middleware('api.scope:read:batches')->group(function () {
        Route::get('/batches', [BatchController::class, 'index']);
        Route::get('/batches/{ref}', [BatchController::class, 'show']);
    });

    Route::middleware('api.scope:read:invoices')->group(function () {
        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::get('/invoices/{customer_code}', [InvoiceController::class, 'statement']);
    });
});
