<?php

namespace App\Services\Marketplace;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class LegacyMarketplaceReservations
{
    /**
     * Inspect existing Browse history. Call with legacy Marketplace writers quiesced for backfill.
     *
     * @return array{reservations: array<int, int>, completed: list<int>, issues: list<array<string, mixed>>}
     */
    public function inspect(): array
    {
        $accepted = DB::table('listing_requests')
            ->where('status', 'accepted')->orderBy('id')->get([
                'id', 'listing_id', 'requester_id', 'confirmation', 'meeting_at',
            ])->groupBy('listing_id');
        $listings = DB::table('marketplace_listings')
            ->where('status', 'reserved')->orWhereIn('id', $accepted->keys())
            ->orderBy('id')->get(['id', 'status', 'user_id'])->keyBy('id');

        $reservations = [];
        $completed = [];
        $issues = [];
        foreach ($accepted->keys()->merge($listings->keys())->unique()->sort() as $listingId) {
            $listing = $listings->get($listingId);
            $requests = $accepted->get($listingId, collect());
            $request = $requests->first();
            $issue = match (true) {
                $listing === null => 'missing_listing',
                $requests->count() === 0 => 'reserved_without_accepted_request',
                $requests->count() > 1 => 'multiple_accepted_requests',
                (int) $request->requester_id === (int) $listing->user_id => 'self_request',
                ! in_array($listing->status, ['reserved', 'sold'], true) => 'accepted_on_unavailable_state',
                ! $request->confirmation || $request->meeting_at === null => 'accepted_without_reviewed_schedule',
                default => null,
            };

            if ($issue !== null) {
                $issues[] = ['listing_id' => $listingId, 'request_ids' => $requests->pluck('id')->all(), 'issue' => $issue];
            } elseif ($listing->status === 'sold') {
                $completed[] = (int) $request->id;
            } else {
                $reservations[$listingId] = (int) $request->id;
            }
        }

        return compact('reservations', 'completed', 'issues');
    }

    public function backfill(): void
    {
        DB::transaction(function (): void {
            $plan = $this->inspect();
            if ($plan['issues'] !== []) {
                throw new RuntimeException('Legacy Marketplace reconciliation required: '.json_encode($plan['issues'], JSON_THROW_ON_ERROR));
            }

            foreach ($plan['reservations'] as $listingId => $requestId) {
                $owner = DB::table('marketplace_listing_reservations')->where('listing_id', $listingId)->value('listing_request_id');
                if ($owner === null) {
                    DB::table('marketplace_listing_reservations')->insert([
                        'listing_id' => $listingId,
                        'listing_request_id' => $requestId,
                        'reopen_status' => 'pending',
                    ]);
                } elseif ((int) $owner !== $requestId) {
                    throw new RuntimeException("Unexpected reservation owner for Marketplace listing {$listingId}.");
                }
            }

            DB::table('listing_requests')->whereIn('id', $plan['completed'])->update(['status' => 'completed']);
        });
    }
}
