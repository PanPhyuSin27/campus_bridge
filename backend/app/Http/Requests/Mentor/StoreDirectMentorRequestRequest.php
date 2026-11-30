<?php

namespace App\Http\Requests\Mentor;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A Direct Mentor Request. The learner, mentor profile, source, status and every
 * topic are server-owned and resolved from the authenticated user and the
 * selected post, so they are explicitly prohibited from the payload.
 */
class StoreDirectMentorRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->role === 'student'
            && $user->status === 'active';
    }

    public function rules(): array
    {
        return [
            'message' => ['nullable', 'string', 'max:5000'],

            'learner_id' => ['prohibited'],
            'mentor_profile_id' => ['prohibited'],
            'mentor_post_id' => ['prohibited'],
            'peer_learning_request_id' => ['prohibited'],
            'source' => ['prohibited'],
            'status' => ['prohibited'],
            'subject_offering_id' => ['prohibited'],
            'custom_topic_id' => ['prohibited'],
            'custom_topic_ids' => ['prohibited'],
            'title' => ['prohibited'],
            'description' => ['prohibited'],
            'learning_goal' => ['prohibited'],
            'preferred_mode' => ['prohibited'],
            'preferred_availability' => ['prohibited'],
            'preferred_start_date' => ['prohibited'],
            'preferred_end_date' => ['prohibited'],
            'preferred_start_time' => ['prohibited'],
            'preferred_end_time' => ['prohibited'],
            'availability_id' => ['prohibited'],
        ];
    }
}
