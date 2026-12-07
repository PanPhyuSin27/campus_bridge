<?php

namespace App\Http\Resources\Notification;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'type' => $this->type,
<<<<<<< HEAD
            'data' => $this->data ?? [],
            'read_at' => $this->read_at
                ? Carbon::parse($this->read_at)->toISOString()
                : null,
            'created_at' => $this->created_at
                ? Carbon::parse($this->created_at)->toISOString()
=======
            'data' => $this->type === 'marketplace_transaction'
                ? $this->marketplaceData()
                : ($this->data ?? []),
            'read_at' => $this->read_at
                ? Carbon::parse($this->read_at, 'UTC')->utc()->toISOString()
                : null,
            'created_at' => $this->created_at
                ? Carbon::parse($this->created_at, 'UTC')->utc()->toISOString()
>>>>>>> 4f56b9447a2054fa47cbe52f64f7544deb8a67da
                : null,
        ];
    }

    private function marketplaceData(): array
    {
        $data = $this->data;
        $transactionId = (int) $data['transaction_id'];
        $title = match ($data['event']) {
            'offer_created' => 'New Marketplace offer',
            'request_created' => 'New Marketplace request',
            'buyer_confirmed' => 'Marketplace terms confirmed',
            'scheduled' => 'Marketplace meeting scheduled',
            'completed' => 'Marketplace handover recorded',
            'listing_changed' => 'Marketplace listing terms changed',
            'schedule_released' => 'Marketplace meeting released',
            'cancelled' => 'Marketplace transaction cancelled',
            'rejected' => 'Marketplace transaction declined',
            default => 'Marketplace transaction updated',
        };

        return [
            'event' => $data['event'],
            'transaction_id' => $transactionId,
            'title' => $title,
            'message' => "Open transaction #{$transactionId} to review the details.",
            'action_url' => '/my-requests?transaction='.$transactionId,
        ];
    }
}
