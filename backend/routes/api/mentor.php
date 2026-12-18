<?php

use App\Http\Controllers\Api\V1\Mentor\MentorDiscoveryController;
use App\Http\Controllers\Api\V1\Mentor\MentorPostController;
use App\Http\Controllers\Api\V1\Mentor\MentorPostRequestController;
use App\Http\Controllers\Api\V1\Mentor\MentorProfileController;
use Illuminate\Support\Facades\Route;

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

        Route::post('/posts', [
            MentorPostController::class,
            'store',
        ]);

        Route::get('/posts', [
            MentorPostController::class,
            'index',
        ]);

        Route::get('/posts/{post}', [
            MentorPostController::class,
            'show',
        ]);

        Route::patch('/posts/{post}', [
            MentorPostController::class,
            'update',
        ]);

        Route::delete('/posts/{post}', [
            MentorPostController::class,
            'destroy',
        ]);

        Route::post('/posts/{post}/publish', [
            MentorPostController::class,
            'publish',
        ]);

        Route::post('/posts/{post}/pause', [
            MentorPostController::class,
            'pause',
        ]);

        Route::post('/posts/{post}/resume', [
            MentorPostController::class,
            'resume',
        ]);

        Route::post('/posts/{post}/archive', [
            MentorPostController::class,
            'archive',
        ]);
    });

// Learner-facing Mentor Discovery
Route::prefix('v1/mentors')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::get('/', [
            MentorDiscoveryController::class,
            'index',
        ]);

        // Static routes must be registered before /{mentorProfile}.
        Route::get('/filters', [
            MentorDiscoveryController::class,
            'filters',
        ]);

        Route::get('/published-posts', [
            MentorDiscoveryController::class,
            'publishedPosts',
        ])->middleware('role:student');

        Route::get('/posts/{post}', [
            MentorDiscoveryController::class,
            'post',
        ])->whereNumber('post');

        Route::post('/posts/{mentorPost}/requests', [
            MentorPostRequestController::class,
            'store',
        ])->whereNumber('mentorPost');

        Route::get('/{mentorProfile}', [
            MentorDiscoveryController::class,
            'show',
        ])->whereNumber('mentorProfile');
    });
