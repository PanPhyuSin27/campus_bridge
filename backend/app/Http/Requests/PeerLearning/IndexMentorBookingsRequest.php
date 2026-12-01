<?php

namespace App\Http\Requests\PeerLearning;

use Illuminate\Foundation\Http\FormRequest;

class IndexMentorBookingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->status === 'active';
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'mode' => ['sometimes', 'nullable', 'in:online,in_person'],
            'status' => [
                'sometimes',
                'nullable',
                'in:pending,confirmed,completed,cancelled,rejected,no_show',
            ],
            'topic_type' => ['sometimes', 'nullable', 'in:official,custom'],
            'academic_year_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:academic_years,id',
            ],
            'year_level_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:year_levels,id',
            ],
        ];
    }
}
