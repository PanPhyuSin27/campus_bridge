<?php

namespace App\Services\Notification;

use App\Models\User;
use App\Notifications\GlobalNotification;
use App\Repositories\Contracts\Notification\NotificationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class NotificationService
{
    public function __construct(
        protected NotificationRepositoryInterface $repository
    ) {}

    public function paginateForUser(
        User $user,
        ?int $perPage = null,
        bool $unreadOnly = false,
    ): LengthAwarePaginator {
        return $this->repository->paginateForUser($user, $perPage, $unreadOnly);
    }

    public function unreadCountForUser(User $user): int
    {
        return $this->repository->unreadCountForUser($user);
    }

    public function markAsRead(User $user, string $notificationId): void
    {
        $this->repository->markAsReadForUser($user, $notificationId);
    }

    public function markAllAsRead(User $user): int
    {
        return $this->repository->markAllAsReadForUser($user);
    }

    public function sendToUser(
        User $user,
        string $title,
        string $message,
        array $data = []
    ): void {
        $user->notify(
            new GlobalNotification($title, $message, $data)
        );
    }
}
