<?php

use App\Http\Controllers\Api\V1\Profile\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/profile')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::put('/', [
            ProfileController::class,
            'updateBio',
        ])->name('api.v1.profile.bio.update');

        Route::put('/password', [
            ProfileController::class,
            'changePassword',
        ])->name('api.v1.profile.password.update');

        Route::post('/password/verify', [
            ProfileController::class,
            'verifyCurrentPassword',
        ])->middleware('throttle:5,1')
            ->name('api.v1.profile.password.verify');

        Route::post('/avatar', [
            ProfileController::class,
            'uploadAvatar',
        ])->name('api.v1.profile.avatar.upload');

        Route::delete('/avatar', [
            ProfileController::class,
            'removeAvatar',
        ])->name('api.v1.profile.avatar.delete');
    });
