<?php

use App\Http\Controllers\Api\V1\Academic\AcademicYearController;
use App\Http\Controllers\Api\V1\Academic\MajorController;
use App\Http\Controllers\Api\V1\Academic\SemesterController;
use App\Http\Controllers\Api\V1\Academic\StudentEnrollmentController;
use App\Http\Controllers\Api\V1\Academic\StudentEnrollmentImportTemplateController;
use App\Http\Controllers\Api\V1\Academic\StudentEnrollmentImportController;
use App\Http\Controllers\Api\V1\Academic\SubjectController;
use App\Http\Controllers\Api\V1\Academic\SubjectOfferingController;
use App\Http\Controllers\Api\V1\Academic\SubjectOfferingImportTemplateController;
use App\Http\Controllers\Api\V1\Academic\SubjectOfferingImportController;
use App\Http\Controllers\Api\V1\Academic\YearLevelController;
use Illuminate\Support\Facades\Route;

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

        // Student Enrollment Import Template
        Route::get(
            'studentacademicenrollments/import-template',
            [StudentEnrollmentImportTemplateController::class, 'download']
        );

        // Student Enrollment Bulk Import
        Route::post(
            'studentacademicenrollments/import-preview',
            [StudentEnrollmentImportController::class, 'preview']
        );

        Route::post(
            'studentacademicenrollments/import',
            [StudentEnrollmentImportController::class, 'import']
        );

        Route::post(
            'studentacademicenrollments/import-error-report',
            [StudentEnrollmentImportController::class, 'downloadErrorReport']
        );

        // Complete all active student enrollments
        Route::post(
            'studentacademicenrollments/complete-all',
            [StudentEnrollmentController::class, 'completeAll']
        );

        Route::apiResource(
            'studentacademicenrollments',
            StudentEnrollmentController::class
        );
    });
