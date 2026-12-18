<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A domain error that is safe to expose to API clients. The machine-readable
 * error code lets the frontend show a specific toast without parsing text.
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, array<int, string>>  $errors
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 409,
        public readonly array $errors = [],
        public readonly array $data = []
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        $payload = [
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
        ];

        if ($this->errors !== []) {
            $payload['errors'] = $this->errors;
        }

        if ($this->data !== []) {
            $payload = array_merge($payload, $this->data);
        }

        return response()->json($payload, $this->status);
    }
}
