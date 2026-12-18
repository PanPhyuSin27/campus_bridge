<?php

use App\Http\Controllers\Api\V1\PeerLearning\CustomTopicController;
use App\Http\Controllers\Api\V1\PeerLearning\MentoringBookingController;
use App\Http\Controllers\Api\V1\PeerLearning\MentorRecommendationController;
use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningMatchController;
use App\Http\Controllers\Api\V1\PeerLearning\PeerLearningRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/peer-learning')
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

        Route::post('requests/{peerLearningRequest}/matches', [
            PeerLearningMatchController::class,
            'store',
        ]);

        Route::get('requests/{peerLearningRequest}/mentor-recommendations', [
            MentorRecommendationController::class,
            'index',
        ]);

        Route::get('/incoming-requests', [
            PeerLearningMatchController::class,
            'incoming',
        ]);

        Route::get('/my-matches', [
            PeerLearningMatchController::class,
            'learnerMatches',
        ]);

        Route::get('/mentor/accepted-matches', [
            PeerLearningMatchController::class,
            'mentorAcceptedMatches',
        ]);

        Route::post('matches/{match}/confirm-changes', [
            PeerLearningMatchController::class,
            'confirmChanges',
        ]);

        Route::post('matches/{match}/accept', [
            PeerLearningMatchController::class,
            'accept',
        ]);

        Route::post('matches/{match}/reject', [
            PeerLearningMatchController::class,
            'reject',
        ]);

        Route::post('matches/{match}/cancel', [
            PeerLearningMatchController::class,
            'cancel',
        ]);

        Route::post('matches/{match}/bookings/propose', [
            MentoringBookingController::class,
            'propose',
        ]);

        Route::post('matches/{match}/bookings/review-conflicts', [
            MentoringBookingController::class,
            'reviewConflicts',
        ]);

        Route::get('/my-bookings', [
            MentoringBookingController::class,
            'learnerBookings',
        ]);

        Route::get('/mentor-bookings', [
            MentoringBookingController::class,
            'mentorBookings',
        ]);

        Route::get('bookings/{booking}', [
            MentoringBookingController::class,
            'show',
        ]);

        Route::post('bookings/{booking}/confirm', [
            MentoringBookingController::class,
            'confirm',
        ]);

        Route::post('bookings/{booking}/reject', [
            MentoringBookingController::class,
            'reject',
        ]);

        Route::post('bookings/{booking}/cancel', [
            MentoringBookingController::class,
            'cancel',
        ]);

        Route::post('bookings/{booking}/complete', [
            MentoringBookingController::class,
            'complete',
        ]);

        Route::get('posts/{mentorPost}/available-matches', [
            MentoringBookingController::class,
            'availableMatches',
        ]);

        Route::get('/custom-topics/recent', [
            CustomTopicController::class,
            'recent',
        ]);

        Route::post('/custom-topics', [
            CustomTopicController::class,
            'store',
        ]);

        Route::delete('/custom-topics/{customTopic}', [
            CustomTopicController::class,
            'destroy',
        ]);
    });
