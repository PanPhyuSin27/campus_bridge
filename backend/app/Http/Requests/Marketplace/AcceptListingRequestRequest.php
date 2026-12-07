<?php

namespace App\Http\Requests\Marketplace;

use Illuminate\Foundation\Http\FormRequest;

class AcceptListingRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authentication is handled by auth:sanctum middleware.
        return true;
    }

    public function rules(): array
    {
        return [
            'seller_phone' => [
                'required',
                'string',
                'max:30',
                'regex:/^[0-9+\-\s()]{7,30}$/',
            ],

            'campus_location_id' => [
                'required',
                'integer',
            ],

            'seller_message' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'meeting_at' => [
                'required',
                'date',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'seller_phone.required' => 'Phone number is required.',

            'seller_phone.regex' => 'Please enter a valid phone number.',

            'campus_location_id.required' => 'Please select a campus location.',

            'meeting_at.required' => 'Meeting date and time are required.',
        ];
    }
}
