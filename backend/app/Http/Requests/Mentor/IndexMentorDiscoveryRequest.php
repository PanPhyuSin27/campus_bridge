<?php

namespace App\Http\Requests\Mentor;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class IndexMentorDiscoveryRequest extends FormRequest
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
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'subject_offering_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:subject_offerings,id',
            ],
            'custom_topic_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:custom_topics,id',
            ],
            'topic_type' => ['sometimes', 'nullable', 'in:official,custom'],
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
            'teaching_mode' => [
                'sometimes',
                'nullable',
                'in:online,in_person,both',
            ],
            'campus_location_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:campus_locations,id',
            ],
            'availability_date' => [
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
            ],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
