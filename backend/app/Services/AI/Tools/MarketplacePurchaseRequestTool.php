<?php

namespace App\Services\AI\Tools;

use App\Models\ListingRequest;
use App\Models\User;

class MarketplacePurchaseRequestTool
{
    /**
     * Get purchase requests submitted by the authenticated buyer.
     *
     * These are NOT requests received on the buyer's own listings.
     */
    public function getMyPurchaseRequests(User $buyer): array
    {
        $query = ListingRequest::query()
            ->where('requester_id', $buyer->id);

        $totalRequests = (clone $query)->count();

        $statusCounts = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn($count) => (int) $count)
            ->all();

        $requests = $query
            ->with([
                'listing:id,user_id,title,listing_type,price,status',
                'listing.user:id,name',
            ])
            ->latest()
            ->limit(100)
            ->get([
                'id',
                'listing_id',
                'requester_id',
                'status',
                'created_at',
            ]);

        $formattedRequests = $requests
            ->map(fn(ListingRequest $request): array => [
                'request_id' => $request->id,
                'listing_id' => $request->listing?->id,
                'listing_title' => $request->listing?->title,
                'listing_type' => $request->listing?->listing_type,
                'listing_price' => $request->listing?->price,
                'listing_status' => $request->listing?->status,
                'seller_id' => $request->listing?->user?->id,
                'seller_name' => $request->listing?->user?->name,
                'request_status' => $request->status,
                'created_at' => $request->created_at?->toDateTimeString(),
            ])
            ->values()
            ->all();

        return [
            'buyer_id' => $buyer->id,
            'total_requests' => $totalRequests,
            'request_status_counts' => $statusCounts,
            'requests' => $formattedRequests,
            'requests_returned' => count($formattedRequests),
            'requests_truncated' => $totalRequests > count($formattedRequests),
        ];
    }
}
