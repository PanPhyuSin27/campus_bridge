<?php

namespace App\Http\Requests\Marketplace;

use App\Models\MarketplaceListing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateMarketplaceListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['prohibited'],
            'status' => ['prohibited'],
            'terms_version' => ['prohibited'],
            'title' => ['sometimes', 'string', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string'],
            'category_id' => [
                'sometimes',
                'integer',
                'exists:marketplace_categories,id',
            ],
            'listing_type' => ['sometimes', 'in:sale,donation,wanted'],
            'price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'condition' => [
                'sometimes',
                'nullable',
                'in:new,like_new,good,fair,poor',
            ],

            // New images
            'images' => ['sometimes', 'array', 'max:5'],
            'images.*' => [
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],

            // Existing images to remove
            'removed_image_ids' => ['sometimes', 'array', 'max:5'],
            'removed_image_ids.*' => [
                'integer',
                'distinct',
                'exists:marketplace_listing_images,id',
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->has('listing_type')) {
                    return;
                }

                // The listings API route uses `{listing}` as a plain route ID;
                // it is not implicitly bound to a MarketplaceListing model.
                $listingId = $this->route('listing');
                $listing = is_numeric($listingId)
                    ? MarketplaceListing::query()->find((int) $listingId)
                    : null;

                if (
                    $listing !== null
                    && $this->input('listing_type') !== $listing->listing_type
                ) {
                    $validator->errors()->add('listing_type', 'The item type cannot be changed after posting.');
                }
            },
        ];
    }
}
