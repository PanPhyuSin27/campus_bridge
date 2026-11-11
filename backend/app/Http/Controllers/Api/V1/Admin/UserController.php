<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Resources\Auth\AuthUserResource;
use App\Models\User;
use App\Services\Admin\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class UserController extends Controller
{
    public function __construct(
        private UserManagementService $userService
    ) {}

    public function update(
        UpdateUserRequest $request,
        User $user
    ): JsonResponse {

        $updatedUser = $this->userService->update(
            $user,
            $request->validated()
        );

        return response()->json([
            'message' => 'User updated successfully',
            'user' => new AuthUserResource($updatedUser),
        ], 200);
    }


    public function destroy(Request $request, User $user): JsonResponse
    {
        // Prevent admin from deleting their own account
        if ($request->user()->is($user)) {
            return response()->json([
                'message' => 'You cannot delete your own account.',
            ], 403);
        }

        $this->userService->delete($user);

        return response()->json([
            'message' => 'User deleted successfully.',
        ], 200);
    }


    public function index()
    {
        $students = $this->userService->getAllStudents();

        return AuthUserResource::collection($students);
    }
}
