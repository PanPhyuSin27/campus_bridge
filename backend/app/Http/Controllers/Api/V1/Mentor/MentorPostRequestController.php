<?php

namespace App\Http\Controllers\Api\V1\Mentor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mentor\StoreDirectMentorRequestRequest;
use App\Http\Resources\PeerLearning\PeerLearningMatchResource;
use App\Models\MentorPost;
use App\Services\PeerLearning\PeerLearningMatchService;
use Illuminate\Http\JsonResponse;

/**
 * Direct Mentor Request: a learner requests a specific mentor post without
 * creating a Learning Request first. The learner comes from the session and the
 * mentor profile from the post.
 */
class MentorPostRequestController extends Controller
{
    public function __construct(
        protected PeerLearningMatchService $service
    ) {}

    public function store(
        StoreDirectMentorRequestRequest $request,
        MentorPost $mentorPost
    ): JsonResponse {
        $match = $this->service->createDirectForLearner(
            (int) $request->user()->getAuthIdentifier(),
            (int) $mentorPost->id,
            $request->validated('message')
        );

        return (new PeerLearningMatchResource($match))
            ->additional(['message' => 'Mentor request sent successfully!'])
            ->response()
            ->setStatusCode(201);
    }
}
