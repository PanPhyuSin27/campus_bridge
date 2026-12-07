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

            'requester' => [
                'id' => $this->requester?->id,
                'name' => $this->requester?->name,
            ],

            'message' => $this->message,
            'status' => $this->status === 'completed' ? 'accepted' : $this->status,
            'state_version' => $this->state_version,

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'listing' => $this->listing ? [
                'id' => $this->listing->id,
                'title' => $this->listing->title,
                'description' => $this->listing->description,
                'price' => $this->listing->price,
                'listing_type' => $this->listing->listing_type,
                'condition' => $this->listing->condition,
                'status' => $this->listing->status,

                'user' => $this->listing->user ? [
                    'id' => $this->listing->user->id,
                    'name' => $this->listing->user->name,
                ] : null,

                'category' => $this->listing->category ? [
                    'id' => $this->listing->category->id,
                    'name' => $this->listing->category->name,
                ] : null,

                'images' => $this->listing->images
                    ->sortBy('sort_order')
                    ->values()
                    ->map(fn ($image) => [
                        'id' => $image->id,
                        'url' => $image->url,
                        'sort_order' => $image->sort_order,
                    ])
                    ->all(),
            ] : null,

            'seller_phone' => $this->seller_phone,
            'seller_message' => $this->seller_message,
            'meeting_at' => $this->meeting_at?->toISOString(),

            'confirmation' => (bool) $this->confirmation,

            'campus_location' => $this->campusLocation ? [
                'id' => $this->campusLocation->id,
                'name' => $this->campusLocation->name,
                'building' => $this->campusLocation->building,
                'display_name' => $this->campusLocation->display_name,
                'is_active' => (bool) $this->campusLocation->is_active,
            ] : null,
        ];
    }
}
