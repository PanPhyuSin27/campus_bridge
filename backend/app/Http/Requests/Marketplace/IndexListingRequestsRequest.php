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
            'box' => ['sometimes', 'string', Rule::in(['incoming', 'outgoing'])],
            'include_matched' => ['sometimes', 'boolean'],
            'request_id' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'status' => [
                'sometimes',
                'string',
                Rule::in(['pending', 'waiting', 'accepted', 'rejected', 'cancelled', 'completed']),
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
