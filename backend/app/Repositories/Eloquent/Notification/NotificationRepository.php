<?php

namespace App\Repositories\Eloquent\Notification;

use App\Models\User;
use App\Repositories\Contracts\Notification\NotificationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class NotificationRepository implements NotificationRepositoryInterface
{
    private const DEFAULT_PER_PAGE = 12;

    public function paginateForUser(
        User $user,
        ?int $perPage = null,
        bool $unreadOnly = false,
    ): LengthAwarePaginator {
        $notifications = $unreadOnly ? $user->unreadNotifications() : $user->notifications();

        return $notifications->orderByDesc('id')
            ->paginate($perPage ?? self::DEFAULT_PER_PAGE);
    }

    public function unreadCountForUser(User $user): int
    {
        return $user->notifications()
            ->whereNull('read_at')
            ->count();
    }

    public function markAsReadForUser(
        User $user,
        string $notificationId
    ): void {
        $notification = $user->notifications()
            ->whereKey($notificationId)
            ->firstOrFail();

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }
    }

    public function markAllAsReadForUser(User $user): int
    {
        return $user->notifications()
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
            ]);
    }
}
