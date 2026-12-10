<?php

namespace App\Notifications;

use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Ramsey\Uuid\Uuid;

final class MarketplaceMatchNotification extends Notification
{
    private readonly string $type;

    private readonly array $data;

    public function __construct(User $recipient, MarketplaceListing $supply, MarketplaceListing $wanted)
    {
        $key = "campusbridge:marketplace:match:{$supply->id}:{$wanted->id}:{$recipient->id}";
        $this->id = Uuid::uuid5(Uuid::NAMESPACE_URL, $key)->toString();

        $forWantedOwner = (int) $recipient->id === (int) $wanted->user_id;
        $direction = $forWantedOwner ? 'items' : 'wanted';
        $this->type = $forWantedOwner ? 'marketplace_matching_item_found' : 'marketplace_matching_wanted_found';
        $this->data = [
            'title' => $forWantedOwner ? 'New Matching Item Found' : 'New Matching Wanted Post',
            'message' => $forWantedOwner
                ? "A new {$supply->listing_type} listing matches your Wanted post \"{$wanted->title}\"."
                : "A student is looking for an item that matches your {$supply->listing_type} post \"{$supply->title}\".",
            'action_url' => "/marketplace/matched-items?direction={$direction}",
            'action_label' => 'View Match',
        ];
    }

    public function toDatabase(User $notifiable): array
    {
        return $this->data;
    }

    public function broadcastType(): string
    {
        return $this->type;
    }
}
