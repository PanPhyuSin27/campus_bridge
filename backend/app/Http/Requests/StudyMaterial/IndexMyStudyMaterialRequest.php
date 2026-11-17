<?php

namespace App\Http\Requests\StudyMaterial;

use App\Models\StudyMaterial;
use Illuminate\Foundation\Http\FormRequest;

class IndexMyStudyMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', StudyMaterial::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
