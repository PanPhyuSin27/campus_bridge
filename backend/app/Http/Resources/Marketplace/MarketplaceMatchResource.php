<?php

namespace App\Http\Resources\Marketplace;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarketplaceMatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'listing' => new MarketplaceMatchListingResource($this->resource['candidate_listing']),
            'match' => [
                'score' => $this->resource['score'],
                'evidence' => $this->resource['evidence'],
                'semantic_status' => $this->resource['semantic_status'],
                'reasons' => $this->resource['reasons'],
            ],
        ];
    }
}
