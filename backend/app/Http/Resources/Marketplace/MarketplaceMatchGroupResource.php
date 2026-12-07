<?php

namespace App\Http\Resources\Marketplace;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarketplaceMatchGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'source_listing' => new MarketplaceMatchListingResource($this->resource['source_listing']),
            'matches' => MarketplaceMatchResource::collection($this->resource['matches']),
            'match_count' => count($this->resource['matches']),
        ];
    }
}
