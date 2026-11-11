
<?php

use App\Http\Controllers\Api\V1\Academic\AcademicYearController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningRequestController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\PeerLearning\CustomTopicController;

// Authentication Routes
Route::prefix('v1/auth')->group(function () {

    Route::post('/register', RegisterController::class)
        ->name('api.v1.auth.register');

    Route::post('/login', LoginController::class)
        ->name('api.v1.auth.login');

    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/logout', LogoutController::class);

        Route::get('/me', MeController::class);
    });
});

Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'role:admin'])
    ->group(function () {
        Route::get('/students', [UserController::class, 'index']);
        Route::patch('/users/{user}', [UserController::class, 'update']);

        Route::delete('/users/{user}', [UserController::class, 'destroy']);
    });

// Academic Year Routes
Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {

        Route::apiResource(
            'academic-years',
            AcademicYearController::class
        );
    });

// Peer Learning Request Routes
Route::prefix('v1/peer-learning')
    ->middleware('auth:sanctum')
    ->group(function () {

        Route::apiResource('requests', PeerLearningRequestController::class)
            ->parameters([
                'requests' => 'peerLearningRequest',
            ]);

        Route::get('custom-topics/recent', [
            CustomTopicController::class,
            'recent',
            ]);

        Route::post('custom-topics', [
            CustomTopicController::class,
            'store',
        ]);
    });

