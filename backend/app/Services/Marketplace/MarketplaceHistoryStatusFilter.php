<?php

namespace App\Services\Marketplace;

use App\Models\ListingRequest;
use Illuminate\Database\Eloquent\Builder;

/**
 * Shared Marketplace history status semantics.
 *
 * This mirrors the existing UI/API behavior:
 * - "waiting" is a derived status: a Browse request that is still pending
 *   while its listing is reserved.
 * - The "pending" filter includes Waiting rows (nothing is filtered out).
 * - The "accepted" filter also includes "completed" rows.
 */
final class MarketplaceHistoryStatusFilter
{
    public const DERIVED_WAITING = 'waiting';

    public const UI_STATUSES = ['pending', 'waiting', 'accepted', 'rejected', 'cancelled', 'completed'];

    public static function displayStatus(string $intent, string $rawStatus, ?string $targetListingStatus): string
    {
        return $intent === ListingRequest::BROWSE && $rawStatus === 'pending' && $targetListingStatus === 'reserved'
            ? self::DERIVED_WAITING
            : $rawStatus;
    }

    /**
     * Apply the same status filter semantics used by the Marketplace UI/API.
     *
     * @param  Builder<ListingRequest>  $query
     */
    public static function apply(Builder $query, ?string $status): void
    {
        if ($status === null || $status === '') {
            return;
        }

        if ($status === self::DERIVED_WAITING) {
            $query->where('intent', ListingRequest::BROWSE)
                ->where('status', 'pending')
                ->whereHas('listing', fn (Builder $listing): Builder => $listing->where('status', 'reserved'));

            return;
        }

        // "pending" includes Waiting for Item Availability (browse pending on reserved listing).
        $query->whereIn('status', $status === 'accepted' ? ['accepted', 'completed'] : [$status]);
    }

    /**
     * Emit both underlying status counts and the derived UI filter counts.
     *
     * @param  array<string, int>  $rawCounts  Raw keyed status counts.
     */
    public static function summarize(array $rawCounts, int $waitingCount): array
    {
        $raw = [
            'pending' => (int) ($rawCounts['pending'] ?? 0),
            'accepted' => (int) ($rawCounts['accepted'] ?? 0),
            'rejected' => (int) ($rawCounts['rejected'] ?? 0),
            'cancelled' => (int) ($rawCounts['cancelled'] ?? 0),
            'completed' => (int) ($rawCounts['completed'] ?? 0),
        ];

        return [
            'total' => array_sum($raw),
            'raw_status_counts' => $raw,
            'ui_filter_counts' => [
                // "pending" filter returns every pending row, including waiting.
                'pending' => $raw['pending'],
                'waiting' => $waitingCount,
                // "accepted" filter returns accepted + completed.
                'accepted' => $raw['accepted'] + $raw['completed'],
                'completed' => $raw['completed'],
                'rejected' => $raw['rejected'],
                'cancelled' => $raw['cancelled'],
            ],
        ];
    }
}
