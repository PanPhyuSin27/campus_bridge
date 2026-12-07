<?php

namespace App\Http\Requests\Marketplace;

use App\Models\ListingRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMarketplaceTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(config('marketplace_transactions.matched_creation_enabled'), 404);

        return true;
    }

    public function validationData(): array
    {
        return array_merge(parent::validationData(), ['create_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'intent' => ['required', Rule::in([ListingRequest::MATCHED_REQUEST, ListingRequest::MATCHED_OFFER])],
            'source_listing_id' => ['required', 'integer', 'min:1'],
            'target_listing_id' => ['required', 'integer', 'min:1', 'different:source_listing_id'],
            'source_terms_version' => ['required', 'integer', 'min:1'],
            'target_terms_version' => ['required', 'integer', 'min:1'],
            'message' => ['nullable', 'string', 'max:1000'],
            'create_key' => ['required', 'uuid'],
            'requester_id' => ['prohibited'],
            'buyer_id' => ['prohibited'],
            'provider_id' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
