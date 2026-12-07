<?php

namespace App\Notifications\PeerLearning;

use Illuminate\Notifications\Messages\BroadcastMessage;

/**
 * Keep peer-learning notifications persisted while also delivering them live.
 */
trait BroadcastsDatabaseNotification
{
    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toDatabase($notifiable));
    }
}
