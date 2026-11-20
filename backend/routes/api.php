<?php

use Illuminate\Support\Facades\Route;

// Academic Controllers
use App\Http\Controllers\Api\V1\Academic\AcademicYearController;
use App\Http\Controllers\Api\V1\Academic\MajorController;
use App\Http\Controllers\Api\V1\Academic\SemesterController;
use App\Http\Controllers\Api\V1\Academic\StudentEnrollmentController;
use App\Http\Controllers\Api\V1\Academic\SubjectController;
use App\Http\Controllers\Api\V1\Academic\SubjectOfferingController;
use App\Http\Controllers\Api\V1\Academic\YearLevelController;

// Admin Controllers
use App\Http\Controllers\Api\V1\Admin\UserController;

// Auth Controllers
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;

// Profile Controller
use App\Http\Controllers\Api\V1\Profile\ProfileController;

// Study Material Controller
use App\Http\Controllers\Api\V1\StudyMaterial\StudyMaterialController;


/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/auth')->group(function () {

    Route::post('/login', LoginController::class)
        ->name('api.v1.auth.login');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {

        Route::post('/logout', LogoutController::class);

        Route::get('/me', MeController::class);

    });

});


/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'active', 'role:admin'])
    ->group(function () {

        Route::post('/students', [UserController::class, 'store']);

        Route::get('/students', [UserController::class, 'index']);

        Route::patch('/users/{user}', [UserController::class, 'update']);

        Route::delete('/users/{user}', [UserController::class, 'destroy']);

    });


/*
|--------------------------------------------------------------------------
| Academic Year Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/academic')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        // Get latest academic year's start date
        Route::get(
            'academic-years/latest-start-date',
            [AcademicYearController::class, 'latestStartDate']
        );

        // Academic Year CRUD
        Route::apiResource(
            'academic-years',
            AcademicYearController::class
        );

    });


/*
|--------------------------------------------------------------------------
| Academic Management Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/academic')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::apiResource(
            'year-levels',
            YearLevelController::class
        );

        Route::apiResource(
            'majors',
            MajorController::class
        );

        Route::apiResource(
            'semesters',
            SemesterController::class
        );

        Route::apiResource(
            'subjects',
            SubjectController::class
        );

    });


/*
|--------------------------------------------------------------------------
| Subject Offering Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {

        Route::apiResource(
            'subject-offerings',
            SubjectOfferingController::class
        );

    });


/*
|--------------------------------------------------------------------------
| Student Academic Enrollment Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {

        Route::apiResource(
            'studentacademicenrollments',
            StudentEnrollmentController::class
        );

    });


/*
|--------------------------------------------------------------------------
| Profile Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/profile')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::post('/avatar', [
            ProfileController::class,
            'uploadAvatar',
        ])->name('api.v1.profile.avatar.upload');

    });


/*
|--------------------------------------------------------------------------
| Study Material Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/study-materials')
    ->middleware('auth:sanctum')
    ->group(function () {

        Route::post('/', [
            StudyMaterialController::class,
            'store',
        ])->name('api.v1.study-materials.store');

    });
