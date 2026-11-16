<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreateStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'regex:/^[^@\s]+@ucspyay\.edu\.mm$/i',
                Rule::unique('users', 'email'),
            ],
            'student_number' => [
                'required',
                'string',
                'max:50',
                Rule::unique('student_profiles', 'student_number'),
            ],
            'password' => ['required', 'string', Password::min(8), 'confirmed'],
        ];
    }
}
