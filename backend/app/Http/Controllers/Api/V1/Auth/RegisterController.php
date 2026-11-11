<?php

namespace App\Http\Controllers\Api\V1\Auth;

use Illuminate\Routing\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;

class RegisterController extends Controller
{
    public function __construct(
        private AuthService $authService
    ) {}

   public function __invoke(RegisterRequest $request): JsonResponse
{
    $result = $this->authService->register(
        $request->validated()
    );

    return response()->json([
        'message' => 'Registration successful',
        'user' => $result['user'],
    ], 201);
}
}