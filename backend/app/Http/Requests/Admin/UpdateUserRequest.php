<?php

namespace App\Http\Requests\Admin;


use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:120',
            ],

            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],

            'password' => [
                'sometimes',
                'required',
                'string',
                'confirmed',
                Password::min(8),
            ],

            'role' => [
                'sometimes',
                'required',
                Rule::in(['student', 'admin']),
            ],

            'status' => [
                'sometimes',
                'required',
                Rule::in(['active', 'suspended', 'inactive']),
            ],
        ];
    }
}
