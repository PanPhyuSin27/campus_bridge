
<?php

use Illuminate\Support\Facades\Route;

// ==========================================
// AUTH CONTROLLERS
// ==========================================
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\ForgotPasswordController;

// ==========================================
// ADMIN CONTROLLERS
// ==========================================
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\Campus\CampusLocationController;

// ==========================================
// ACADEMIC CONTROLLERS
// ==========================================
use App\Http\Controllers\Api\V1\Academic\AcademicYearController;
use App\Http\Controllers\Api\V1\Academic\MajorController;
use App\Http\Controllers\Api\V1\Academic\SemesterController;
use App\Http\Controllers\Api\V1\Academic\StudentEnrollmentController;
use App\Http\Controllers\Api\V1\Academic\SubjectController;
use App\Http\Controllers\Api\V1\Academic\SubjectOfferingController;
use App\Http\Controllers\Api\V1\Academic\YearLevelController;

// ==========================================
// PROFILE CONTROLLERS
// ==========================================
use App\Http\Controllers\Api\V1\Profile\ProfileController;

// ==========================================
// STUDY MATERIAL CONTROLLERS
// ==========================================
use App\Http\Controllers\Api\V1\StudyMaterial\StudyMaterialController;

// ==========================================
// MARKETPLACE CONTROLLERS
// ==========================================
use App\Http\Controllers\Api\V1\Marketplace\MarketplaceCategoryController;
use App\Http\Controllers\Api\V1\Marketplace\MarketplaceListingController;
use App\Http\Controllers\Api\V1\Marketplace\ListingRequestController;
use App\Http\Controllers\Api\V1\Marketplace\SavedListingController;

// ==========================================
// PEER LEARNING CONTROLLERS
// ==========================================
// Uncomment when Peer Learning module is ready.
// use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningRequestController;
// use App\Http\Controllers\Api\V1\PeerLearning\CustomTopicController;


// ==================================================
// API V1
// ==================================================

Route::prefix('v1')->group(function () {

    // ==================================================
    // 1. AUTHENTICATION
    // ==================================================

    Route::prefix('auth')->group(function () {

        // Public routes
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

        // Protected routes
        Route::middleware(['auth:sanctum', 'active'])->group(function () {

            Route::post('/logout', LogoutController::class);

            Route::get('/me', MeController::class);
        });
    });


    // ==================================================
    // 2. ADMIN MODULE
    // ==================================================

    Route::prefix('admin')
        ->middleware(['auth:sanctum', 'active', 'role:admin'])
        ->group(function () {

            // Student Management
            Route::get('/students', [
                UserController::class,
                'index',
            ]);

            Route::post('/students', [
                UserController::class,
                'store',
            ]);

            // User Management
            Route::patch('/users/{user}', [
                UserController::class,
                'update',
            ]);

            Route::delete('/users/{user}', [
                UserController::class,
                'destroy',
            ]);

            // Campus Location Management
            Route::apiResource(
                'campus/locations',
                CampusLocationController::class
            );

            Route::patch('/campus/locations/{id}/deactivate', [
                CampusLocationController::class,
                'deactivate',
            ]);
        });


    // ==================================================
    // 3. ACADEMIC MODULE
    // ==================================================

    Route::prefix('academic')
        ->middleware(['auth:sanctum', 'active'])
        ->group(function () {

            // Academic Years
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


    // ==================================================
    // 4. CAMPUS LOCATION MODULE
    // ==================================================

    Route::prefix('campus')
        ->middleware(['auth:sanctum', 'active'])
        ->group(function () {

            // Active campus locations for dropdowns.
            Route::get('/locations/active', [
                CampusLocationController::class,
                'activeLocations',
            ]);
        });


    // ==================================================
    // 5. PROFILE MODULE
    // ==================================================

    Route::prefix('profile')
        ->middleware(['auth:sanctum', 'active'])
        ->group(function () {

            Route::post('/avatar', [
                ProfileController::class,
                'uploadAvatar',
            ])->name('api.v1.profile.avatar.upload');
        });


    // ==================================================
    // 6. STUDY MATERIAL MODULE
    // ==================================================

    Route::prefix('study-materials')
        ->middleware(['auth:sanctum'])
        ->group(function () {

            Route::post('/', [
                StudyMaterialController::class,
                'store',
            ])->name('api.v1.study-materials.store');
        });


    // ==================================================
    // 7. MARKETPLACE MODULE
    // ==================================================

    Route::prefix('marketplace')
        ->middleware(['auth:sanctum', 'active'])
        ->group(function () {

            // ------------------------------------------
            // Categories
            // ------------------------------------------

            Route::apiResource(
                'categories',
                MarketplaceCategoryController::class
            );


            // ------------------------------------------
            // Listings
            // ------------------------------------------

            // Seller's own listings
            // Keep this before apiResource to avoid
            // matching "my-listings" as a listing ID.

            Route::get('/my-listings', [
                MarketplaceListingController::class,
                'myListings',
            ]);

            // Listing CRUD
            Route::apiResource(
                'listings',
                MarketplaceListingController::class
            );


            // ------------------------------------------
            // Listing Requests
            // ------------------------------------------

            // Buyer's own requests
            Route::get('/my-requests', [
                ListingRequestController::class,
                'myRequests',
            ]);

            // Buyer creates a request
            Route::post('/listings/{listing}/requests', [
                ListingRequestController::class,
                'store',
            ]);

            // Seller views requests for a listing
            Route::get('/listings/{listing}/requests', [
                ListingRequestController::class,
                'index',
            ]);

            // Buyer confirms updated listing
            Route::patch(
                '/requests/{listingRequest}/confirm',
                [ListingRequestController::class, 'confirm']
            );

            // Seller accepts and schedules a request
            Route::post(
                '/requests/{listingRequest}/accept',
                [ListingRequestController::class, 'accept']
            );

            // Seller updates request status
            Route::patch(
                '/requests/{listingRequest}/status',
                [ListingRequestController::class, 'updateStatus']
            );

            // Buyer cancels a request
            Route::patch(
                '/requests/{listingRequest}/cancel',
                [ListingRequestController::class, 'cancel']
            );


            // ------------------------------------------
            // Listing Schedule
            // ------------------------------------------

            Route::patch(
                '/listings/{listing}/release-schedule',
                [ListingRequestController::class, 'releaseSchedule']
            );

            // Complete listing
            Route::patch(
                '/listings/{listing}/complete',
                [ListingRequestController::class, 'complete']
            );


            // ------------------------------------------
            // Saved Listings
            // ------------------------------------------

            Route::get('/saved-listings', [
                SavedListingController::class,
                'index',
            ])->name('api.v1.marketplace.saved-listings.index');

            Route::post('/listings/{listing}/save', [
                SavedListingController::class,
                'store',
            ])->name('api.v1.marketplace.listings.save');

            Route::delete('/listings/{listing}/save', [
                SavedListingController::class,
                'destroy',
            ])->name('api.v1.marketplace.listings.unsave');
        });


    // ==================================================
    // 8. PEER LEARNING MODULE
    // ==================================================

    /*
    Route::prefix('peer-learning')
        ->middleware(['auth:sanctum', 'active'])
        ->group(function () {

            Route::get('/feed', [
                PeerLearningRequestController::class,
                'feed',
            ]);

            Route::apiResource(
                'requests',
                PeerLearningRequestController::class
            )->parameters([
                'requests' => 'peerLearningRequest',
            ]);

            Route::get('/custom-topics/recent', [
                CustomTopicController::class,
                'recent',
            ]);

            Route::post('/custom-topics', [
                CustomTopicController::class,
                'store',
            ]);
        });
    */
});
