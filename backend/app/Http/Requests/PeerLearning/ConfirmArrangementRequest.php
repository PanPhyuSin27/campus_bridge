<?php

namespace App\Http\Requests\PeerLearning;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmArrangementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'arrangement_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
