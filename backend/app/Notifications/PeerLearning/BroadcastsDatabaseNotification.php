<?php

namespace App\Notifications\PeerLearning;

/**
 * Persist notifications in the current transaction and broadcast on commit.
 */
trait BroadcastsDatabaseNotification
{
    public function via(object $notifiable): array
    {
        return ['database', AfterCommitBroadcastChannel::class];
    }
}
