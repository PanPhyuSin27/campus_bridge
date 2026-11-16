<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceListing;
use App\Models\MarketplaceListingImage;
use App\Repositories\Contracts\Marketplace\MarketplaceListingRepositoryInterface;
use App\Services\Storage\CloudinaryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class MarketplaceListingService
{
    public function __construct(
        protected MarketplaceListingRepositoryInterface $listingRepository,
        protected CloudinaryService $cloudinaryService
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
                $images = $data['images'];

                unset($data['images']);

                $data['user_id'] = $userId;
                $data['status'] = 'pending';

                $this->validatePrice($data['listing_type'], $data['price'] ?? null);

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
        return DB::transaction(function () use ($listing, $data) {

            $images = $data['images'] ?? null;

            unset($data['images']);

            // Update listing details
            $listing->update($data);

            // Replace images only when new images are provided
            if ($images !== null) {

                // Delete old images from Cloudinary
                foreach ($listing->images as $oldImage) {
                    $this->cloudinaryService->deleteImage(
                        $oldImage->cloudinary_public_id
                    );

                    $oldImage->delete();
                }

                // Upload new images
                foreach ($images as $index => $file) {

                    $uploaded = $this->cloudinaryService->uploadImage(
                        $file,
                        'campus_bridge/marketplace'
                    );

                    MarketplaceListingImage::create([
                        'listing_id' => $listing->id,
                        'cloudinary_public_id' => $uploaded['public_id'],
                        'cloudinary_asset_id' => $uploaded['asset_id'],
                        'url' => $uploaded['secure_url'],
                        'cloudinary_resource_type' => 'image',
                        'cloudinary_delivery_type' => 'upload',
                        'sort_order' => $index + 1,
                    ]);
                }
            }

            return $listing->fresh([
                'user',
                'category',
                'images',
            ]);
        });
    }

    public function delete(MarketplaceListing $listing): bool
    {
        $images = $listing->images()->get();

        $deleted = DB::transaction(function () use ($listing) {
            $listing->images()->delete();

            return $this->listingRepository->delete($listing);
        });

        if ($deleted) {
            foreach ($images as $image) {
                try {
                    $this->cloudinaryService->deleteImage(
                        $image->cloudinary_public_id
                    );
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }

        return $deleted;
    }

    private function validatePrice(string $listingType, mixed $price): void
    {
        if ($listingType === 'sale' && ($price === null || !is_numeric($price) || $price < 0)) {
            throw ValidationException::withMessages([
                'price' => [
                    'Price is required for sale listings and must be at least 0.',
                ],
            ]);
        }

        if (in_array($listingType, ['donation', 'wanted'], true) && $price !== null) {
            throw ValidationException::withMessages([
                'price' => [
                    'Price must be null for donation and wanted listings.',
                ],
            ]);
        }
    }
}
