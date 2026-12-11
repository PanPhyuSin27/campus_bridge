<?php

namespace App\Jobs;

use App\Models\MarketplaceListing;
use App\Services\Marketplace\MarketplaceMatchNotifier;
use App\Services\Marketplace\MarketplaceRecommendationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DiscoverMarketplaceMatches implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var list<int> */
    public array $backoff = [15, 60];

    public function __construct(public readonly int $listingId)
    {
        $this->onConnection('database');
    }

    public function handle(MarketplaceRecommendationService $recommendations): void
    {
        $source = MarketplaceListing::query()->find($this->listingId);
        if ($source === null) {
            return;
        }

        $candidates = [];
        foreach ($recommendations->forMatchDiscovery($source)->matches as $match) {
            $candidate = $match->candidate->payload['listing'];
            $candidates[$candidate->id] = MarketplaceMatchNotifier::fingerprint($candidate);
        }

        if ($candidates !== []) {
            DeliverMarketplaceMatchNotifications::dispatch(
                $this->listingId, MarketplaceMatchNotifier::fingerprint($source), $candidates,
            );
        }
    }
}
