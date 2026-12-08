<?php

namespace App\Http\Controllers\Api\V1\Mentor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mentor\IndexMentorDiscoveryRequest;
use App\Http\Resources\Mentor\PublicMentorPostResource;
use App\Http\Resources\Mentor\PublicMentorProfileResource;
use App\Http\Resources\Mentor\PublicMentorSummaryResource;
use App\Services\Mentor\MentorDiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MentorDiscoveryController extends Controller
{
    public function __construct(
        protected MentorDiscoveryService $service
    ) {}

    public function index(IndexMentorDiscoveryRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $perPage = $filters['per_page'] ?? null;

        unset($filters['per_page']);

        return PublicMentorSummaryResource::collection(
            $this->service->paginateMentors($filters, $perPage)
        );
    }

    public function show(int $mentorProfile): PublicMentorProfileResource
    {
        return new PublicMentorProfileResource(
            $this->service->getMentor($mentorProfile)
        );
    }

    public function post(int $post): PublicMentorPostResource
    {
        return new PublicMentorPostResource(
            $this->service->getPost($post)
        );
    }

    public function filters(): JsonResponse
    {
        return response()->json([
            'data' => $this->service->getFilterOptions(),
        ]);
    }

    public function publishedPosts(
        \Illuminate\Http\Request $request
    ): AnonymousResourceCollection {
        $perPage = min(
            max((int) $request->input('per_page', 12), 1),
            50
        );

        return PublicMentorPostResource::collection(
            $this->service->paginatePublishedPosts($perPage)
        );
    }
}
