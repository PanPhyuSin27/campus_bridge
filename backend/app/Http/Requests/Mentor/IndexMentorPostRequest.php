<?php

namespace App\Http\Requests\Mentor;

use App\Models\MentorPost;
use Illuminate\Foundation\Http\FormRequest;

class IndexMentorPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', MentorPost::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'teaching_mode' => [
                'sometimes',
                'nullable',
                'in:online,in_person,both',
            ],
            'status' => [
                'sometimes',
                'nullable',
                'in:draft,published,paused,archived',
            ],
            'topic_type' => [
                'sometimes',
                'nullable',
                'in:official,custom',
            ],
            'academic_year_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:academic_years,id',
            ],
            'year_level_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:year_levels,id',
            ],
        ];
    }
}
