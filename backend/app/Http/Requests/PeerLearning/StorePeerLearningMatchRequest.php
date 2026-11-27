<?php

namespace App\Http\Requests\PeerLearning;

use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePeerLearningMatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $peerLearningRequest = $this->route('peerLearningRequest');
        $user = $this->user();

        return $peerLearningRequest instanceof PeerLearningRequest
            && $user !== null
            && $user->can('create', [PeerLearningMatch::class, $peerLearningRequest]);
    }

    public function rules(): array
    {
        return [
            'mentor_post_id' => [
                'required',
                'integer',
                Rule::exists('mentor_posts', 'id'),
            ],
            'message' => ['nullable', 'string', 'max:5000'],

            // The learner must not choose a session date or time. The selected
            // mentor post already defines the availability windows.
            'learner_id' => ['prohibited'],
            'peer_learning_request_id' => ['prohibited'],
            'mentor_profile_id' => ['prohibited'],
            'status' => ['prohibited'],
            'requested_session_date' => ['prohibited'],
            'requested_start_time' => ['prohibited'],
            'requested_end_time' => ['prohibited'],
            'preferred_start_date' => ['prohibited'],
            'preferred_end_date' => ['prohibited'],
            'preferred_start_time' => ['prohibited'],
            'preferred_end_time' => ['prohibited'],
        ];
    }
}
