<?php

namespace App\Http\Controllers\Api\V1\PeerLearning;

use App\Http\Controllers\Controller;
use App\Http\Requests\PeerLearning\StoreCustomTopicRequest;
use App\Http\Resources\PeerLearning\CustomTopicResource;
use App\Services\PeerLearning\CustomTopicService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomTopicController extends Controller
{
    public function __construct(
        protected CustomTopicService $service
    ) {}

    public function recent(): AnonymousResourceCollection
    {
        return CustomTopicResource::collection(
            $this->service->getRecentShared()
        );
    }

    public function store(StoreCustomTopicRequest $request): JsonResponse
    {
        $topic = $this->service->createForUser(
            (int) $request->user()->getAuthIdentifier(),
            $request->validated()
        );

        return (new CustomTopicResource($topic))
            ->response()
            ->setStatusCode(201);
    }
}
