<?php

namespace App\Http\Resources\Marketplace;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            // Buyer information
            'requester' => $this->requester ? [
                'id' => $this->requester->id,
                'name' => $this->requester->name,
            ] : null,

            // Buyer's original request
            'message' => $this->message,
            'status' => $this->status === 'completed' ? 'accepted' : $this->status,
            'state_version' => $this->state_version,
            'terms_snapshot' => $this->terms_snapshot,

            // Seller's schedule and response information
            'seller_phone' => $this->seller_phone,
            'seller_message' => $this->seller_message,
            'meeting_at' => $this->meeting_at?->toISOString(),

            // Buyer confirmation
            'confirmation' => (bool) $this->confirmation,

            // Meeting location
            'campus_location' => $this->campusLocation ? [
                'id' => $this->campusLocation->id,
                'name' => $this->campusLocation->name,
                'building' => $this->campusLocation->building,
                'display_name' => $this->campusLocation->display_name,
                'is_active' => (bool) $this->campusLocation->is_active,
            ] : null,

            // Listing information
            'listing' => $this->listing ? [
                'id' => $this->listing->id,
                'title' => $this->listing->title,
                'description' => $this->listing->description,
                'price' => $this->listing->price,
                'listing_type' => $this->listing->listing_type,
                'condition' => $this->listing->condition,
                'terms_version' => $this->listing->terms_version ?? 1,
                'status' => $this->listing->status,

                // Seller information
                'user' => $this->listing->user ? [
                    'id' => $this->listing->user->id,
                    'name' => $this->listing->user->name,
                ] : null,

                // Category information
                'category' => $this->listing->category ? [
                    'id' => $this->listing->category->id,
                    'name' => $this->listing->category->name,
                ] : null,

                // Listing images
                'images' => $this->listing->images
                    ->sortBy('sort_order')
                    ->values()
                    ->map(fn($image) => [
                        'id' => $image->id,
                        'url' => $image->url,
                        'sort_order' => $image->sort_order,
                    ])
                    ->all(),
            ] : null,

            // Timestamps
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
