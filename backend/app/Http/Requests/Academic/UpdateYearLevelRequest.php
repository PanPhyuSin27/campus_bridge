<?php

namespace App\Http\Requests\Academic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateYearLevelRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $yearLevelId = $this->route('yearLevel')?->id;

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:30',
                Rule::unique('year_levels', 'name')->ignore($yearLevelId),
            ],

            'sort_order' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
                'max:255',
                Rule::unique('year_levels', 'sort_order')->ignore($yearLevelId),
            ],
        ];
    }
}
