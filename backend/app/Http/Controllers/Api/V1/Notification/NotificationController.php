<?php

namespace App\Http\Controllers\Api\V1\Notification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\IndexNotificationsRequest;
use App\Http\Resources\Notification\NotificationResource;
use App\Models\User;
use App\Services\Marketplace\MarketplaceNotificationDestination;
use App\Services\Notification\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        protected NotificationService $service
    ) {}

    public function index(IndexNotificationsRequest $request, MarketplaceNotificationDestination $marketplaceDestinations)
    {
        /** @var User $user */
        $user = $request->user();

        $filters = $request->validated();
        $page = $this->service->paginateForUser(
            $user,
            $filters['per_page'] ?? null,
            unreadOnly: ($filters['filter'] ?? 'all') === 'unread',
        );
        request()->attributes->set(
            MarketplaceNotificationDestination::REQUEST_ATTRIBUTE,
            $marketplaceDestinations->forInboxPage($user, $page->items())
        );

        return NotificationResource::collection($page)->withQuery($filters);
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
