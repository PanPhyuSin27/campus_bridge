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
use App\Http\Controllers\Api\V1\Admin\Campus\CampusLocationController;
use App\Http\Controllers\Api\V1\Admin\UserController;

// Authentication Controllers
use App\Http\Controllers\Api\V1\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;

// Marketplace Controllers
use App\Http\Controllers\Api\V1\Marketplace\MarketplaceCategoryController;
use App\Http\Controllers\Api\V1\Marketplace\MarketplaceListingController;

// Peer Learning Controllers
use App\Http\Controllers\Api\V1\PeerLearning\CustomTopicController;
use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningRequestController;

// Other Controllers
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use App\Http\Controllers\Api\V1\StudyMaterial\StudyMaterialController;


/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/auth')->group(function () {

    // Login
    Route::post('/login', LoginController::class)
        ->name('api.v1.auth.login');

    // Forgot Password
    Route::post(
        '/forgot-password',
        [ForgotPasswordController::class, 'sendOtp']
    )->middleware('throttle:3,1')
        ->name('api.v1.auth.forgot-password');

    // Reset Password
    Route::post(
        '/reset-password',
        [PasswordResetController::class, 'resetPassword']
    )->middleware('throttle:5,1');

    // Authenticated Routes
    Route::middleware(['auth:sanctum', 'active'])->group(function () {

        Route::post('/logout', LogoutController::class);

        Route::get('/me', MeController::class);

    });
});


/*
|--------------------------------------------------------------------------
| General Authenticated Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    Route::post('/logout', LogoutController::class);

    Route::get('/me', MeController::class);

});


/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'active', 'role:admin'])
    ->group(function () {

        // Create Student
        Route::post('/students', [UserController::class, 'store']);

        // Create Student with Academic Enrollment
        Route::post(
            '/students/with-enrollment',
            [UserController::class, 'storeWithEnrollment']
        );

        // Get Students
        Route::get('/students', [UserController::class, 'index']);

        // Update User
        Route::patch('/users/{user}', [UserController::class, 'update']);

        // Delete User
        Route::delete('/users/{user}', [UserController::class, 'destroy']);

        // Campus Location CRUD
        Route::apiResource(
            'campus/locations',
            CampusLocationController::class
        );

        // Deactivate Campus Location
        Route::patch(
            '/campus/locations/{id}/deactivate',
            [CampusLocationController::class, 'deactivate']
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

        // Academic Years
        Route::get(
            'academic-years/latest-start-date',
            [AcademicYearController::class, 'latestStartDate']
        );

        Route::apiResource(
            'academic-years',
            AcademicYearController::class
        );

        // Year Levels
        Route::apiResource(
            'year-levels',
            YearLevelController::class
        );

        // Majors
        Route::apiResource(
            'majors',
            MajorController::class
        );

        // Semesters
        Route::apiResource(
            'semesters',
            SemesterController::class
        );

        // Subjects
        Route::apiResource(
            'subjects',
            SubjectController::class
        );

        // Subject Offerings
        Route::apiResource(
            'subject-offerings',
            SubjectOfferingController::class
        );

        // Student Academic Enrollments
        Route::apiResource(
            'studentacademicenrollments',
            StudentEnrollmentController::class
        );
    });


/*
|--------------------------------------------------------------------------
| Peer Learning Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/peer-learning')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        // Peer Learning Requests
        Route::apiResource(
            'requests',
            PeerLearningRequestController::class
        );

        // Custom Topics
        Route::post(
            'custom-topics',
            [CustomTopicController::class, 'store']
        );

        Route::delete(
            'custom-topics/{customTopic}',
            [CustomTopicController::class, 'destroy']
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


/*
|--------------------------------------------------------------------------
| Campus Location Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1')
    ->middleware('auth:sanctum')
    ->group(function () {

        // Student and Admin: Active Location Dropdown
        Route::get(
            '/campus/locations/active',
            [CampusLocationController::class, 'activeLocations']
        );

    });


/*
|--------------------------------------------------------------------------
| Marketplace Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/marketplace')
    ->middleware('auth:sanctum')
    ->group(function () {

        // Marketplace Categories
        Route::apiResource(
            'categories',
            MarketplaceCategoryController::class
        );

        // Marketplace Listings
        Route::apiResource(
            'listings',
            MarketplaceListingController::class
        );

    });
