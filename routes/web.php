<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerPortalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoadingScheduleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Owner\OwnerCompanyController;
use App\Http\Controllers\Owner\OwnerDashboardController;
use App\Http\Controllers\Owner\OwnerStaffController;
use App\Http\Controllers\Owner\OwnerWhatsAppController;
use App\Http\Controllers\Owner\SupportAccessController;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ShipmentBatchController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\WarehouseReceiveController;
use Illuminate\Support\Facades\Route;

// Public tracking remains available without an account.
Route::get('/', [TrackingController::class, 'show'])->name('tracking.home');
Route::get('/track/{token?}', [TrackingController::class, 'show'])->name('tracking.show');
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->name('webhooks.whatsapp.receive');

// Simple customer portal using a phone/WhatsApp one-time code.
Route::prefix('customer')->name('customer.')->group(function () {
    Route::get('/login', [CustomerPortalController::class, 'login'])->name('login');
    Route::post('/request-code', [CustomerPortalController::class, 'requestCode'])->middleware('throttle:5,1')->name('request-code');
    Route::get('/verify', [CustomerPortalController::class, 'verify'])->name('verify');
    Route::post('/verify', [CustomerPortalController::class, 'confirmCode'])->middleware('throttle:10,1')->name('confirm-code');

    Route::middleware('customer.auth')->group(function () {
        Route::get('/dashboard', [CustomerPortalController::class, 'dashboard'])->name('dashboard');
        Route::post('/packages', [CustomerPortalController::class, 'registerPackage'])->name('packages.store');
        Route::post('/problems', [CustomerPortalController::class, 'reportProblem'])->name('problems.store');
        Route::post('/logout', [CustomerPortalController::class, 'logout'])->name('logout');
    });
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // CargoBridge platform-owner portal: all shipping companies and their data.
    Route::prefix('owner')->name('owner.')->middleware('platform.owner')->group(function () {
        Route::get('/', OwnerDashboardController::class)->name('dashboard');
        Route::get('/companies', [OwnerCompanyController::class, 'index'])->name('companies.index');
        Route::post('/companies', [OwnerCompanyController::class, 'store'])->name('companies.store');
        Route::get('/companies/{company}', [OwnerCompanyController::class, 'show'])->name('companies.show');
        Route::post('/companies/{company}/toggle', [OwnerCompanyController::class, 'toggle'])->name('companies.toggle');
        Route::post('/companies/{company}/staff', [OwnerStaffController::class, 'store'])->name('staff.store');
        Route::post('/staff/{user}/toggle', [OwnerStaffController::class, 'toggle'])->name('staff.toggle');
        Route::post('/staff/{user}/preview', [SupportAccessController::class, 'staff'])->name('staff.preview');
        Route::post('/customers/{customer}/preview', [SupportAccessController::class, 'customer'])->name('customers.preview');
        Route::get('/integrations/whatsapp', [OwnerWhatsAppController::class, 'index'])->name('integrations.whatsapp');
        Route::post('/integrations/whatsapp', [OwnerWhatsAppController::class, 'update'])->name('integrations.whatsapp.update');
        Route::post('/integrations/whatsapp/test', [OwnerWhatsAppController::class, 'test'])->name('integrations.whatsapp.test');
        Route::post('/integrations/whatsapp/activate', [OwnerWhatsAppController::class, 'activate'])->name('integrations.whatsapp.activate');
        Route::post('/integrations/whatsapp/pause', [OwnerWhatsAppController::class, 'pause'])->name('integrations.whatsapp.pause');
    });

    // Safe return actions while the owner is previewing another interface.
    Route::post('/support/return-owner', [SupportAccessController::class, 'returnToOwner'])->name('support.return-owner');
    Route::post('/support/exit-customer', [SupportAccessController::class, 'exitCustomer'])->name('support.exit-customer');

    // Shipping-company staff portal. Records remain isolated by company.
    Route::middleware('company.staff')->group(function () {
        Route::get('/packages', [PackageController::class, 'index'])->name('packages.index');
        Route::middleware('staff.role:company_admin')->group(function () {
            Route::get('/packages/create', [PackageController::class, 'create'])->name('packages.create');
            Route::post('/packages', [PackageController::class, 'store'])->name('packages.store');
            Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
            Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
            Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::post('/notifications/{notification}/retry', [NotificationController::class, 'retry'])->name('notifications.retry');
        });
        Route::get('/packages/{package}', [PackageController::class, 'show'])->name('packages.show');

        Route::middleware('staff.role:company_admin,china_warehouse')->group(function () {
            Route::get('/receive', [WarehouseReceiveController::class, 'index'])->name('receive.index');
            Route::post('/receive/unidentified', [WarehouseReceiveController::class, 'unidentified'])->name('receive.unidentified');
            Route::post('/receive/{package}', [WarehouseReceiveController::class, 'receive'])->name('receive.store');
            Route::post('/shipments', [ShipmentBatchController::class, 'store'])->name('batches.store');
            Route::post('/loading-schedules', [LoadingScheduleController::class, 'store'])->name('schedules.store');
            Route::put('/loading-schedules/{loadingSchedule}', [LoadingScheduleController::class, 'update'])->name('schedules.update');
            Route::post('/loading-schedules/{loadingSchedule}/publish', [LoadingScheduleController::class, 'publish'])->name('schedules.publish');
            Route::post('/loading-schedules/{loadingSchedule}/cancel', [LoadingScheduleController::class, 'cancel'])->name('schedules.cancel');
        });

        Route::get('/loading-schedules', [LoadingScheduleController::class, 'index'])->name('schedules.index');
        Route::get('/shipments', [ShipmentBatchController::class, 'index'])->name('batches.index');
        Route::post('/shipments/{shipmentBatch}/advance', [ShipmentBatchController::class, 'advance'])->name('batches.advance');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
