<?php

namespace App\Http\Requests\PeerLearning;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProposeMentoringSessionRequest extends FormRequest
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
            'match_ids' => [
                'required',
                'array',
                'min:1',
            ],
            'match_ids.*' => [
                'required',
                'integer',
                Rule::exists('peer_learning_matches', 'id'),
            ],
            'scheduled_at' => [
                'required',
                'string',
                // ISO 8601 with a mandatory timezone. The frontend sends
                // toISOString() values (fractional seconds + Z), while other
                // clients may send an explicit offset.
                'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s.vP,Y-m-d\TH:i:s.uP,Y-m-d\TH:i:s\Z,Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s.u\Z',
            ],
            'duration_minutes' => [
                'required',
                'integer',
                'min:1',
                'max:480',
            ],
            'mode' => [
                'required',
                Rule::in(['online', 'in_person']),
            ],
            'conflict_review_token' => ['sometimes', 'nullable', 'string', 'size:64'],

            // Server-controlled fields - prohibited from client
            'peer_learning_match_id' => ['prohibited'],
            'scheduled_at_raw' => ['prohibited'],
            'location_or_link' => ['prohibited'],
            'notes' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
