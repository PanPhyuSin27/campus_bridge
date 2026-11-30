<?php

namespace App\Http\Requests\PeerLearning;

use App\Models\PeerLearningRequest;
use App\Services\Matching\MentorRecommendationService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Recommendations are only for the authenticated owner of an open, public
 * (source=feed) Learning Request.
 */
class IndexMentorRecommendationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $learningRequest = $this->learningRequest();

        if ($user === null || $learningRequest === null) {
            return false;
        }

        return $user->role === 'student'
            && $user->status === 'active'
            && (int) $learningRequest->learner_id === (int) $user->getKey();
    }

    public function rules(): array
    {
        return [
            'limit' => [
                'sometimes',
                'integer',
                'min:'.MentorRecommendationService::MIN_LIMIT,
                'max:'.MentorRecommendationService::MAX_LIMIT,
            ],
        ];
    }

    public function learningRequest(): ?PeerLearningRequest
    {
        $routeValue = $this->route('peerLearningRequest');

        if ($routeValue instanceof PeerLearningRequest) {
            return $routeValue;
        }

        return null;
    }

    public function limit(): int
    {
        $limit = $this->validated('limit');

        return $limit === null
            ? MentorRecommendationService::DEFAULT_LIMIT
            : (int) $limit;
    }
}
