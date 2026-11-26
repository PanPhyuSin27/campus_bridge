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
use App\Http\Controllers\Api\V1\Marketplace\MarketplaceCategoryController;
use App\Http\Controllers\Api\V1\Marketplace\MarketplaceListingController;
use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningMatchController;
use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningRequestController;
use App\Http\Controllers\Api\V1\PeerLearning\CustomTopicController;

use App\Http\Controllers\Api\V1\Profile\ProfileController;
use App\Http\Controllers\Api\V1\StudyMaterial\StudyMaterialController;
use Illuminate\Support\Facades\Route;

// use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningRequestController;
// use App\Http\Controllers\Api\V1\PeerLearning\CustomTopicController;
//Mentor
use App\Http\Controllers\Api\V1\Mentor\MentorDiscoveryController;
use App\Http\Controllers\Api\V1\Mentor\MentorProfileController;
use App\Http\Controllers\Api\V1\Mentor\MentorPostController;

Route::prefix('v1/auth')->group(function () {

    Route::post('/login', LoginController::class)
        ->name('api.v1.auth.login');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {

        Route::post('/logout', LogoutController::class);

        Route::get('/me', MeController::class)
            ->middleware('active');
        Route::get('/me', MeController::class)
            ->middleware('active');
    });
});

Route::prefix('v1/auth')->group(function () {

    Route::post(
        '/forgot-password',
        [PasswordResetController::class, 'forgotPassword']
    )->middleware('throttle:3,1');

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
// Peer Learning Request Routes
Route::prefix('v1/peer-learning')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::get('feed', [PeerLearningRequestController::class, 'feed']);

        Route::apiResource('requests', PeerLearningRequestController::class)
            ->parameters([
                'requests' => 'peerLearningRequest',
            ]);

        Route::post('requests/{peerLearningRequest}/matches', [
            PeerLearningMatchController::class,
            'store',
        ]);
        Route::get('incoming-requests', [
            PeerLearningMatchController::class,
            'incoming',
        ]);
        Route::post('matches/{match}/accept', [
            PeerLearningMatchController::class,
            'accept',
        ]);
        Route::post('matches/{match}/reject', [
            PeerLearningMatchController::class,
            'reject',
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
    ->middleware(['auth:sanctum', 'active'])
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
        Route::apiResource(
            'categories',
            MarketplaceCategoryController::class
        );

        Route::apiResource(
            'listings',
            MarketplaceListingController::class
        );
    });
Route::prefix('v1/auth')->group(function () {

    Route::post(
        '/forgot-password',
        [ForgotPasswordController::class, 'sendOtp']
    )->name('api.v1.auth.forgot-password');
});
//Mentor
// Mentor Profile Management
Route::prefix('v1/mentor')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::post('/profile', [
            MentorProfileController::class,
            'store',
        ]);

        Route::get('/profile', [
            MentorProfileController::class,
            'show',
        ]);

        Route::patch('/profile', [
            MentorProfileController::class,
            'update',
        ]);

        Route::post('/profile/deactivate', [
            MentorProfileController::class,
            'deactivate',
        ]);

        Route::post('/profile/reactivate', [
            MentorProfileController::class,
            'reactivate',
        ]);

        Route::post('/posts', [MentorPostController::class, 'store']);
        Route::get('/posts', [MentorPostController::class, 'index']);
        Route::get('/posts/{post}', [MentorPostController::class, 'show']);
        Route::patch('/posts/{post}', [MentorPostController::class, 'update']);
        Route::post('/posts/{post}/publish', [MentorPostController::class, 'publish']);
        Route::post('/posts/{post}/pause', [MentorPostController::class, 'pause']);
        Route::post('/posts/{post}/resume', [MentorPostController::class, 'resume']);
        Route::post('/posts/{post}/archive', [MentorPostController::class, 'archive']);
    });

// Mentor Discovery (learner-facing, read-only)
Route::prefix('v1/mentors')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {
        Route::get('/', [MentorDiscoveryController::class, 'index']);

        // Static routes must be registered before /{mentorProfile}.
        Route::get('/filters', [MentorDiscoveryController::class, 'filters']);
        Route::get('/posts/{post}', [MentorDiscoveryController::class, 'post'])
            ->whereNumber('post');

        Route::get('/{mentorProfile}', [MentorDiscoveryController::class, 'show'])
            ->whereNumber('mentorProfile');
    });
