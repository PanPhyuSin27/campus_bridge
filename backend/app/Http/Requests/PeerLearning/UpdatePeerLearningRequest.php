<?php

namespace App\Http\Requests\PeerLearning;

use App\Models\PeerLearningRequest as PeerLearningRequestModel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePeerLearningRequest extends FormRequest
{
    public function authorize(): bool
    {
        $request = $this->currentRequest();

        return $request !== null
            && $this->user()?->role === 'student'
            && $this->user()?->status === 'active'
            && $request->learner_id === $this->user()->id;
    }

    public function rules(): array
    {
        return [
            'subject_offering_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('subject_offerings', 'id'),
            ],

            'custom_topic_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('custom_topics', 'id'),
            ],

            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string'],
            'learning_goal' => ['sometimes', 'nullable', 'string'],
            'preferred_mode' => [
                'sometimes',
                Rule::in(['online', 'in_person', 'either']),
            ],
            'preferred_availability' => ['sometimes', 'nullable', 'string'],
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
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('campus_locations', 'id')
                    ->where('is_active', true),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (
                $validator->errors()->has('subject_offering_id')
                || $validator->errors()->has('custom_topic_id')
            ) {
                return;
            }

            $request = $this->currentRequest();

            if ($request === null) {
                return;
            }

            $offeringId = $this->input(
                'subject_offering_id',
                $request->subject_offering_id
            );

            $customTopicId = $this->input(
                'custom_topic_id',
                $request->custom_topic_id
            );

            // Exactly one source must remain after applying this PATCH.
            if (($offeringId === null) === ($customTopicId === null)) {
                $validator->errors()->add(
                    'subject_offering_id',
                    'The request must use exactly one subject offering or custom topic.'
                );
            }
        });
    }

    private function currentRequest(): ?PeerLearningRequestModel
    {
        $routeValue = $this->route('peerLearningRequest');

        if ($routeValue instanceof PeerLearningRequestModel) {
            return $routeValue;
        }

        if (is_numeric($routeValue)) {
            return PeerLearningRequestModel::find((int) $routeValue);
        }

        return null;
    }
}
