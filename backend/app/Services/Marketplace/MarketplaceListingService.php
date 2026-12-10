<?php

namespace App\Services\Marketplace;

use App\Exceptions\ApiException;
use App\Jobs\DiscoverMarketplaceMatches;
use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Repositories\Contracts\Marketplace\MarketplaceListingRepositoryInterface;
use App\Services\Storage\CloudinaryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class MarketplaceListingService
{
    public function __construct(
        protected MarketplaceListingRepositoryInterface $listingRepository,
        protected CloudinaryService $cloudinaryService,
        private readonly MarketplaceTransactionService $transactions,
    ) {}

    public function getAll(array $filters = []): LengthAwarePaginator
    {
        return $this->listingRepository->paginate($filters);
    }

    public function getById(int $id): ?MarketplaceListing
    {
        return $this->listingRepository->findById($id);
    }

    public function create(array $data, int $userId): MarketplaceListing
    {
        $uploadedPublicIds = [];

        try {
            return DB::transaction(function () use (
                $data,
                $userId,
                &$uploadedPublicIds
            ) {
                $images = $data['images'] ?? [];

                unset($data['images']);

                $data['user_id'] = $userId;
                $data['status'] = 'pending';

                $this->validatePrice(
                    $data['listing_type'],
                    $data['price'] ?? null
                );

                $listing = $this->listingRepository->create($data);

                foreach ($images as $index => $file) {
                    $upload = $this->cloudinaryService->uploadImage(
                        $file,
                        'campus_bridge/marketplace'
                    );

                    $uploadedPublicIds[] = $upload['public_id'];

                    $listing->images()->create([
                        'cloudinary_public_id' => $upload['public_id'],
                        'cloudinary_asset_id' => $upload['asset_id'],
                        'cloudinary_resource_type' => $upload['resource_type'],
                        'url' => $upload['secure_url'],
                        'cloudinary_delivery_type' => $upload['delivery_type'],
                        'sort_order' => $index + 1,
                    ]);
                }

                $this->queueMatchDiscovery((int) $listing->id);

                return $listing->load([
                    'user:id,name',
                    'category:id,name',
                    'images',
                ]);
            });
        } catch (Throwable $exception) {
            $this->deleteImages($uploadedPublicIds);

            throw $exception;
        }
    }

    public function update(
        MarketplaceListing $listing,
        array $data,
        User $actor
    ): MarketplaceListing {
        $uploads = [];
        $files = $data['images'] ?? [];
        $removeIds = $data['removed_image_ids'] ?? [];

        $attributes = Arr::only($data, MarketplaceListing::MATCH_DISCOVERY_ATTRIBUTES);

        try {
            foreach ($files as $file) {
                $uploads[] = $this->cloudinaryService->uploadImage(
                    $file,
                    'campus_bridge/marketplace'
                );
            }

            [$updated, $removedPublicIds] = $this->transactions->transaction(
                function () use (
                    $listing,
                    $attributes,
                    $actor,
                    $uploads,
                    $removeIds
                ): array {
                    $listing = $this->lockForOwnerOperation(
                        $listing,
                        $actor,
                        'update'
                    );

                    $listing->fill($attributes);
                    $matchingAttributesChanged = $listing->isDirty(MarketplaceListing::MATCH_DISCOVERY_ATTRIBUTES);

                    if (
                        ! $matchingAttributesChanged
                        && $uploads === []
                        && $removeIds === []
                    ) {
                        return [
                            $listing->load(['user', 'category', 'images']),
                            [],
                        ];
                    }

                    if (
                        ! in_array(
                            $listing->status,
                            MarketplaceListing::AVAILABLE_STATUSES,
                            true
                        )
                    ) {
                        $code = $listing->status === 'reserved'
                            ? 'listing_reserved'
                            : 'listing_unavailable';

                        throw new ApiException(
                            'Release the reservation before editing, or create a new listing.',
                            $code
                        );
                    }

                    $this->validatePrice(
                        $listing->listing_type,
                        $listing->price
                    );

                    $images = $listing->images()
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->get();

                    $removed = $images->whereIn('id', $removeIds);

                    if ($removed->count() !== count($removeIds)) {
                        throw ValidationException::withMessages([
                            'removed_image_ids' => [
                                'One or more selected images do not belong to this listing.',
                            ],
                        ]);
                    }

                    $remaining = $images->diff($removed)->values();

                    $imageCount = $remaining->count() + count($uploads);

                    if (
                        $imageCount > 5
                        || (
                            $imageCount === 0
                            && $listing->listing_type !== 'wanted'
                        )
                    ) {
                        throw ValidationException::withMessages([
                            'images' => [
                                'Sale and Donation listings require at least one image. A listing can have up to five images.',
                            ],
                        ]);
                    }

                    $this->transactions->editTerms($listing);

                    $listing->save();

                    foreach ($removed as $image) {
                        $image->delete();
                    }

                    foreach ($remaining as $index => $image) {
                        $image->update([
                            'sort_order' => $index + 1,
                        ]);
                    }

                    foreach ($uploads as $index => $upload) {
                        $listing->images()->create([
                            'cloudinary_public_id' => $upload['public_id'],
                            'cloudinary_asset_id' => $upload['asset_id'],
                            'url' => $upload['secure_url'],
                            'cloudinary_resource_type' => $upload['resource_type'],
                            'cloudinary_delivery_type' => $upload['delivery_type'],
                            'sort_order' => $remaining->count() + $index + 1,
                        ]);
                    }

                    if ($matchingAttributesChanged) {
                        $this->queueMatchDiscovery((int) $listing->id);
                    }

                    return [
                        $listing->load(['user', 'category', 'images']),
                        $removed->pluck('cloudinary_public_id')->all(),
                    ];
                }
            );
        } catch (Throwable $error) {
            $this->deleteImages(
                array_column($uploads, 'public_id')
            );

            throw $error;
        }

        $this->deleteImages($removedPublicIds);

        return $updated;
    }

    public function delete(
        MarketplaceListing $listing,
        User $actor
    ): bool {
        if (
            $actor->role === 'student'
            && (int) $listing->user_id === (int) $actor->id
        ) {
            $this->transactions->withdraw(
                $actor,
                (int) $listing->id
            );

            return true;
        }

        [$deleted, $images] = $this->transactions->transaction(
            function () use ($listing, $actor): array {
                $listing = $this->lockForOwnerOperation(
                    $listing,
                    $actor,
                    'delete'
                );

                if (
                    $listing->status === 'reserved'
                    || DB::table('marketplace_listing_reservations')
                        ->where('listing_id', $listing->id)
                        ->exists()
                ) {
                    throw new ApiException(
                        'Release the reservation before removing this listing.',
                        'listing_reserved'
                    );
                }

                if (
                    ListingRequest::query()
                        ->touching([(int) $listing->id])
                        ->exists()
                ) {
                    throw new ApiException(
                        'Withdraw this listing to preserve its transaction history.',
                        'listing_has_history'
                    );
                }

                $images = $listing->images()
                    ->pluck('cloudinary_public_id')
                    ->all();

                $listing->images()->delete();

                return [
                    $this->listingRepository->delete($listing),
                    $images,
                ];
            }
        );

        if ($deleted) {
            $this->deleteImages($images);
        }

        return $deleted;
    }

    private function lockForOwnerOperation(
        MarketplaceListing $listing,
        User $actor,
        string $ability
    ): MarketplaceListing {
        $listing = MarketplaceListing::query()
            ->whereKey($listing->id)
            ->lockForUpdate()
            ->firstOrFail();

        $currentActor = User::query()
            ->whereKey($actor->id)
            ->sharedLock()
            ->first();

        abort_unless($currentActor !== null, 403);

        Gate::forUser($currentActor)->authorize($ability, $listing);

        return $listing;
    }

    private function queueMatchDiscovery(int $listingId): void
    {
        // A queue outage must not turn a committed listing write into an upload rollback.
        DB::afterCommit(fn () => rescue(fn () => Bus::dispatch(new DiscoverMarketplaceMatches($listingId))));
    }

    private function deleteImages(array $publicIds): void
    {
        foreach ($publicIds as $id) {
            if (! $id) {
                continue;
            }

            try {
                $this->cloudinaryService->deleteImage($id);
            } catch (Throwable $error) {
                report($error);
            }
        }
    }

    private function validatePrice(
        string $listingType,
        mixed $price
    ): void {
        if (
            $listingType === 'sale'
            && (
                $price === null
                || ! is_numeric($price)
                || $price < 0
            )
        ) {
            throw ValidationException::withMessages([
                'price' => [
                    'Price is required for sale listings and must be at least 0.',
                ],
            ]);
        }

        if (
            in_array($listingType, ['donation', 'wanted'], true)
            && $price !== null
        ) {
            throw ValidationException::withMessages([
                'price' => [
                    'Price must be null for donation and wanted listings.',
                ],
            ]);
        }
    }
}
