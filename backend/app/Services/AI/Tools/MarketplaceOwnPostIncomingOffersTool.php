<?php

namespace App\Services\AI\Tools;

use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/** Read-only incoming offer details for one of the authenticated user's Needed posts. */
final class MarketplaceOwnPostIncomingOffersTool
{
    private const LIMIT = 100;

    public function lookup(User $user, array $arguments): array
    {
        if (array_diff(array_keys($arguments), ['post_title', 'listing_type', 'status']) !== []) {
            return $this->error('unexpected_arguments', 'Use only post_title, listing_type, and status. Record identifiers are not supported.');
        }

        if (is_string($arguments['post_title'] ?? null)) {
            $arguments['post_title'] = trim($arguments['post_title']);
        }

        $validator = Validator::make($arguments, [
            'post_title' => ['sometimes', 'bail', 'required', 'string', 'max:180'],
            'listing_type' => ['sometimes', 'bail', 'required', 'string', 'in:sale,donation,wanted'],
            'status' => ['sometimes', 'bail', 'required', 'string', 'in:pending,accepted,rejected,cancelled,completed'],
        ]);
        if ($validator->fails()) {
            return $this->error('invalid_arguments', 'Use a full post title when specifying one and a valid offer status.');
        }

        if ($user->status !== 'active' || $user->role !== 'student') {
            return $this->error('forbidden', 'This Marketplace lookup is unavailable for your account.');
        }

        try {
            $listingType = $arguments['listing_type'] ?? null;
            $postTitle = $arguments['post_title'] ?? null;

            if ($postTitle === null && $listingType !== null && $listingType !== 'wanted') {
                return $this->error('incoming_offers_require_wanted_post', 'Incoming offers are received on Needed posts. Sale and Donation posts send offers.');
            }

            $postColumns = ['id', 'title', 'status', 'listing_type'];
            if ($postTitle !== null) {
                $ownedPosts = MarketplaceListing::query()
                    ->where('user_id', $user->id)
                    ->whereRaw('LOWER(title) = LOWER(?)', [$postTitle]);
                $matchingPosts = (clone $ownedPosts)
                    ->orderBy('id')
                    ->limit(2)
                    ->get($postColumns);

                if ($matchingPosts->isEmpty()) {
                    return $this->result($postTitle, 0, collect());
                }

                $posts = $listingType === null
                    ? $matchingPosts
                    : (clone $ownedPosts)
                        ->where('listing_type', $listingType)
                        ->orderBy('id')
                        ->limit(2)
                        ->get($postColumns);

                if ($listingType !== null && $posts->isEmpty()) {
                    return $this->error('incoming_offers_require_wanted_post', 'Incoming offers are received on Needed posts. Sale and Donation posts send offers.');
                }

                if ($posts->count() > 1) {
                    return $this->error('ambiguous_post_title', 'More than one of your posts matches that title. Clarify which post you mean.');
                }

                if ($posts->first()?->listing_type !== 'wanted') {
                    return $this->error('incoming_offers_require_wanted_post', 'Incoming offers are received on Needed posts. Sale and Donation posts send offers.');
                }
            } else {
                $posts = MarketplaceListing::query()
                    ->where('user_id', $user->id)
                    ->where('listing_type', 'wanted')
                    ->orderBy('id')
                    ->get($postColumns);
            }

            if ($posts->isEmpty()) {
                return $this->result($postTitle, 0, collect());
            }

            $offers = ListingRequest::query()
                ->whereIn('listing_id', $posts->modelKeys())
                ->where('intent', ListingRequest::MATCHED_OFFER)
                ->when(isset($arguments['status']), fn ($query) => $query->where('status', $arguments['status']));

            $totalCount = (clone $offers)->count();
            $rows = $offers->with('requester:id,name')
                ->latest()
                ->orderByDesc('id')
                ->limit(self::LIMIT + 1)
                ->get(['listing_id', 'requester_id', 'status']);

            $postTitles = $posts->keyBy('id')->map(fn (MarketplaceListing $post): string => $post->title);

            return $this->result($postTitle, $totalCount, $rows->map(fn (ListingRequest $offer): array => [
                'post_title' => $postTitles->get($offer->listing_id),
                'sender_name' => $offer->requester?->name,
                'status' => $offer->status,
            ]));
        } catch (QueryException) {
            Log::warning('Marketplace owned-Wanted-post offer lookup failed');

            return $this->error('lookup_unavailable', 'Marketplace information is temporarily unavailable.');
        }
    }

    /** @param  Collection<int, array<string, mixed>>  $rows */
    private function result(?string $title, int $totalCount, Collection $rows): array
    {
        $results = $rows->take(self::LIMIT)->values()->all();

        return [
            'status' => $totalCount === 0 ? 'empty' : 'ok',
            ...($title === null ? [] : ['post_title' => $title]),
            'total_count' => $totalCount,
            'offers' => $results,
            'returned_count' => count($results),
            'truncated' => $totalCount > self::LIMIT,
        ];
    }

    /** @return array{status: string, error: string, message: string} */
    private function error(string $code, string $message): array
    {
        return ['status' => 'error', 'error' => $code, 'message' => $message];
    }
}
