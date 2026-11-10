<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Academic Management API
Route::prefix('v1/academic')
    ->middleware('auth:sanctum')
    ->group(function () {

        Route::apiResource(
            'academic-years',
            AcademicYearController::class
        );

    });
