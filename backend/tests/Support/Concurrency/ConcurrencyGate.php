<?php

namespace Tests\Support\Concurrency;

use RuntimeException;

/**
 * File-based coordination for the concurrency workers. The signal files let
 * the parent test observe when a worker holds a database lock, and the release
 * file lets the parent decide which worker continues first.
 */
final class ConcurrencyGate
{
    private bool $fired = false;

    public function __construct(
        private readonly ?string $beforeSignal = null,
        private readonly ?string $afterSignal = null,
        private readonly ?string $releaseFile = null,
        private readonly float $timeoutSeconds = 30.0
    ) {}

    public function before(): void
    {
        if ($this->beforeSignal !== null) {
            file_put_contents($this->beforeSignal, (string) getmypid());
        }
    }

    /**
     * Fire the before-signal at most once per worker process. Used by paths
     * that lock the same row twice inside one transaction.
     */
    public function beforeOnce(): void
    {
        if ($this->fired) {
            return;
        }

        $this->fired = true;
        $this->before();
    }

    public function after(): void
    {
        if ($this->afterSignal !== null) {
            file_put_contents($this->afterSignal, (string) getmypid());
        }
    }

    public function waitForRelease(): void
    {
        if ($this->releaseFile === null) {
            return;
        }

        $deadline = microtime(true) + $this->timeoutSeconds;

        while (! file_exists($this->releaseFile)) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException(
                    'Concurrency gate timed out waiting for release: '.$this->releaseFile
                );
            }

            usleep(1000);
        }
    }
}
