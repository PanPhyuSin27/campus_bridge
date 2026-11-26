<?php

namespace App\Http\Controllers\Api\V1\PeerLearning;

use App\Http\Controllers\Controller;
use App\Http\Requests\PeerLearning\StorePeerLearningMatchRequest;
use App\Http\Resources\PeerLearning\PeerLearningMatchResource;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Services\PeerLearning\PeerLearningMatchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PeerLearningMatchController extends Controller
{
    public function __construct(
        protected PeerLearningMatchService $service
    ) {}

    public function store(
        StorePeerLearningMatchRequest $request,
        PeerLearningRequest $peerLearningRequest
    ): JsonResponse {
        $match = $this->service->createForLearner(
            (int) $request->user()->getAuthIdentifier(),
            $peerLearningRequest,
            $request->validated()
        );

        return (new PeerLearningMatchResource($match))
            ->additional(['message' => 'Mentor request sent successfully!'])
            ->response()
            ->setStatusCode(201);
    }

    public function incoming(Request $request): JsonResponse
    {
        $matches = PeerLearningMatch::query()
            ->whereHas(
                'mentorPost.mentorProfile',
                fn (Builder $query) => $query->where('user_id', $request->user()->getAuthIdentifier())
            )
            ->with([
                'mentorPost',
                'peerLearningRequest.learner',
                'peerLearningRequest.subjectOffering.subject',
                'peerLearningRequest.customTopic',
            ])
            ->latest()
            ->paginate(15);

        return PeerLearningMatchResource::collection($matches)->response();
    }

    public function accept(Request $request, PeerLearningMatch $match): JsonResponse
    {
        $updated = $this->service->acceptForMentor(
            (int) $request->user()->getAuthIdentifier(),
            $match
        );

        return (new PeerLearningMatchResource($updated))
            ->additional(['message' => 'Mentor request accepted.'])
            ->response();
    }

    public function reject(Request $request, PeerLearningMatch $match): JsonResponse
    {
        $updated = $this->service->rejectForMentor(
            (int) $request->user()->getAuthIdentifier(),
            $match
        );

        return (new PeerLearningMatchResource($updated))
            ->additional(['message' => 'Mentor request rejected.'])
            ->response();
    }
}
