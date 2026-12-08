<?php

namespace App\Http\Requests\Marketplace;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexListingRequestsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'include_matched' => ['sometimes', 'boolean'],
            'request_id' => ['sometimes', 'integer', 'min:1'],
            'status' => [
                'sometimes',
                'string',
                Rule::in(['pending', 'accepted', 'rejected', 'cancelled']),
            ],

            'search' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }
}
