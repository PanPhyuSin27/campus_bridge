<?php

namespace App\Http\Requests\PeerLearning;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePeerLearningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'student'
            && $this->user()?->status === 'active';
    }

    public function rules(): array
    {
        return [
            // A request must use exactly one topic source.
            'subject_offering_id' => [
                'nullable',
                'required_without:custom_topic_id',
                'prohibits:custom_topic_id',
                'integer',
                Rule::exists('subject_offerings', 'id'),
            ],

            'custom_topic_id' => [
                'nullable',
                'required_without:subject_offering_id',
                'prohibits:subject_offering_id',
                'integer',
                Rule::exists('custom_topics', 'id'),
            ],

            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string'],
            'learning_goal' => ['nullable', 'string'],
            'preferred_mode' => [
                'sometimes',
                Rule::in(['online', 'in_person', 'either']),
            ],
            'preferred_availability' => ['nullable', 'string'],
            'preferred_start_date' => [
                'nullable',
                'required_with:preferred_end_date,preferred_start_time,preferred_end_time',
                'date_format:Y-m-d',
            ],
            'preferred_end_date' => [
                'nullable',
                'required_with:preferred_start_date,preferred_start_time,preferred_end_time',
                'date_format:Y-m-d',
                'after_or_equal:preferred_start_date',
            ],
            'preferred_start_time' => [
                'nullable',
                'required_with:preferred_start_date,preferred_end_date,preferred_end_time',
                'date_format:H:i',
            ],
            'preferred_end_time' => [
                'nullable',
                'required_with:preferred_start_date,preferred_end_date,preferred_start_time',
                'date_format:H:i',
                'after:preferred_start_time',
            ],

            'campus_location_id' => [
                'nullable',
                'integer',
                Rule::exists('campus_locations', 'id')
                    ->where('is_active', true),
            ],
        ];
    }
}
