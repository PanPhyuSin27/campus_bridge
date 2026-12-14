<?php

namespace App\Services\AI\Tools;

use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\Marketplace\MarketplaceHistoryStatusFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class MarketplacePersonalDataTool
{
    public const LISTING_TYPES = ['sale', 'donation', 'wanted'];

    public const LISTING_STATUSES = ['pending', 'active', 'reserved', 'sold', 'closed', 'rejected'];

    public const TRANSACTION_SCOPES = ['incoming_requests', 'request_history', 'sent_offers', 'received_offers'];

    private const LIMIT = 20;

    public function listings(User $user, array $arguments): array
    {
        return $this->lookup($user, $arguments, transactions: false);
    }

    public function transactions(User $user, array $arguments): array
    {
        return $this->lookup($user, $arguments, transactions: true);
    }

    private function lookup(User $user, array $arguments, bool $transactions): array
    {
        $statuses = $transactions ? MarketplaceHistoryStatusFilter::UI_STATUSES : self::LISTING_STATUSES;
        $rules = [
            'listing_title' => ['sometimes', 'bail', 'required', 'string', 'max:180'],
            'listing_type' => ['sometimes', 'bail', 'required', 'string', Rule::in(self::LISTING_TYPES)],
            'status' => ['sometimes', 'bail', 'required', 'string', Rule::in($statuses)],
        ];
        if ($transactions) {
            $rules['scope'] = ['bail', 'required', 'string', Rule::in(self::TRANSACTION_SCOPES)];
        }

        if (array_diff_key($arguments, $rules) !== []) {
            return $this->error('unexpected_arguments', 'Use only the declared filters. Record identifiers are not supported.');
        }

        if (is_string($arguments['listing_title'] ?? null)) {
            $arguments['listing_title'] = trim($arguments['listing_title']);
        }
        $validator = Validator::make($arguments, $rules);
        if ($validator->fails()) {
            return $this->error('invalid_arguments', 'Invalid or missing filter: '.implode(', ', array_keys($validator->failed())).'.');
        }

        $scope = $arguments['scope'] ?? 'my_listings';
        if ($user->status !== 'active'
            || (in_array($scope, ['sent_offers', 'received_offers'], true) && $user->role !== 'student')) {
            return $this->error('forbidden', 'This Marketplace lookup is unavailable for your account.');
        }

        $title = $arguments['listing_title'] ?? null;
        $type = $arguments['listing_type'] ?? null;
        $status = $arguments['status'] ?? null;

        try {
            return $transactions
                ? $this->transactionRows($user, $scope, $title, $type, $status)
                : $this->listingRows($user, $scope, $title, $type, $status);
        } catch (QueryException) {
            Log::warning('Marketplace personal lookup failed', ['scope' => $scope]);

            return $this->error('lookup_unavailable', 'Marketplace information is temporarily unavailable.');
        }
    }

    private function listingRows(User $user, string $scope, ?string $title, ?string $type, ?string $status): array
    {
        $query = MarketplaceListing::query()->where('user_id', $user->id);
        if ($type !== null) {
            $query->where('listing_type', $type);
        }

        $columns = ['title', 'listing_type', 'status'];
        if ($title !== null) {
            $rows = $query->whereRaw('LOWER(title) = LOWER(?)', [$title])->limit(2)->get($columns);
            if ($rows->count() > 1) {
                return $this->ambiguousTitle();
            }
            if ($status !== null) {
                $rows = $rows->whereStrict('status', $status);
            }
        } else {
            if ($status !== null) {
                $query->where('status', $status);
            }
            $rows = $query->latest()->orderByDesc('id')->limit(self::LIMIT + 1)->get($columns);
        }

        return $this->result($scope, $rows->map(fn (MarketplaceListing $listing): array => [
            'listing_title' => $listing->title,
            'listing_type' => $listing->listing_type,
            'status' => $listing->status,
        ]));
    }

    private function transactionRows(User $user, string $scope, ?string $title, ?string $type, ?string $status): array
    {
        $incoming = in_array($scope, ['incoming_requests', 'received_offers'], true);
        $sentOffer = $scope === 'sent_offers';
        $listingKey = $sentOffer ? 'source_listing_id' : 'listing_id';
        $listingRelation = $sentOffer ? 'sourceListing' : 'listing';
        $intents = match ($scope) {
            'sent_offers', 'received_offers' => [ListingRequest::MATCHED_OFFER],
            default => $user->role === 'student'
                ? [ListingRequest::BROWSE, ListingRequest::MATCHED_REQUEST]
                : [ListingRequest::BROWSE],
        };
        $query = ListingRequest::query()->whereIn('intent', $intents);
        if (! $incoming) {
            $query->where('requester_id', $user->id);
        }

        $listings = MarketplaceListing::query();
        if ($scope !== 'request_history') {
            $listings->where('user_id', $user->id);
        } elseif ($title !== null) {
            $listings->whereIn('id', (clone $query)->select('listing_id'));
        }

        if ($sentOffer) {
            $listings->whereIn('listing_type', ['sale', 'donation']);
        } elseif ($scope === 'received_offers') {
            $listings->where('listing_type', 'wanted');
        } elseif ($scope === 'incoming_requests') {
            $query->where(function (Builder $requests): void {
                $requests->where('intent', ListingRequest::BROWSE)
                    ->orWhereHas('listing', fn (Builder $listing): Builder => $listing->where('listing_type', '!=', 'wanted'));
            });
        }

        if ($type !== null) {
            $listings->where('listing_type', $type);
        }
        if ($title !== null) {
            $listings->whereRaw('LOWER(title) = LOWER(?)', [$title]);
            $matches = (clone $listings)->limit(2)->pluck('id');
            if ($matches->count() > 1) {
                return $this->ambiguousTitle();
            }
            if ($matches->isEmpty()) {
                return $this->result($scope, collect());
            }
            $listings->whereKey($matches->sole());
        }

        $query->whereIn($listingKey, $listings->select('id'));
        MarketplaceHistoryStatusFilter::apply($query, $status);

        $relations = $sentOffer
            ? ['sourceListing:id,title,listing_type', 'listing:id,status,user_id', 'listing.user:id,name']
            : ['listing:id,title,listing_type,status,user_id', $incoming ? 'requester:id,name' : 'listing.user:id,name'];
        $rows = $query->with($relations)
            ->latest()
            ->orderByDesc('id')
            ->limit(self::LIMIT + 1)
            ->get(['listing_id', 'source_listing_id', 'requester_id', 'intent', 'status']);

        return $this->result($scope, $rows->map(function (ListingRequest $row) use ($incoming, $listingRelation): array {
            $listing = $row->getRelation($listingRelation);

            return [
                'listing_title' => $listing?->title,
                'listing_type' => $listing?->listing_type,
                'counterparty_name' => $incoming ? $row->requester?->name : $row->listing?->user?->name,
                'intent' => $row->intent,
                'raw_status' => $row->status,
                'ui_status' => MarketplaceHistoryStatusFilter::displayStatus($row->intent, $row->status, $row->listing?->status),
            ];
        }));
    }

    /** @param  Collection<int, array<string, mixed>>  $rows */
    private function result(string $scope, Collection $rows): array
    {
        $results = $rows->take(self::LIMIT)->values()->all();

        return [
            'status' => $results === [] ? 'empty' : 'ok',
            'scope' => $scope,
            'results' => $results,
            'returned_count' => count($results),
            'truncated' => $rows->count() > self::LIMIT,
        ];
    }

    private function ambiguousTitle(): array
    {
        return $this->error('ambiguous_listing_title', 'Multiple listings match that title in this scope. Ask for the listing type if it can distinguish them.');
    }

    /** @return array{status: string, error: string, message: string} */
    private function error(string $code, string $message): array
    {
        return ['status' => 'error', 'error' => $code, 'message' => $message];
    }
}
