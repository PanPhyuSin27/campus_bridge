<?php

use App\Http\Controllers\Api\V1\Academic\AcademicYearController;
use App\Http\Controllers\Api\V1\Academic\MajorController;
use App\Http\Controllers\Api\V1\Academic\SemesterController;
use App\Http\Controllers\Api\V1\Academic\StudentEnrollmentController;
use App\Http\Controllers\Api\V1\Academic\SubjectController;
use App\Http\Controllers\Api\V1\Academic\SubjectOfferingController;
use App\Http\Controllers\Api\V1\Academic\SubjectOfferingImportTemplateController;
use App\Http\Controllers\Api\V1\Academic\YearLevelController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Academic\SubjectOfferingImportController;

Route::prefix('v1/academic')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::get(
            '/academic-years/latest-start-date',
            [AcademicYearController::class, 'latestStartDate']
        );

        Route::apiResource(
            'academic-years',
            AcademicYearController::class
        );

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
        Route::get(
            'subject-offerings/import-template',
            [SubjectOfferingImportTemplateController::class, 'download']
        );
        // Route::post(
        //     'subject-offerings/import-preview',
        //     [SubjectOfferingImportController::class, 'preview']
        // );
        Route::post(
            'subject-offerings/import',
            [SubjectOfferingImportController::class, 'import']
        );
        Route::post(
            'subject-offerings/import-preview',
            [SubjectOfferingImportController::class, 'preview']
        );

        Route::post(
            'subject-offerings/import-error-report',
            [SubjectOfferingImportController::class, 'downloadErrorReport']
        );

        Route::post(
            'subject-offerings/import',
            [SubjectOfferingImportController::class, 'import']
        );

        Route::apiResource(
            'subject-offerings',
            SubjectOfferingController::class
        );

        Route::apiResource(
            'studentacademicenrollments',
            StudentEnrollmentController::class
        );
    });
