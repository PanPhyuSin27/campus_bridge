<?php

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
<<<<<<< HEAD
=======
use App\Http\Controllers\Api\V1\PeerLearning\CustomTopicController;
use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningRequestController;
>>>>>>> develop
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\StudyMaterial\StudyMaterialController;


// use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningRequestController;
// use App\Http\Controllers\Api\V1\PeerLearning\CustomTopicController;



Route::prefix('v1/auth')->group(function () {

    Route::post('/login', LoginController::class)
        ->name('api.v1.auth.login');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {

        Route::post('/logout', LogoutController::class);

       Route::get('/me', MeController::class)
    ->middleware('active');
    });

});

Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'active', 'role:admin'])
    ->group(function () {
        Route::post('/students', [UserController::class, 'store']);
        Route::get('/students', [UserController::class, 'index']);
        Route::patch('/users/{user}', [UserController::class, 'update']);
<<<<<<< HEAD

        Route::delete('/users/{user}', [UserController::class, 'destroy']);
    });
    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/logout', LogoutController::class);

        Route::get('/me', MeController::class);
    });

Route::prefix('v1/admin')
    ->middleware([
        'auth:sanctum',
        'active',
        'role:admin',
    ])
    ->group(function () {
        Route::get('/students', [UserController::class, 'index']);
        Route::patch('/users/{user}', [UserController::class, 'update']);

=======
>>>>>>> develop
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
    });

// Academic Year Routes
// Academic Management API
Route::prefix('v1/academic')
<<<<<<< HEAD
    ->middleware([
        'auth:sanctum',
        'active',
    ])
=======
    ->middleware(['auth:sanctum', 'active'])
>>>>>>> develop
    ->group(function () {

        Route::apiResource(
            'academic-years',
            AcademicYearController::class
        );
    });
/*
// Peer Learning Request Routes
Route::prefix('v1/peer-learning')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::get('feed', [PeerLearningRequestController::class, 'feed']);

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
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::post('/avatar', [
            ProfileController::class,
            'uploadAvatar',
        ])->name('api.v1.profile.avatar.upload');
    });

Route::prefix('v1/study-materials')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::post('/', [StudyMaterialController::class, 'store'])
            ->name('api.v1.study-materials.store');
    });

Route::prefix('v1/academic')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {
        Route::apiResource(
            'year-levels',
            YearLevelController::class
        );
    });

Route::prefix('v1/academic')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {
        Route::apiResource(
            'majors',
            MajorController::class
        );
    });

Route::prefix('v1/academic')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {
        Route::apiResource(
            'semesters',
            SemesterController::class
        );
    });

Route::prefix('v1/academic')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {
        Route::apiResource(
            'subjects',
            SubjectController::class
        );
    });
<<<<<<< HEAD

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
            'studentacademicenrollments',
            StudentEnrollmentController::class
        );
    });

=======
>>>>>>> develop
