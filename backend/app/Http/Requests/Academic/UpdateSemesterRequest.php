<?php

namespace App\Http\Requests\Academic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSemesterRequest extends FormRequest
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
     */
    public function rules(): array
    {
        $semesterId = $this->route('semester');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:30',
                Rule::unique('semesters', 'name')->ignore($semesterId),
            ],

            'sort_order' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
                'max:255',
                Rule::unique('semesters', 'sort_order')->ignore($semesterId),
            ],
        ];
    }
}
