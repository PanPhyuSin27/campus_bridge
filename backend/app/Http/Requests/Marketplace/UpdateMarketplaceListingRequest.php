<?php

namespace App\Http\Requests\Marketplace;


use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMarketplaceListingRequest extends FormRequest
{
    /**
     * Check whether the authenticated seller owns this listing.
     */
    public function authorize(): bool
    {
        $listing = $this->route('listing');

        return $this->user() !== null
            && $listing !== null
            && (int) $listing->user_id === (int) $this->user()->id;
    }

    public function rules(): array
    {
        return [
            'title' => [
                'sometimes',
                'required',
                'string',
                'max:180',
            ],

            'description' => [
                'sometimes',
                'nullable',
                'string',
            ],

            'category_id' => [
                'sometimes',
                'required',
                'integer',
                'exists:marketplace_categories,id',
            ],

            'listing_type' => [
                'sometimes',
                'required',
                Rule::in(['sale', 'donation', 'wanted']),
            ],

            'price' => [
                'sometimes',
                'nullable',
                'numeric',
                'min:0',
            ],

            'condition' => [
                'sometimes',
                'nullable',
                Rule::in(['new', 'like_new', 'good', 'fair', 'poor']),
            ],

            'images' => [
                'sometimes',
                'array',
                'min:1',
                'max:5',
            ],

            'images.*' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {

            $listing = $this->route('listing');

            if (! $listing) {
                return;
            }

            $listingType = $this->input(
                'listing_type',
                $listing->listing_type
            );

            $price = $this->input(
                'price',
                $listing->price
            );

            if ($listingType === 'sale') {
                if ($price === null || ! is_numeric($price) || $price < 0) {
                    $validator->errors()->add(
                        'price',
                        'Price is required for sale listings and must be at least 0.'
                    );
                }
            }

            if (in_array($listingType, ['donation', 'wanted'], true)) {
                if ($price !== null) {
                    $validator->errors()->add(
                        'price',
                        'Price must be null for donation and wanted listings.'
                    );
                }
            }
        });
    }
}
