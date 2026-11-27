<?php

namespace App\Http\Requests\Mentor;

use App\Models\MentorPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateMentorPostRequest extends StoreMentorPostRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $post = $this->route('post');

        return $user instanceof User
            && $user->role === 'student'
            && $user->status === 'active'
            && $post instanceof MentorPost
            && $user->can('update', $post);
    }

    public function rules(): array
    {
        return [
            'id' => ['prohibited'],
            'mentor_profile_id' => ['prohibited'],
            'status' => ['prohibited'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'required', 'string'],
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
            'custom_topic_ids' => ['sometimes', 'array'],
            'custom_topic_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('custom_topics', 'id'),
            ],
            'teaching_mode' => [
                'sometimes',
                Rule::in(['online', 'in_person', 'both']),
            ],
            'meeting_platform' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(self::PLATFORMS),
            ],
            'meeting_url' => [
                'sometimes',
                'nullable',
                'string',
                'url',
                'max:65535',
            ],
            'campus_location_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('campus_locations', 'id')
                    ->where('is_active', true),
            ],
            'max_participants' => ['sometimes', 'required', 'integer', 'min:1', 'max:30'],
            'availability_slots' => ['sometimes', 'required', 'array', 'min:1'],
            'availability_slots.*' => [
                'array:id,start_date,end_date,start_time,end_time,mentor_profile_id,mentor_post_id,is_default,day_of_week',
            ],
            'availability_slots.*.id' => ['sometimes', 'integer', 'distinct'],
            'availability_slots.*.mentor_profile_id' => ['prohibited'],
            'availability_slots.*.mentor_post_id' => ['prohibited'],
            'availability_slots.*.is_default' => ['prohibited'],
            'availability_slots.*.day_of_week' => ['prohibited'],
            'availability_slots.*.start_date' => ['required', 'date_format:Y-m-d'],
            'availability_slots.*.end_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:availability_slots.*.start_date',
            ],
            'availability_slots.*.start_time' => [
                'required',
                'date_format:H:i',
            ],
            'availability_slots.*.end_time' => [
                'required',
                'date_format:H:i',
                'after:availability_slots.*.start_time',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->hasPostFieldErrors($validator)) {
                return;
            }

            $post = $this->route('post');
            if (! $post instanceof MentorPost) {
                return;
            }

            $fields = [
                'subject_offering_id',
                'custom_topic_id',
                'teaching_mode',
                'meeting_platform',
                'meeting_url',
                'campus_location_id',
            ];
            $state = array_merge(
                $post->only($fields),
                array_intersect_key($this->all(), array_fill_keys($fields, true))
            );

            $currentTopicIds = $post->customTopics()
                ->pluck('custom_topics.id')
                ->map(fn ($id): int => (int) $id)
                ->all();
            $topicsProvided = $this->exists('custom_topic_ids');
            $legacyProvided = $this->exists('custom_topic_id');

            if ($topicsProvided) {
                $customTopicIds = is_array($this->input('custom_topic_ids'))
                    ? array_values(array_map('intval', $this->input('custom_topic_ids')))
                    : [];
            } elseif ($legacyProvided) {
                $customTopicIds = $this->input('custom_topic_id') === null
                    ? []
                    : [(int) $this->input('custom_topic_id')];
            } else {
                $customTopicIds = $currentTopicIds;
            }

            $legacyTopicId = $legacyProvided
                ? $this->input('custom_topic_id')
                : ($topicsProvided ? null : $post->custom_topic_id);
            $subjectOfferingId = $state['subject_offering_id'] ?? null;

            if (
                $subjectOfferingId !== null
                && ! $topicsProvided
                && ! $legacyProvided
                && $currentTopicIds !== []
            ) {
                $validator->errors()->add(
                    'subject_offering_id',
                    'Switching to an official subject requires the custom topic set to be cleared explicitly.'
                );
            } else {
                $this->validateTopicSelection(
                    $validator,
                    $subjectOfferingId,
                    $customTopicIds,
                    $legacyTopicId
                );
            }

            $this->validateMeetingConfiguration(
                $validator,
                $state['teaching_mode'] ?? null,
                $state['meeting_platform'] ?? null,
                $state['meeting_url'] ?? null,
                $state['campus_location_id'] ?? null
            );

            if (
                in_array($state['teaching_mode'] ?? null, ['in_person', 'both'], true)
                && ($state['campus_location_id'] ?? null) !== null
                && ! DB::table('campus_locations')
                    ->where('id', $state['campus_location_id'])
                    ->where('is_active', true)
                    ->exists()
            ) {
                $validator->errors()->add(
                    'campus_location_id',
                    'An active campus location is required for in-person teaching.'
                );
            }

            $this->validateSlotSet($validator);
        });
    }

    private function hasPostFieldErrors(Validator $validator): bool
    {
        foreach ([
            'title',
            'description',
            'subject_offering_id',
            'custom_topic_id',
            'teaching_mode',
            'meeting_platform',
            'meeting_url',
            'campus_location_id',
            'max_participants',
        ] as $field) {
            if ($validator->errors()->has($field)) {
                return true;
            }
        }

        foreach ($validator->errors()->keys() as $key) {
            if (str_starts_with($key, 'custom_topic_ids.')) {
                return true;
            }
        }

        return false;
    }
}
