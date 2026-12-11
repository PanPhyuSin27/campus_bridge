<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceListing;
use App\Models\User;
use App\Notifications\MarketplaceMatchNotification;
use App\Notifications\PeerLearning\AfterCommitBroadcastChannel;
use App\Services\Matching\Strategies\MarketplaceMatchingStrategy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MarketplaceMatchNotifier
{
    public function __construct(
        private readonly MarketplaceMatchingStrategy $strategy,
        private readonly AfterCommitBroadcastChannel $broadcast,
    ) {}

    public static function fingerprint(MarketplaceListing $listing): string
    {
        return hash('sha256', serialize($listing->only(['user_id', ...MarketplaceListing::MATCH_DISCOVERY_ATTRIBUTES])));
    }

    /**
     * The discovery job scores before locking. A changed source invalidates its remaining batch.
     *
     * @return bool Whether delivery can continue for the source's remaining candidates.
     */
    public function notify(int $sourceId, string $sourceFingerprint, int $candidateId, string $candidateFingerprint): bool
    {
        return DB::transaction(function () use ($sourceId, $sourceFingerprint, $candidateId, $candidateFingerprint): bool {
            $listings = MarketplaceListing::query()
                ->whereKey([$sourceId, $candidateId])
                ->orderBy('id')
                ->sharedLock()
                ->get()
                ->keyBy('id');

            $source = $listings->get($sourceId);
            if ($source === null || self::fingerprint($source) !== $sourceFingerprint
                || ! in_array($source->status, MarketplaceListing::AVAILABLE_STATUSES, true)) {
                return false;
            }

            $candidate = $listings->get($candidateId);
            if ($candidate === null || self::fingerprint($candidate) !== $candidateFingerprint) {
                return true;
            }

            $owners = User::query()
                ->whereKey([$source->user_id, $candidate->user_id])
                ->orderBy('id')
                ->sharedLock()
                ->get()
                ->keyBy('id');

            $viewer = $owners->get($source->user_id);
            if ($viewer === null || $viewer->status !== 'active' || $viewer->role !== 'student') {
                return false;
            }

            $candidateOwner = $owners->get($candidate->user_id);
            if ($candidateOwner === null || ! $this->strategy->pairIsEligible($source, $candidate, $viewer, $candidateOwner)) {
                return true;
            }

            [$supply, $wanted] = $source->listing_type === 'wanted' ? [$candidate, $source] : [$source, $candidate];
            [$supplyOwner, $wantedOwner] = $source === $supply ? [$viewer, $candidateOwner] : [$candidateOwner, $viewer];
            $this->store($supplyOwner, $supply, $wanted);
            $this->store($wantedOwner, $supply, $wanted);

            return true;
        }, 3);
    }

    private function store(User $recipient, MarketplaceListing $supply, MarketplaceListing $wanted): void
    {
        $notification = new MarketplaceMatchNotification($recipient, $supply, $wanted);

        try {
            DB::table('notifications')->insert([
                'id' => $notification->id,
                'type' => $notification->broadcastType(),
                'notifiable_type' => $recipient->getMorphClass(),
                'notifiable_id' => $recipient->id,
                'data' => json_encode($notification->toDatabase($recipient), JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return;
        }

        $this->broadcast->send($recipient, $notification);
    }
}
