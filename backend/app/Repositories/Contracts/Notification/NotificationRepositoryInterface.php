<?php

namespace App\Repositories\Contracts\Notification;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface NotificationRepositoryInterface
{
    public function paginateForUser(
        User $user,
        ?int $perPage = null,
        bool $unreadOnly = false,
    ): LengthAwarePaginator;

    public function unreadCountForUser(User $user): int;

    public function markAsReadForUser(
        User $user,
        string $notificationId
    ): void;

    public function markAllAsReadForUser(User $user): int;
}
