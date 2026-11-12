<?php

namespace App\Http\Requests\Academic;

use Illuminate\Foundation\Http\FormRequest;

class StoreSemesterRequest extends FormRequest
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
        return [
            'name' => [
                'required',
                'string',
                'max:30',
                'unique:semesters,name',
            ],

            'sort_order' => [
                'required',
                'integer',
                'min:1',
                'max:255',
                'unique:semesters,sort_order',
            ],
        ];
    }
}
