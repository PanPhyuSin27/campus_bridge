<?php

namespace App\Http\Resources\Marketplace;

use App\Models\ListingRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarketplaceRequestHistoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->resource->isMatched()) {
            return (new MarketplaceTransactionResource($this->resource))->toArray($request);
        }

        return [
            'intent' => ListingRequest::BROWSE,
            'status' => $this->resource->status,
        ] + (new ListingRequestResource($this->resource))->toArray($request);
    }
}
