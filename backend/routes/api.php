<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Auth\RegisterController;

use App\Http\Controllers\Api\V1\Academic\AcademicYearController;
use App\Http\Controllers\Api\V1\Academic\MajorController;
use App\Http\Controllers\Api\V1\Academic\SemesterController;
use App\Http\Controllers\Api\V1\Academic\StudentEnrollmentController;
use App\Http\Controllers\Api\V1\Academic\SubjectController;
use App\Http\Controllers\Api\V1\Academic\SubjectOfferingController;
use App\Http\Controllers\Api\V1\Academic\YearLevelController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;

/*
=======
use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningRequestController;
use App\Http\Controllers\Api\V1\PeerLearning\CustomTopicController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;

>>>>>>> ef2497540feeca11ec36e5528762a7d7db45644e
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
});*/

Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'role:admin'])
    ->group(function () {
        Route::get('/students', [UserController::class, 'index']);
        Route::patch('/users/{user}', [UserController::class, 'update']);

        Route::delete('/users/{user}', [UserController::class, 'destroy']);
    });
    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/logout', LogoutController::class);

        Route::get('/me', MeController::class);
    });


Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'role:admin'])
    ->group(function () {
        Route::get('/students', [UserController::class, 'index']);
        Route::patch('/users/{user}', [UserController::class, 'update']);

        Route::delete('/users/{user}', [UserController::class, 'destroy']);
    });

// Academic Year Routes
// Academic Management API
Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {

        Route::apiResource(
            'academic-years',
            AcademicYearController::class
        );
    });
/*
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
*/
Route::prefix('v1/profile')
    ->middleware('auth:sanctum')
    ->group(function () {

        Route::post('/avatar', [
            ProfileController::class,
            'uploadAvatar'
        ])->name('api.v1.profile.avatar.upload');
    });

Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::apiResource(
            'year-levels',
            YearLevelController::class
        );
    });

Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::apiResource(
            'majors',
            MajorController::class
        );
    });

Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::apiResource(
            'semesters',
            SemesterController::class
        );
    });

Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::apiResource(
            'subjects',
            SubjectController::class
        );
    });

Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::apiResource(
            'subject-offerings',
            SubjectOfferingController::class
        );
    });

Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::apiResource(
            'StudentAcademicEnrollments',
            StudentEnrollmentController::class
        );
    });

