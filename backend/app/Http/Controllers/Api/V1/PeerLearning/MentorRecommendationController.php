<?php

namespace App\Http\Controllers\Api\V1\PeerLearning;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PeerLearning\IndexMentorRecommendationsRequest;
use App\Http\Resources\PeerLearning\MentorRecommendationsResource;
use App\Models\PeerLearningRequest;
use App\Services\Matching\MentorRecommendationService;
use App\Services\Mentor\AvailabilityWindow;

/**
 * Read-only mentor recommendations for one owned, open Learning Request.
 *
 * This endpoint never creates requests, matches or bookings, never changes match
 * status and never reserves capacity. Eligibility is revalidated when the
 * learner actually sends a request.
 */
class MentorRecommendationController extends Controller
{
    public function __construct(
        protected MentorRecommendationService $service
    ) {}

    public function index(
        IndexMentorRecommendationsRequest $request,
        PeerLearningRequest $peerLearningRequest
    ): MentorRecommendationsResource {
        if ($peerLearningRequest->source !== PeerLearningRequest::SOURCE_FEED) {
            throw new ApiException(
                'Recommendations are only available for public learning requests.',
                'request_not_public',
                403
            );
        }

        if ($peerLearningRequest->status !== 'open') {
            throw new ApiException(
                'This learning request is no longer open for mentor recommendations.',
                'request_not_open'
            );
        }

        $result = $this->service->recommend(
            $peerLearningRequest,
            $request->limit()
        );

        return new MentorRecommendationsResource(
            $result,
            $peerLearningRequest,
            $this->service,
            AvailabilityWindow::now()
        );
    }
}
