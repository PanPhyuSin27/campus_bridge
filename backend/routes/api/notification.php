<?php

use App\Http\Controllers\Api\V1\Notification\NotificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/notifications')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {
        Route::get('/', [
            NotificationController::class,
            'index',
        ])->name('api.v1.notifications.index');

        Route::get('/unread-count', [
            NotificationController::class,
            'unreadCount',
        ])->name('api.v1.notifications.unread-count');

        Route::patch('/read-all', [
            NotificationController::class,
            'markAllAsRead',
        ])->name('api.v1.notifications.read-all');

        Route::patch('/{notificationId}/read', [
            NotificationController::class,
            'markRead',
        ])->name('api.v1.notifications.read');
    });
