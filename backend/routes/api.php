<?php



use App\Http\Controllers\Api\V1\Auth\RegisterController;


use App\Http\Controllers\Api\V1\Academic\AcademicYearController;
use App\Http\Controllers\Api\V1\Academic\MajorController;
use App\Http\Controllers\Api\V1\Academic\SemesterController;
use App\Http\Controllers\Api\V1\Academic\StudentEnrollmentController;
use App\Http\Controllers\Api\V1\Academic\SubjectController;
use App\Http\Controllers\Api\V1\Academic\SubjectOfferingController;
use App\Http\Controllers\Api\V1\Academic\YearLevelController;
use App\Http\Controllers\Api\V1\Admin\Campus\CampusLocationController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;

use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Marketplace\ListingRequestController;
use App\Http\Controllers\Api\V1\Marketplace\MarketplaceCategoryController;
use App\Http\Controllers\Api\V1\Marketplace\MarketplaceListingController;
use App\Http\Controllers\Api\V1\Marketplace\SavedListingController;
use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningRequestController;
use App\Http\Controllers\Api\V1\PeerLearning\CustomTopicController;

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

Route::prefix('v1/auth')->group(function () {

    Route::post(
        '/forgot-password',
        [PasswordResetController::class, 'forgotPassword']
    )->middleware('throttle:3,1');
    Route::post('/verify-otp', [PasswordResetController::class, 'verifyOtp']);
    Route::post(
        '/reset-password',
        [PasswordResetController::class, 'resetPassword']
    )->middleware('throttle:5,1');
});

Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'active', 'role:admin'])
    ->group(function () {
        Route::post('/students', [UserController::class, 'store']);
        Route::get('/students', [UserController::class, 'index']);
        Route::patch('/users/{user}', [UserController::class, 'update']);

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
    ])->group(function () {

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
    ->middleware([
        'auth:sanctum',
        'active',
    ])
    ->middleware(['auth:sanctum', 'active'])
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



Route::prefix('v1')->middleware('auth:sanctum')->group(function () {

    // Student and Admin: Active location dropdown
    Route::get(
        '/campus/locations/active',
        [CampusLocationController::class, 'activeLocations']
    );

    // Admin: Campus location CRUD
    Route::prefix('admin')->group(function () {

        Route::apiResource(
            'campus/locations',
            CampusLocationController::class
        );
        Route::patch(
            '/campus/locations/{id}/deactivate',
            [CampusLocationController::class, 'deactivate']
        );
    });
});
Route::prefix('v1/marketplace')
    ->middleware('auth:sanctum')
    ->group(function () {
        // Seller's own listings
        Route::get(
            '/my-listings',
            [MarketplaceListingController::class, 'myListings']
        );

        Route::apiResource(
            'categories',
            MarketplaceCategoryController::class
        );

        Route::apiResource(
            'listings',
            MarketplaceListingController::class
        );
        Route::post(
            '/requests/{listingRequest}/accept',
            [ListingRequestController::class, 'accept']
        );
    });
Route::prefix('v1/auth')->group(function () {

    Route::post(
        '/forgot-password',
        [ForgotPasswordController::class, 'sendOtp']
    )->name('api.v1.auth.forgot-password');
});



Route::middleware('auth:sanctum')
    ->prefix('v1/marketplace')
    ->group(function () {

        Route::post(
            '/listings/{listing}/requests',
            [ListingRequestController::class, 'store']
        );

        Route::get(
            '/my-requests',
            [ListingRequestController::class, 'myRequests']
        );
        Route::patch(
            '/requests/{listingRequest}/confirm',
            [ListingRequestController::class, 'confirm']
        );

        Route::get(
            '/listings/{listing}/requests',
            [ListingRequestController::class, 'index']
        );

        Route::patch(
            '/requests/{listingRequest}/status',
            [ListingRequestController::class, 'updateStatus']
        );

        Route::patch(
            '/requests/{listingRequest}/cancel',
            [ListingRequestController::class, 'cancel']
        );
        Route::patch(
            '/listings/{listing}/release-schedule',
            [ListingRequestController::class, 'releaseSchedule']
        );

        Route::patch(
            '/listings/{listing}/complete',
            [ListingRequestController::class, 'complete']
        );
    });
Route::prefix('v1/marketplace')
    ->middleware('auth:sanctum')
    ->group(function () {

        // Saved listings
        Route::get(
            '/saved-listings',
            [SavedListingController::class, 'index']
        )->name('api.v1.marketplace.saved-listings.index');

        // Save / Unsave listing
        Route::post(
            '/listings/{listing}/save',
            [SavedListingController::class, 'store']
        )->name('api.v1.marketplace.listings.save');

        Route::delete(
            '/listings/{listing}/save',
            [SavedListingController::class, 'destroy']
        )->name('api.v1.marketplace.listings.unsave');
    });
