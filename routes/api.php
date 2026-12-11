<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\InvoiceDetailController;
use App\Http\Controllers\Api\V1\InvoiceStatusController;
use App\Http\Controllers\Api\V1\InvoiceTransitionController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->middleware('throttle:api')->group(function () {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
        Route::post('invoices/{invoice}/status', [InvoiceTransitionController::class, 'status'])->name('invoices.status');
        Route::post('invoices/{invoice}/sdi-status', [InvoiceTransitionController::class, 'sdiStatus'])->name('invoices.sdi-status');
        Route::apiResource('invoices', InvoiceController::class);
        Route::apiResource('invoices.details', InvoiceDetailController::class)->scoped();
        Route::apiResource('invoices.statuses', InvoiceStatusController::class)->only(['index', 'show']);

        Route::apiResource('customers', CustomerController::class);

        Route::apiResource('users', UserController::class);

        Route::get('tokens', [TokenController::class, 'index'])->name('tokens.index');
        Route::delete('tokens/{token}', [TokenController::class, 'destroy'])->whereNumber('token')->name('tokens.destroy');
    });
});
