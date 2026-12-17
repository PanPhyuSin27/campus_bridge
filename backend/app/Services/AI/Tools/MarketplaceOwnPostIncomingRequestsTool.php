<?php

namespace App\Services\AI\Tools;

use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\Marketplace\MarketplaceHistoryStatusFilter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/** Read-only incoming request details for one of the authenticated user's posts. */
final class MarketplaceOwnPostIncomingRequestsTool
{
    private const LIMIT = 100;

    public function lookup(User $user, array $arguments): array
    {
        if (array_diff(array_keys($arguments), ['post_title', 'listing_type']) !== []) {
            return $this->error('unexpected_arguments', 'Use only post_title and listing_type. Record identifiers are not supported.');
        }

        if (is_string($arguments['post_title'] ?? null)) {
            $arguments['post_title'] = trim($arguments['post_title']);
        }

        $validator = Validator::make($arguments, [
            'post_title' => ['bail', 'required', 'string', 'max:180'],
            'listing_type' => ['sometimes', 'bail', 'required', 'string', 'in:sale,donation,wanted'],
        ]);
        if ($validator->fails()) {
            return $this->error('invalid_arguments', 'Provide the full title of your own post.');
        }

        if ($user->status !== 'active') {
            return $this->error('forbidden', 'This Marketplace lookup is unavailable for your account.');
        }

        try {
            $posts = MarketplaceListing::query()
                ->where('user_id', $user->id)
                ->whereRaw('LOWER(title) = LOWER(?)', [$arguments['post_title']])
                ->when(isset($arguments['listing_type']), fn ($query) => $query->where('listing_type', $arguments['listing_type']))
                ->limit(2)
                ->get(['id', 'title', 'status']);

            if ($posts->count() > 1) {
                return $this->error('ambiguous_post_title', 'More than one of your posts matches that title. Clarify which post you mean.');
            }

            $post = $posts->first();
            if ($post === null) {
                return $this->result($arguments['post_title'], 0, collect());
            }

            $intents = $user->role === 'student'
                ? [ListingRequest::BROWSE, ListingRequest::MATCHED_REQUEST]
                : [ListingRequest::BROWSE];
            $requests = ListingRequest::query()
                ->where('listing_id', $post->id)
                ->whereIn('intent', $intents);

            $totalCount = (clone $requests)->count();
            $rows = $requests->with('requester:id,name')
                ->latest()
                ->orderByDesc('id')
                ->limit(self::LIMIT + 1)
                ->get(['requester_id', 'intent', 'status']);

            return $this->result($post->title, $totalCount, $rows->map(fn (ListingRequest $request): array => [
                'requester_name' => $request->requester?->name,
                'status' => MarketplaceHistoryStatusFilter::displayStatus(
                    $request->intent,
                    $request->status,
                    $post->status,
                ),
            ]));
        } catch (QueryException) {
            Log::warning('Marketplace owned-post request lookup failed');

            return $this->error('lookup_unavailable', 'Marketplace information is temporarily unavailable.');
        }
    }

    /** @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows */
    private function result(string $title, int $totalCount, Collection $rows): array
    {
        $results = $rows->take(self::LIMIT)->values()->all();

        return [
            'status' => $totalCount === 0 ? 'empty' : 'ok',
            'post_title' => $title,
            'total_count' => $totalCount,
            'requests' => $results,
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
