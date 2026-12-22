<?php

namespace App\Http\Requests\Academic;

use App\Models\Semester;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSemesterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge([
                'name' => trim((string) $this->input('name')),
            ]);
        }
    }

    public function rules(): array
    {
        $routeSemester = $this->route('semester');

        $semesterId = $routeSemester instanceof Semester
            ? $routeSemester->id
            : $routeSemester;

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:30',
                Rule::unique('semesters', 'name')->ignore($semesterId),
            ],
        ];
    }
}
