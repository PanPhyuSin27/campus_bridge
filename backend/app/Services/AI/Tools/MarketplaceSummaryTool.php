<?php

namespace App\Services\AI\Tools;

use App\Models\User;
use App\Services\Marketplace\MarketplaceSummaryService;
use Illuminate\Support\Facades\Log;

/**
 * AI-facing wrapper around MarketplaceSummaryService.
 *
 * Accepts exactly one argument: "scope". Any other argument (including any
 * record identifier such as listing_id, request_id, offer_id, user_id) is
 * rejected before any database query runs. Only aggregate counts are returned.
 */
final class MarketplaceSummaryTool
{
    public function __construct(
        private readonly MarketplaceSummaryService $summaries,
    ) {}

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function summarize(User $user, array $arguments): array
    {
        $unexpected = $this->unexpectedArguments($arguments);

        if ($unexpected !== []) {
            Log::warning('Marketplace summary rejected unexpected arguments', [
                'user_id' => $user->id,
                'arguments' => array_keys($arguments),
            ]);

            return $this->error(
                'unexpected_arguments',
                'Only the scope argument is supported. Record identifiers are not accepted.'
            );
        }

        $scope = $arguments['scope'] ?? null;

        if (! is_string($scope) || ! $this->summaries->supports($scope)) {
            return $this->error(
                'unsupported_scope',
                'Ask for one of: my_listings, request_history, incoming_requests, sent_offers, received_offers.'
            );
        }

        try {
            return $this->summaries->summary($user, $scope);
        } catch (\InvalidArgumentException) {
            return $this->error('unsupported_scope', 'The requested summary scope is not supported.');
        }
    }

    /**
     * Return every argument key that is not the allowed "scope" argument.
     *
     * @param  array<string, mixed>  $arguments
     * @return list<string>
     */
    private function unexpectedArguments(array $arguments): array
    {
        return array_values(array_filter(
            array_keys($arguments),
            fn (string $key): bool => $key !== 'scope'
        ));
    }

    /** @return array{status: string, error: string, message: string} */
    private function error(string $code, string $message): array
    {
        return [
            'status' => 'error',
            'error' => $code,
            'message' => $message,
        ];
    }
}
