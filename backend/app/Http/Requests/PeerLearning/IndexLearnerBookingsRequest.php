<?php

namespace App\Http\Requests\PeerLearning;

use Illuminate\Foundation\Http\FormRequest;

class IndexLearnerBookingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user?->role === 'student'
            && $user->status === 'active';
    }

    public function rules(): array
    {
        $dateToRules = ['sometimes', 'nullable', 'date_format:Y-m-d'];

        if ($this->filled('date_from')) {
            $dateToRules[] = 'after_or_equal:date_from';
        }

        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'mentor_post_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:mentor_posts,id',
            ],
            'mode' => ['sometimes', 'nullable', 'in:online,in_person'],
            'status' => [
                'sometimes',
                'nullable',
                'in:pending,confirmed,completed,cancelled,rejected',
            ],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => $dateToRules,
        ];
    }
}
