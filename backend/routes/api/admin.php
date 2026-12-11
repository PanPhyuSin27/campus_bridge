<?php

use App\Http\Controllers\Api\V1\Admin\Campus\CampusLocationController;
use App\Http\Controllers\Api\V1\Admin\Student\StudentImportController;
use App\Http\Controllers\Api\V1\Admin\Student\StudentImportTemplateController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Marketplace\MarketplaceTransactionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'active', 'role:admin'])
    ->group(function () {
        Route::patch('marketplace/transactions/{transaction}/resolve-unavailable', [MarketplaceTransactionController::class, 'resolveUnavailable'])
            ->whereNumber('transaction')->name('api.v1.admin.marketplace.transactions.resolve-unavailable');

        Route::get('/students', [
            UserController::class,
            'index',
        ]);

        Route::post('/students', [
            UserController::class,
            'store',
        ]);

        Route::post('/students/with-enrollment', [
            UserController::class,
            'storeWithEnrollment',
        ]);

        Route::patch('/users/{user}', [
            UserController::class,
            'update',
        ]);

        Route::delete('/users/{user}', [
            UserController::class,
            'destroy',
        ]);

        Route::apiResource(
            'campus/locations',
            CampusLocationController::class
        );

        Route::patch('/campus/locations/{id}/deactivate', [
            CampusLocationController::class,
            'deactivate',
        ]);

        Route::patch('/campus/locations/{id}/activate', [
            CampusLocationController::class,
            'activate',
        ]);
        Route::get('/students/import-template', [
            StudentImportTemplateController::class,
            'download',
        ]);
        Route::post('/students/import/preview', [
            StudentImportController::class,
            'preview',
        ]);
        Route::post('/students/import/error-report', [
            StudentImportController::class,
            'downloadErrorReport',
        ]);

        Route::post('/students/import/confirm', [
            StudentImportController::class,
            'confirm',
        ]);
    });
