<?php

namespace App\Jobs;

use App\Services\Marketplace\MarketplaceMatchNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeliverMarketplaceMatchNotifications implements ShouldQueue
{
    use Queueable;

    private const PAIRS_PER_BATCH = 12;

    private const BATCH_DELAY_SECONDS = 60;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var list<int> */
    public array $backoff = [15, 60];

    /** @param array<int, string> $candidates Candidate listing IDs and their scored fingerprints. */
    public function __construct(
        public readonly int $listingId,
        public readonly string $sourceFingerprint,
        public readonly array $candidates,
    ) {
        $this->onConnection('database');
    }

    public function handle(MarketplaceMatchNotifier $notifier): void
    {
        foreach (array_slice($this->candidates, 0, self::PAIRS_PER_BATCH, true) as $candidateId => $fingerprint) {
            if (! $notifier->notify($this->listingId, $this->sourceFingerprint, $candidateId, $fingerprint)) {
                return;
            }
        }

        $remaining = array_slice($this->candidates, self::PAIRS_PER_BATCH, preserve_keys: true);
        if ($remaining !== []) {
            self::dispatch($this->listingId, $this->sourceFingerprint, $remaining)->delay(self::BATCH_DELAY_SECONDS);
        }
    }
}
