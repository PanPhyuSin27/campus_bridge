
<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;

use App\Http\Controllers\Api\V1\Academic\AcademicYearController;


// ========================================
// Authentication Routes
// ========================================

Route::prefix('v1/auth')->group(function () {

    Route::post('/register', RegisterController::class)
        ->name('api.v1.auth.register');

    Route::post('/login', LoginController::class)
        ->name('api.v1.auth.login');

    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/logout', LogoutController::class)
            ->name('api.v1.auth.logout');

    });

});


// ========================================
// Academic Year Routes
// ========================================

Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {

        Route::apiResource(
            'academic-years',
            AcademicYearController::class
        );

    });
