<?php

use App\Http\Controllers\Api\V1\Admin\Campus\CampusLocationController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'active', 'role:admin'])
    ->group(function () {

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
    });