<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Illuminate\Http\Client\Response;

class GeminiService
{
    /**
     * Existing text-only chat method.
     * Keep this for backward compatibility.
     */
    public function chat(
        array $messages,
        string $systemPrompt
    ): string {
        $contents = $this->formatMessages($messages);

        $response = $this->sendRequest([
            'systemInstruction' => [
                'parts' => [
                    ['text' => $systemPrompt],
                ],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.7,
                'maxOutputTokens' => 2048,
            ],
        ]);

        return $this->extractText($response);
    }

    /**
     * Chat with Gemini Function Calling.
     */

    public function chatWithTools(
        array $messages,
        string $systemPrompt,
        array $functionDeclarations,
        callable $toolExecutor
    ): string {
        $contents = $this->formatMessages($messages);

        $tools = [
            [
                'functionDeclarations' => $functionDeclarations,
            ],
        ];

        // Maximum 5 Gemini requests.
        for ($round = 0; $round < 5; $round++) {
            $response = $this->sendRequest([
                'systemInstruction' => [
                    'parts' => [
                        ['text' => $systemPrompt],
                    ],
                ],
                'contents' => $contents,
                'tools' => $tools,
                'generationConfig' => [
                    'temperature' => 0.7,
                    'maxOutputTokens' => 2048,
                ],
            ]);

            $modelContent = $response->json(
                'candidates.0.content'
            );

            if (!is_array($modelContent)) {
                throw new RuntimeException(
                    'Gemini returned an invalid response.'
                );
            }

            $parts = $modelContent['parts'] ?? [];

            $functionCalls = collect($parts)
                ->filter(fn($part) => isset($part['functionCall']))
                ->values();

            // No function call: return final answer.
            if ($functionCalls->isEmpty()) {
                return $this->extractText($response);
            }

            if ($round >= 4) {
                throw new RuntimeException(
                    'Gemini exceeded the maximum tool execution rounds.'
                );
            }

            // Normalize functionCall arguments before sending
            // the model response back to Gemini.
            foreach ($modelContent['parts'] as $index => $modelPart) {
                if (isset($modelPart['functionCall'])) {
                    $arguments = $modelPart['functionCall']['args'] ?? [];

                    if (is_array($arguments)) {
                        $modelContent['parts'][$index]['functionCall']['args'] =
                            (object) $arguments;
                    }
                }
            }

            // Preserve complete model response and thoughtSignature.
            $modelContent['role'] = 'model';
            $contents[] = $modelContent;

            $functionResponseParts = [];

            foreach ($functionCalls as $part) {
                $functionCall = $part['functionCall'];

                $name = $functionCall['name'] ?? '';
                $arguments = $functionCall['args'] ?? [];

                if ($arguments instanceof \stdClass) {
                    $arguments = (array) $arguments;
                }

                if (
                    !is_string($name) ||
                    $name === '' ||
                    !is_array($arguments)
                ) {
                    throw new RuntimeException(
                        'Gemini returned an invalid function call.'
                    );
                }

                // Execute only server-allowed tools.
                $result = $toolExecutor($name, $arguments);

                if (!is_array($result)) {
                    throw new RuntimeException(
                        'Tool execution returned an invalid result.'
                    );
                }

                $functionResponseParts[] = [
                    'functionResponse' => [
                        'name' => $name,
                        'response' => [
                            'result' => $result,
                        ],
                    ],
                ];
            }

            // Send tool results back to Gemini.
            $contents[] = [
                'role' => 'user',
                'parts' => $functionResponseParts,
            ];
        }

        throw new RuntimeException(
            'Gemini could not complete the request.'
        );
    }


    /**
     * Convert stored chat messages into Gemini contents.
     */
    private function formatMessages(array $messages): array
    {
        return collect($messages)
            ->map(function (array $message) {
                return [
                    'role' => $message['role'] === 'assistant'
                        ? 'model'
                        : 'user',
                    'parts' => [
                        ['text' => $message['content']],
                    ],
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Send a request to Gemini.
     */
    private function sendRequest(array $payload)
    {
        $apiKey = config('services.gemini.api_key');
        $model = config('services.gemini.model');
        $baseUrl = config('services.gemini.base_url');

        if (empty($apiKey)) {
            throw new RuntimeException(
                'Gemini API key is not configured.'
            );
        }

        try {
            $response = Http::timeout(60)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                ->post(
                    "{$baseUrl}/models/{$model}:generateContent",
                    $payload
                );

            if (!$response->successful()) {
                Log::error('Gemini API request failed', [
                    'status' => $response->status(),
                    'error' => $response->json('error.message'),
                ]);

                throw new RuntimeException(
                    'Gemini API request failed. HTTP status: '
                        . $response->status()
                );
            }

            return $response;
        } catch (RuntimeException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('Gemini connection error', [
                'message' => $exception->getMessage(),
            ]);

            throw new RuntimeException(
                'Gemini service is temporarily unavailable.',
                0,
                $exception
            );
        }
    }

    /**
     * Extract final text from Gemini response.
     */
    private function extractText(Response $response): string
    {
        $text = collect(
            $response->json('candidates.0.content.parts', [])
        )
            ->pluck('text')
            ->filter()
            ->implode("\n");

        if ($text === '') {
            throw new RuntimeException(
                'Gemini returned an empty response.'
            );
        }

        return $text;
    }
}
