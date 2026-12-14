<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Marketplace\AcceptListingRequestRequest;
use App\Http\Requests\Marketplace\StoreMarketplaceTransactionRequest;
use App\Http\Resources\Marketplace\MarketplaceTransactionResource;
use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\Notification;
use App\Policies\MarketplaceTransactionPolicy;
use App\Services\Marketplace\MarketplaceTransactionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MarketplaceTransactionController extends Controller
{
    public function __construct(
        private readonly MarketplaceTransactionService $service,
        private readonly MarketplaceTransactionPolicy $policy,
    ) {}

    public function store(StoreMarketplaceTransactionRequest $request): JsonResponse
    {
        $data = $request->validated();
        [$transaction, $created] = $this->service->createMatched($request->user(), $data, $data['create_key']);

        return $this->resource($transaction)->response()->setStatusCode($created ? 201 : 200);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'box' => ['sometimes', Rule::in(['incoming', 'outgoing'])],
            'intent' => ['sometimes', Rule::in([ListingRequest::BROWSE, ListingRequest::MATCHED_REQUEST, ListingRequest::MATCHED_OFFER])],
            'status' => ['sometimes', Rule::in(['pending', 'waiting', 'accepted', 'rejected', 'cancelled', 'completed'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'source_listing_id' => ['sometimes', 'integer', 'min:1'],
            'target_listing_id' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'between:1,2147483647'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $userId = $request->user()->id;
        $query = ListingRequest::query()->with(MarketplaceTransactionResource::RELATIONS);
        $box = $data['box'] ?? 'outgoing';
        if ($box === 'incoming') {
            $query->whereHas('listing', fn (Builder $listing): Builder => $listing->where('user_id', $userId));
        } else {
            $query->where('requester_id', $userId);
        }
        if (isset($data['source_listing_id']) || isset($data['target_listing_id'])) {
            $this->scopeListingHistory($query, (int) $userId, $box, $data);
        }
        if (isset($data['intent'])) {
            $query->where('intent', $data['intent']);
        }
        if (isset($data['status'])) {
            $status = $data['status'];
            if ($status === 'waiting') {
                $query->where('intent', ListingRequest::BROWSE)
                    ->where('status', 'pending')
                    ->whereHas('listing', fn (Builder $listing) => $listing->where('status', 'reserved'));
            } else {
                // "pending" includes Waiting for Item Availability (browse pending on reserved listing).
                $query->whereIn('status', $status === 'accepted' ? ['accepted', 'completed'] : [$status]);
            }
        }
        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            $term = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $matches) use ($search, $term): void {
                $matches->whereRaw("message LIKE ? ESCAPE '!'", [$term])
                    ->orWhereHas('listing', fn (Builder $listing) => $listing->whereRaw("title LIKE ? ESCAPE '!'", [$term]))
                    ->orWhereHas('sourceListing', fn (Builder $listing) => $listing->whereRaw("title LIKE ? ESCAPE '!'", [$term]))
                    ->orWhereHas('requester', fn (Builder $user) => $user->whereRaw("name LIKE ? ESCAPE '!'", [$term]))
                    ->orWhereHas('listing.user', fn (Builder $user) => $user->whereRaw("name LIKE ? ESCAPE '!'", [$term]));
                if (ctype_digit($search) && strlen($search) <= 18) {
                    $matches->orWhereKey((int) $search);
                }
            });
        }

        $query->latest()->orderByDesc('id');
        $paginator = isset($data['per_page'])
            ? $query->paginate($data['per_page'])
            : $query->simplePaginate(12);

        return MarketplaceTransactionResource::collection($paginator->appends($request->query()));
    }

    public function show(Request $request, ListingRequest $transaction): MarketplaceTransactionResource
    {
        $this->policy->view($request->user(), $transaction);

        return $this->resource($transaction);
    }

    /** @param Builder<ListingRequest> $query */
    private function scopeListingHistory(Builder $query, int $userId, string $box, array $data): void
    {
        $listingId = $box === 'outgoing' ? ($data['source_listing_id'] ?? null) : ($data['target_listing_id'] ?? null);
        $wrongListingId = $box === 'outgoing' ? ($data['target_listing_id'] ?? null) : ($data['source_listing_id'] ?? null);
        $intent = $data['intent'] ?? null;
        $sentRequest = $box === 'outgoing' && $intent === ListingRequest::MATCHED_REQUEST;
        if ((! $sentRequest && $intent !== ListingRequest::MATCHED_OFFER) || $listingId === null || $wrongListingId !== null) {
            throw ValidationException::withMessages([
                'listing' => $intent === ListingRequest::MATCHED_REQUEST
                    ? 'Choose the source listing for outgoing matched requests.'
                    : 'Choose the source listing for sent offers or the target listing for received offers.',
            ]);
        }

        $allowedTypes = $sentRequest || $box === 'incoming' ? ['wanted'] : ['sale', 'donation'];
        abort_unless(MarketplaceListing::query()
            ->whereKey($listingId)
            ->where('user_id', $userId)
            ->whereIn('listing_type', $allowedTypes)
            ->exists(), 404);

        $query->where($box === 'outgoing' ? 'source_listing_id' : 'listing_id', $listingId);
    }

    public function notifications(Request $request): JsonResponse
    {
        $notifications = $request->user()->notifications()
            ->where('type', 'marketplace_transaction')
            ->orderByDesc('id')
            ->withCasts(['created_at' => 'datetime'])
            ->limit(12)
            ->get()
            ->map(fn (Notification $notification): array => [
                'id' => $notification->id,
                'transaction_id' => (int) $notification->data['transaction_id'],
                'intent' => $notification->data['intent'],
                'event' => $notification->data['event'],
                'created_at' => $notification->created_at?->toISOString(),
            ]);

        return response()->json(['data' => $notifications]);
    }

    public function accept(Request $request, ListingRequest $transaction): MarketplaceTransactionResource
    {
        return $this->action($request, $transaction, 'accept');
    }

    public function action(Request $request, ListingRequest $transaction, string $action): MarketplaceTransactionResource
    {
        $this->policy->view($request->user(), $transaction);
        if (! $request->exists('expected_state_version')) {
            throw new ApiException('Refresh and submit the expected transaction revision.', 'precondition_required', 428);
        }

        $rules = ['expected_state_version' => ['required', 'integer', 'min:1']];
        if ($action === 'accept') {
            $scheduleRules = (new AcceptListingRequestRequest)->rules();
            $scheduleRules['meeting_at'][] = 'regex:/T\d{2}:\d{2}.*(?:Z|[+-]\d{2}:\d{2})$/i';
            $rules += $scheduleRules;
        }
        if ($action === 'confirm' && $transaction->isMatched()) {
            $rules += [
                'source_terms_version' => ['required', 'integer', 'min:1'],
                'target_terms_version' => ['required', 'integer', 'min:1'],
            ];
        }

        return $this->resource($this->service->act($request->user(), $transaction, $action, $request->validate($rules)));
    }

    public function withdraw(Request $request, MarketplaceListing $listing): JsonResponse
    {
        $listing = $this->service->withdraw($request->user(), (int) $listing->id);

        return response()->json(['data' => ['id' => $listing->id, 'status' => $listing->status]]);
    }

    public function resolveUnavailable(Request $request, ListingRequest $transaction): JsonResponse
    {
        if (! $request->exists('expected_state_version')) {
            throw new ApiException('Refresh and submit the expected transaction revision.', 'precondition_required', 428);
        }
        $data = $request->validate(['expected_state_version' => ['required', 'integer', 'min:1']]);
        $resolved = $this->service->act($request->user(), $transaction, 'resolve_unavailable', $data);

        return response()->json(['data' => $resolved->only(['id', 'status', 'state_version'])]);
    }

    private function resource(ListingRequest $transaction): MarketplaceTransactionResource
    {
        return new MarketplaceTransactionResource($transaction->load(MarketplaceTransactionResource::RELATIONS));
    }
}
