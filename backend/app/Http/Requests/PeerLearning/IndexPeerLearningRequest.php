<?php

namespace App\Http\Requests\PeerLearning;

use Illuminate\Foundation\Http\FormRequest;

class IndexPeerLearningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'student'
            && $this->user()?->status === 'active';
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => [
                'sometimes',
                'nullable',
                'in:open,matched,closed,cancelled',
            ],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
