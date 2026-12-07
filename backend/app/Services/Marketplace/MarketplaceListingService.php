<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceListing;
use App\Models\ListingRequest;
use App\Repositories\Contracts\Marketplace\MarketplaceListingRepositoryInterface;
use App\Services\Storage\CloudinaryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;
use App\Models\User;
use App\Services\Notification\NotificationService;

class MarketplaceListingService
{
    public function __construct(
        protected MarketplaceListingRepositoryInterface $listingRepository,
        protected CloudinaryService $cloudinaryService,
        protected NotificationService $notificationService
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

                return $listing->load([
                    'user:id,name',
                    'category:id,name',
                    'images',
                ]);
            });
        } catch (Throwable $exception) {
            foreach ($uploadedPublicIds as $publicId) {
                try {
                    $this->cloudinaryService->deleteImage($publicId);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $exception;
        }
    }

    public function update(
        MarketplaceListing $listing,
        array $data
    ): MarketplaceListing {
        $uploadedPublicIds = [];
        $removedPublicIds = [];
        $uploadedPublicIds = [];
        $removedPublicIds = [];
        $pendingRequests = collect();

        try {
            $updatedListing = DB::transaction(function () use (
                $listing,
                $data,
                &$uploadedPublicIds,
                &$removedPublicIds,
                &$pendingRequests
            ) {
                // 1. Lock listing.
                $lockedListing = MarketplaceListing::query()
                    ->whereKey($listing->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // 2. Prevent editing unavailable or scheduled listings.
                if (in_array(
                    $lockedListing->status,
                    ['reserved', 'sold', 'closed'],
                    true
                )) {
                    throw ValidationException::withMessages([
                        'listing' => [
                            'This listing cannot be edited in its current status.',
                        ],
                    ]);
                }

                // Do not reset an accepted request to pending.
                $hasAcceptedRequest = ListingRequest::query()
                    ->where('listing_id', $lockedListing->id)
                    ->where('status', 'accepted')
                    ->exists();

                if ($hasAcceptedRequest) {
                    throw ValidationException::withMessages([
                        'listing' => [
                            'This listing cannot be edited because a request has already been accepted.',
                        ],
                    ]);
                }

                // 3. Separate image data.
                $newImages = $data['images'] ?? [];
                $removedImageIds = $data['removed_image_ids'] ?? [];

                unset(
                    $data['images'],
                    $data['removed_image_ids']
                );

                // 4. Validate effective listing type and price.
                $listingType = $data['listing_type']
                    ?? $lockedListing->listing_type;

                $price = array_key_exists('price', $data)
                    ? $data['price']
                    : $lockedListing->price;

                $this->validatePrice($listingType, $price);

                // 5. Get current images.
                $currentImages = $lockedListing->images()->get();

                // 6. Verify removed images belong to this listing.
                $imagesToRemove = $lockedListing->images()
                    ->whereIn('id', $removedImageIds)
                    ->get();

                if ($imagesToRemove->count() !== count($removedImageIds)) {
                    throw ValidationException::withMessages([
                        'removed_image_ids' => [
                            'One or more selected images do not belong to this listing.',
                        ],
                    ]);
                }

                // 7. Check total image limit.
                $remainingImageCount = $currentImages->count()
                    - $imagesToRemove->count();

                $totalImageCount = $remainingImageCount
                    + count($newImages);

                if ($listingType !== 'wanted' && $totalImageCount === 0) {
                    throw ValidationException::withMessages([
                        'images' => [
                            'At least one image is required for sale and donation listings.',
                        ],
                    ]);
                }

                if ($totalImageCount > 5) {
                    throw ValidationException::withMessages([
                        'images' => [
                            'A listing can have a maximum of 5 images.',
                        ],
                    ]);
                }

                // 8. Get pending requests before resetting confirmation.
                $pendingRequests = ListingRequest::query()
                    ->where('listing_id', $lockedListing->id)
                    ->where('status', 'pending')
                    ->get(['id', 'requester_id']);

                // Reset confirmation for pending requests.
                ListingRequest::query()
                    ->where('listing_id', $lockedListing->id)
                    ->where('status', 'pending')
                    ->update([
                        'confirmation' => false,
                    ]);

                // 9. Update listing details.
                $lockedListing->update($data);

                // 10. Delete selected image records.
                foreach ($imagesToRemove as $image) {
                    if ($image->cloudinary_public_id) {
                        $removedPublicIds[] = $image->cloudinary_public_id;
                    }

                    $image->delete();
                }

                // 11. Upload new images.
                $nextSortOrder = (int) $lockedListing->images()
                    ->max('sort_order') + 1;

                foreach ($newImages as $file) {
                    $uploaded = $this->cloudinaryService->uploadImage(
                        $file,
                        'campus_bridge/marketplace'
                    );

                    $uploadedPublicIds[] = $uploaded['public_id'];

                    $lockedListing->images()->create([
                        'cloudinary_public_id' => $uploaded['public_id'],
                        'cloudinary_asset_id' => $uploaded['asset_id'],
                        'url' => $uploaded['secure_url'],
                        'cloudinary_resource_type' => $uploaded['resource_type'],
                        'cloudinary_delivery_type' => $uploaded['delivery_type'],
                        'sort_order' => $nextSortOrder++,
                    ]);
                }

                // 12. Reorder remaining images.
                $remainingImages = $lockedListing->images()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();

                foreach ($remainingImages as $index => $image) {
                    $image->update([
                        'sort_order' => $index + 1,
                    ]);
                }

                // 13. Return updated listing.
                return $lockedListing->fresh([
                    'user',
                    'category',
                    'images',
                ]);
            });

                // 14. Delete removed Cloudinary images after transaction succeeds.
                foreach ($removedPublicIds as $publicId) {
                    try {
                        $this->cloudinaryService->deleteImage($publicId);
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }

                // 15. Notify requesters about the updated listing.
                if ($pendingRequests->isNotEmpty()) {
                    $requesters = User::query()
                        ->whereIn(
                            'id',
                            $pendingRequests->pluck('requester_id')->unique()
                        )
                        ->get(['id', 'name'])
                        ->keyBy('id');

                    foreach ($pendingRequests as $request) {
                        $requester = $requesters->get($request->requester_id);

                        if (! $requester) {
                            continue;
                        }

                        $this->notificationService->sendToUser(
                            $requester,
                            'Listing Updated - Confirmation Required',
                            "{$updatedListing->title} has been updated by the seller. Please review the changes and confirm or reject your request.",
                            [
                                'type' => 'marketplace_listing_updated',
                                'listing_id' => $updatedListing->id,
                                'request_id' => $request->id,
                                'actor_id' => $updatedListing->user_id,
                                'actor_name' => $updatedListing->user?->name,
                            ]
                        );
                    }
                }

                return $updatedListing;
                } catch (Throwable $exception) {
                    // Clean up newly uploaded images if transaction fails.
                    foreach ($uploadedPublicIds as $publicId) {
                        try {
                            $this->cloudinaryService->deleteImage($publicId);
                        } catch (Throwable $cleanupException) {
                            report($cleanupException);
                        }
                    }

                    throw $exception;
                }
    }

    public function delete(MarketplaceListing $listing): void
    {
        $pendingRequests = collect();

        $closedListing = DB::transaction(function () use (
            $listing,
            &$pendingRequests
        ) {
            // 1. Lock listing.
            $lockedListing = MarketplaceListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            // 2. Get pending requests before rejecting them.
            $pendingRequests = ListingRequest::query()
                ->where('listing_id', $lockedListing->id)
                ->where('status', 'pending')
                ->get(['id', 'requester_id']);

            // 3. Reject pending requests.
            ListingRequest::query()
                ->whereIn('id', $pendingRequests->pluck('id'))
                ->update([
                    'status' => 'rejected',
                    'seller_message' =>
                        'This listing has been closed by the seller. Your request is no longer available.',
                ]);

            // 4. Close listing instead of deleting it.
            $lockedListing->update([
                'status' => 'closed',
            ]);

            return $lockedListing->fresh(['user']);
        });

        // 5. Notify requesters after the transaction succeeds.
        if ($pendingRequests->isNotEmpty()) {
            $requesters = User::query()
                ->whereIn(
                    'id',
                    $pendingRequests->pluck('requester_id')->unique()
                )
                ->get(['id', 'name'])
                ->keyBy('id');

            foreach ($pendingRequests as $request) {
                $requester = $requesters->get($request->requester_id);

                if (! $requester) {
                    continue;
                }

                $this->notificationService->sendToUser(
                    $requester,
                    'Listing Closed',
                    "{$closedListing->title} has been closed by the seller. Your request is no longer available.",
                    [
                        'type' => 'marketplace_listing_closed',
                        'listing_id' => $closedListing->id,
                        'request_id' => $request->id,
                        'actor_id' => $closedListing->user_id,
                        'actor_name' => $closedListing->user?->name,
                    ]
                );
            }
        }
    }

    private function validatePrice(
        string $listingType,
        mixed $price
    ): void {
        if (
            $listingType === 'sale' &&
            ($price === null || ! is_numeric($price) || $price < 0)
        ) {
            throw ValidationException::withMessages([
                'price' => [
                    'Price is required for sale listings and must be at least 0.',
                ],
            ]);
        }

        if (
            in_array($listingType, ['donation', 'wanted'], true) &&
            $price !== null
        ) {
            throw ValidationException::withMessages([
                'price' => [
                    'Price must be null for donation and wanted listings.',
                ],
            ]);
        }
    }
}
