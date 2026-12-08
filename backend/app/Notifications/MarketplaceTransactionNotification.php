<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

final class MarketplaceTransactionNotification extends Notification
{
    public function __construct(string $id)
    {
        $this->id = $id;
    }

    public function broadcastType(): string
    {
        return 'marketplace_transaction';
    }
}
