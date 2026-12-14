<?php

use App\Http\Controllers\Api\V1\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\SessionActivityController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/auth')->group(function () {

    Route::post('/login', LoginController::class)
        ->name('api.v1.auth.login');

    Route::post('/forgot-password', [
        ForgotPasswordController::class,
        'sendOtp',
    ])->middleware('throttle:3,1')
        ->name('api.v1.auth.forgot-password');

    Route::post('/verify-otp', [
        PasswordResetController::class,
        'verifyOtp',
    ]);

    Route::post('/reset-password', [
        PasswordResetController::class,
        'resetPassword',
    ])->middleware('throttle:5,1');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {

        Route::post('/logout', LogoutController::class);

        Route::get('/me', MeController::class);
        Route::post('/activity', SessionActivityController::class);
    });
});