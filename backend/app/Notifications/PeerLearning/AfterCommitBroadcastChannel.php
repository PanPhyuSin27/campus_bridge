<?php

namespace App\Notifications\PeerLearning;

use App\Models\User;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Notifications\Notification;

final class AfterCommitBroadcastChannel
{
    public function send(User $notifiable, Notification $notification): void
    {
        $event = new BroadcastNotificationCreated(
            $notifiable,
            $notification,
            $notification->toDatabase($notifiable),
        );

        $notifiable->getConnection()->afterCommit(fn () => event($event));
    }
}
