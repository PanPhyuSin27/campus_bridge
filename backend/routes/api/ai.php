
<?php

use App\Http\Controllers\Api\V1\AI\AIChatController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/ai')
    ->middleware(['auth:sanctum', 'active'])
    ->group(function () {

        Route::post('/chat', [
            AIChatController::class,
            'chat',
        ])->middleware('throttle:20,1')
            ->name('api.v1.ai.chat');

        // Get authenticated user's conversations
        Route::get('/conversations', [
            AIChatController::class,
            'conversations',
        ])->name('api.v1.ai.conversations');

        // Get one conversation with its messages
        Route::get('/conversations/{conversation}', [
            AIChatController::class,
            'showConversation',
        ])->name('api.v1.ai.conversations.show');
        // Delete one conversation
        Route::delete('/conversations/{conversation}', [
            AIChatController::class,
            'destroyConversation',
        ])->name('api.v1.ai.conversations.destroy');
    });
