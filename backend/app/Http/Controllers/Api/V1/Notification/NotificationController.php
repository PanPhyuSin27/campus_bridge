<?php

namespace App\Http\Controllers\Api\V1\Notification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\IndexNotificationsRequest;
use App\Http\Resources\Notification\NotificationResource;
use App\Models\User;
use App\Services\Notification\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        protected NotificationService $service
    ) {}

    public function index(IndexNotificationsRequest $request)
    {
        /** @var User $user */
        $user = $request->user();

        $perPage = $request->validated()['per_page'] ?? null;

        return NotificationResource::collection(
            $this->service->paginateForUser($user, $perPage)
        );
    }

    public function unreadCount(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'unread_count' => $this->service->unreadCountForUser($user),
            ],
        ]);
    }

    public function markRead(
        Request $request,
        string $notificationId
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $this->service->markAsRead($user, $notificationId);

        return response()->json([
            'message' => 'Notification marked as read.',
        ]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updatedCount = $this->service->markAllAsRead($user);

        return response()->json([
            'message' => 'Notifications marked as read.',
            'updated_count' => $updatedCount,
        ]);
    }
}