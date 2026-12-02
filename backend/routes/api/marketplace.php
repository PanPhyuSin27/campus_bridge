<?php

use App\Http\Controllers\Api\V1\Marketplace\ListingRequestController;
use App\Http\Controllers\Api\V1\Marketplace\MarketplaceCategoryController;
use App\Http\Controllers\Api\V1\Marketplace\MarketplaceListingController;
use App\Http\Controllers\Api\V1\Marketplace\SavedListingController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/marketplace')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::apiResource(
            'categories',
            MarketplaceCategoryController::class
        );

        Route::get('/my-listings', [
            MarketplaceListingController::class,
            'myListings',
        ]);

        Route::apiResource(
            'listings',
            MarketplaceListingController::class
        );

        Route::get('/my-requests', [
            ListingRequestController::class,
            'myRequests',
        ]);

        Route::post('/listings/{listing}/requests', [
            ListingRequestController::class,
            'store',
        ]);

        Route::get('/listings/{listing}/requests', [
            ListingRequestController::class,
            'index',
        ]);

        Route::patch('/requests/{listingRequest}/confirm', [
            ListingRequestController::class,
            'confirm',
        ]);

        Route::post('/requests/{listingRequest}/accept', [
            ListingRequestController::class,
            'accept',
        ]);

        Route::patch('/requests/{listingRequest}/status', [
            ListingRequestController::class,
            'updateStatus',
        ]);

        Route::patch('/requests/{listingRequest}/cancel', [
            ListingRequestController::class,
            'cancel',
        ]);

        Route::patch('/listings/{listing}/release-schedule', [
            ListingRequestController::class,
            'releaseSchedule',
        ]);

        Route::patch('/listings/{listing}/complete', [
            ListingRequestController::class,
            'complete',
        ]);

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