<?php

namespace App\Http\Controllers\Api\V1\Mentor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mentor\IndexMentorDiscoveryRequest;
use App\Http\Resources\Mentor\PublicMentorPostResource;
use App\Http\Resources\Mentor\PublicMentorProfileResource;
use App\Http\Resources\Mentor\PublicMentorSummaryResource;
use App\Services\Mentor\MentorDiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            $this->service->paginateMentors(
                $filters,
                $perPage,
                (int) $request->user()->getAuthIdentifier()
            )
        );
    }

    public function show(int $mentorProfile): PublicMentorProfileResource
    {
        return new PublicMentorProfileResource(
            $this->service->getMentor($mentorProfile)
        );
    }

    public function post(Request $request, int $post): PublicMentorPostResource
    {
        $filters = $request->validate([
            'peer_learning_request_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return new PublicMentorPostResource(
            $this->service->getPost(
                $post,
                (int) $request->user()->getAuthIdentifier(),
                isset($filters['peer_learning_request_id']) ? (int) $filters['peer_learning_request_id'] : null,
            )
        );
    }

    public function filters(): JsonResponse
    {
        return response()->json([
            'data' => $this->service->getFilterOptions(),
        ]);
    }

    public function publishedPosts(
        Request $request
    ): AnonymousResourceCollection {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'teaching_mode' => ['nullable', 'in:online,in_person,both'],
            'topic_type' => ['nullable', 'in:official,custom'],
            'academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'year_level_id' => ['nullable', 'integer', 'exists:year_levels,id'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $perPage = $filters['per_page'] ?? 12;

        return PublicMentorPostResource::collection(
            $this->service->paginatePublishedPosts(
                $filters,
                $perPage,
                (int) $request->user()->getAuthIdentifier()
            )
        );
    }
}
