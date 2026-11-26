<?php

namespace App\Http\Controllers\Api\V1\PeerLearning;

use App\Http\Controllers\Controller;
use App\Http\Requests\PeerLearning\StorePeerLearningMatchRequest;
use App\Http\Resources\PeerLearning\PeerLearningMatchResource;
use App\Models\PeerLearningRequest;
use App\Services\PeerLearning\PeerLearningMatchService;
use Illuminate\Http\JsonResponse;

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
}
