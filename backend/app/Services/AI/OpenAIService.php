<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Log;
use OpenAI\Laravel\Facades\OpenAI;
use Throwable;

class OpenAIService
{
    /**
     * Send a conversation to OpenAI and return the assistant response.
     */
    public function chat(
        array $messages,
        string $systemPrompt
    ): string {
        try {
            $response = OpenAI::chat()->create([
                'model' => 'gpt-4o-mini',
                'messages' => array_merge(
                    [
                        [
                            'role' => 'system',
                            'content' => $systemPrompt,
                        ],
                    ],
                    $messages
                ),
                'temperature' => 0.7,
            ]);

            return $response->choices[0]->message->content
                ?? 'Sorry, I could not generate a response.';
        } catch (Throwable $exception) {
            Log::error('OpenAI API request failed', [
                'message' => $exception->getMessage(),
            ]);

            throw new \RuntimeException(
                'AI service is temporarily unavailable. Please try again later.',
                0,
                $exception
            );
        }
    }
}
