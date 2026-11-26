<?php

namespace App\Http\Requests\Mentor;

use App\Models\MentorPost;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMentorPostRequest extends FormRequest
{
    protected const PLATFORMS = [
        'Google Meet',
        'Zoom',
        'Microsoft Teams',
        'Jitsi Meet',
        'Other',
    ];

    public function authorize(): bool
    {
        return $this->user() instanceof User
            && $this->user()->role === 'student'
            && $this->user()->status === 'active'
            && $this->user()->can('create', MentorPost::class);
    }

    public function rules(): array
    {
        return [
            'id' => ['prohibited'],
            'mentor_profile_id' => ['prohibited'],
            'status' => ['prohibited'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string'],
            'subject_offering_id' => [
                'nullable',
                'integer',
                Rule::exists('subject_offerings', 'id'),
            ],
            'custom_topic_id' => [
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
                'required',
                Rule::in(['online', 'in_person', 'both']),
            ],
            'meeting_platform' => [
                'nullable',
                'string',
                Rule::in(self::PLATFORMS),
            ],
            'meeting_url' => ['nullable', 'string', 'url', 'max:65535'],
            'campus_location_id' => [
                'nullable',
                'integer',
                Rule::exists('campus_locations', 'id')
                    ->where('is_active', true),
            ],
            'max_participants' => ['required', 'integer', 'min:1', 'max:30'],
            'availability_slots' => ['required', 'array', 'min:1'],
            'availability_slots.*' => [
                'array:id,start_date,end_date,start_time,end_time,mentor_profile_id,mentor_post_id,is_default,day_of_week',
            ],
            'availability_slots.*.id' => ['prohibited'],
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
            $this->validatePostState($validator);
            $this->validateSlotSet($validator);
        });
    }

    protected function prepareForValidation(): void
    {
        if (
            ! $this->exists('custom_topic_ids')
            && $this->exists('custom_topic_id')
            && $this->input('custom_topic_id') !== null
        ) {
            $this->merge([
                'custom_topic_ids' => [$this->input('custom_topic_id')],
            ]);
        }
    }

    protected function validatePostState(Validator $validator): void
    {
        if ($this->hasPostFieldErrors($validator)) {
            return;
        }

        $this->validateTopicSelection(
            $validator,
            $this->input('subject_offering_id'),
            $this->input('custom_topic_ids'),
            $this->input('custom_topic_id')
        );

        $this->validateMeetingConfiguration(
            $validator,
            $this->input('teaching_mode'),
            $this->input('meeting_platform'),
            $this->input('meeting_url'),
            $this->input('campus_location_id')
        );
    }

    protected function validateTopicSelection(
        Validator $validator,
        mixed $subjectOfferingId,
        mixed $customTopicIds,
        mixed $legacyCustomTopicId
    ): void {
        $topicIds = is_array($customTopicIds)
            ? array_values(array_map('intval', $customTopicIds))
            : [];
        $hasLegacyTopic = $legacyCustomTopicId !== null;

        if ($subjectOfferingId !== null) {
            if ($topicIds !== [] || $hasLegacyTopic) {
                $validator->errors()->add(
                    'subject_offering_id',
                    'Exactly one subject offering or a set of custom topics must be selected.'
                );
            }

            return;
        }

        if ($topicIds === []) {
            $validator->errors()->add(
                'custom_topic_ids',
                'At least one custom topic must be selected.'
            );

            return;
        }

        if ($hasLegacyTopic && ! in_array((int) $legacyCustomTopicId, $topicIds, true)) {
            $validator->errors()->add(
                'custom_topic_id',
                'The legacy custom topic must be part of the selected custom topics.'
            );
        }
    }

    protected function validateMeetingConfiguration(
        Validator $validator,
        mixed $teachingMode,
        mixed $meetingPlatform,
        mixed $meetingUrl,
        mixed $campusLocationId
    ): void {
        $usesOnline = in_array($teachingMode, ['online', 'both'], true);
        $usesCampus = in_array($teachingMode, ['in_person', 'both'], true);

        if ($usesOnline && $meetingPlatform === null) {
            $validator->errors()->add(
                'meeting_platform',
                'A meeting platform is required for online teaching.'
            );
        }

        $validHttpsUrl = is_string($meetingUrl)
            && filter_var($meetingUrl, FILTER_VALIDATE_URL) !== false
            && str_starts_with(strtolower($meetingUrl), 'https://');

        if ($usesOnline && ! $validHttpsUrl) {
            $validator->errors()->add(
                'meeting_url',
                'A valid HTTPS meeting URL is required for online teaching.'
            );
        }

        if ($usesOnline && ! in_array($meetingPlatform, self::PLATFORMS, true)) {
            $validator->errors()->add(
                'meeting_platform',
                'Select a supported online meeting platform.'
            );
        }

        if (! $usesOnline && ($meetingPlatform !== null || $meetingUrl !== null)) {
            $validator->errors()->add(
                'meeting_platform',
                'Meeting platform and URL must be empty for in-person-only teaching.'
            );
        }

        if ($usesCampus && $campusLocationId === null) {
            $validator->errors()->add(
                'campus_location_id',
                'An active campus location is required for in-person teaching.'
            );
        }

        if (! $usesCampus && $campusLocationId !== null) {
            $validator->errors()->add(
                'campus_location_id',
                'A campus location is only allowed for in-person teaching.'
            );
        }
    }

    protected function validateSlotSet(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty() || ! $this->has('availability_slots')) {
            return;
        }

        $slots = $this->input('availability_slots');

        if (! is_array($slots)) {
            return;
        }

        foreach ($slots as $leftIndex => $left) {
            if (! is_array($left) || ! $this->hasValidSlotTimes($left)) {
                continue;
            }

            foreach (array_slice($slots, (int) $leftIndex + 1, null, true) as $rightIndex => $right) {
                if (! is_array($right) || ! $this->hasValidSlotTimes($right)) {
                    continue;
                }

                $datesOverlap = $left['start_date'] <= $right['end_date']
                    && $right['start_date'] <= $left['end_date'];
                $timesOverlap = $left['start_time'] < $right['end_time']
                    && $right['start_time'] < $left['end_time'];

                if ($datesOverlap && $timesOverlap) {
                    $validator->errors()->add(
                        "availability_slots.{$rightIndex}.start_time",
                        'Availability slots cannot overlap within the same mentor post.'
                    );
                }
            }
        }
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

    private function hasValidSlotTimes(array $slot): bool
    {
        return isset(
            $slot['start_date'],
            $slot['end_date'],
            $slot['start_time'],
            $slot['end_time']
        )
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $slot['start_date']) === 1
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $slot['end_date']) === 1
            && preg_match('/^\d{2}:\d{2}$/', (string) $slot['start_time']) === 1
            && preg_match('/^\d{2}:\d{2}$/', (string) $slot['end_time']) === 1
            && $slot['start_date'] <= $slot['end_date']
            && $slot['start_time'] < $slot['end_time'];
    }
}
