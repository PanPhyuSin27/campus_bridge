<?php

namespace App\Http\Resources\Marketplace;

use App\Models\MarketplaceListingImage;
use Illuminate\Http\Request;

class MarketplaceMatchListingResource extends MarketplaceListingResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'images' => $this->whenLoaded('images', fn () => $this->images->map(
                fn (MarketplaceListingImage $image): array => [
                    'id' => $image->id,
                    'url' => $image->url,
                    'sort_order' => $image->sort_order,
                ],
            )),
        ];
    }
}
