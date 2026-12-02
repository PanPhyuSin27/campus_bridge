<?php

use App\Http\Controllers\Api\V1\StudyMaterial\StudyMaterialController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/study-materials')
    ->middleware('auth:sanctum')
    ->group(function () {

        Route::get('/', [
            StudyMaterialController::class,
            'index',
        ])->name('api.v1.study-materials.index');

        Route::get('/mine', [
            StudyMaterialController::class,
            'mine',
        ])->name('api.v1.study-materials.mine');

        Route::get('/bookmarks', [
            StudyMaterialController::class,
            'bookmarks',
        ])->name('api.v1.study-materials.bookmarks');

        Route::post('/', [
            StudyMaterialController::class,
            'store',
        ])->name('api.v1.study-materials.store');

        Route::patch('/{studyMaterial}', [
            StudyMaterialController::class,
            'update',
        ])->name('api.v1.study-materials.update');

        Route::delete('/{studyMaterial}', [
            StudyMaterialController::class,
            'destroy',
        ])->name('api.v1.study-materials.destroy');

        Route::get('/{studyMaterial}/download', [
            StudyMaterialController::class,
            'download',
        ])->name('api.v1.study-materials.download');

        Route::get('/{studyMaterial}/preview-url', [
            StudyMaterialController::class,
            'previewUrl',
        ])->name('api.v1.study-materials.preview-url');

        Route::post('/{studyMaterial}/bookmark', [
            StudyMaterialController::class,
            'bookmark',
        ])->name('api.v1.study-materials.bookmark');

        Route::delete('/{studyMaterial}/bookmark', [
            StudyMaterialController::class,
            'removeBookmark',
        ])->name('api.v1.study-materials.bookmark.remove');
    });