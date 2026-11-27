<?php

namespace App\Http\Requests\Mentor;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMentorProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->role === 'student'
            && $user->status === 'active';
    }

    public function rules(): array
    {
        return [
            'user_id' => ['prohibited'],
            'is_active' => ['prohibited'],
            'introduction' => ['sometimes', 'nullable', 'string'],
            'experience' => ['sometimes', 'nullable', 'string'],
            'campus_location_id' => ['prohibited'],
        ];
    }
}
