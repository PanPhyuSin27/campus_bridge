<?php

use App\Http\Controllers\Api\V1\Admin\Campus\CampusLocationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::get('/campus/locations/active', [
            CampusLocationController::class,
            'activeLocations',
        ]);
    });