<?php

namespace App\Http\Requests\Academic;

use App\Models\YearLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateYearLevelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $routeYearLevel = $this->route('yearLevel')
            ?? $this->route('year_level');

        $yearLevelId = $routeYearLevel instanceof YearLevel
            ? $routeYearLevel->id
            : $routeYearLevel;

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:30',
                Rule::unique('year_levels', 'name')->ignore($yearLevelId),
            ],
        ];
    }
}
