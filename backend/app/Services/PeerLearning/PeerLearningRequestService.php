<?php

namespace App\Services\PeerLearning;

use App\Models\PeerLearningRequest;
use App\Repositories\Contracts\PeerLearning\PeerLearningRequestRepositoryInterface;
use App\Services\Matching\MentorRecommendationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PeerLearningRequestService
{
    public function __construct(
        protected PeerLearningRequestRepositoryInterface $repository,
        protected MentorPostMatchNotifier $matchNotifier,
        protected MentorRecommendationService $recommendations
    ) {}

    public function getAllForLearner(
        int $learnerId,
        array $filters = [],
        ?int $perPage = null
    ): LengthAwarePaginator {
        $requests = $this->repository->paginateForLearner(
            $learnerId,
            $filters,
            $perPage
        );

        $requests->through(
            fn (PeerLearningRequest $request): PeerLearningRequest => $this
                ->attachRecommendationAvailability($request)
        );

        return $requests;
    }

    public function getOpenRequestsForFeed(
        int $viewerId,
        array $filters = [],
        ?int $perPage = null
    ): LengthAwarePaginator {
        return $this->repository->paginateOpenForFeed(
            $viewerId,
            $filters,
            $perPage
        );
    }

    public function getByIdForLearner(
        int $learnerId,
        int $requestId
    ): PeerLearningRequest {
        return $this->attachRecommendationAvailability(
            $this->repository->findForLearner($learnerId, $requestId)
        );
    }

    public function createForLearner(
        int $learnerId,
        array $data
    ): PeerLearningRequest {
        $request = $this->repository->createForLearner($learnerId, $data);

        $this->matchNotifier->notifyForRequest($request);

        return $request;
    }

    public function updateForLearner(
        int $learnerId,
        int $requestId,
        array $data
    ): PeerLearningRequest {
        $request = $this->repository->findForLearner(
            $learnerId,
            $requestId
        );

        $request = $this->repository->update($request, $data);

        $this->matchNotifier->notifyForRequest($request);

        return $request;
    }

    private function attachRecommendationAvailability(
        PeerLearningRequest $request
    ): PeerLearningRequest {
        $request->setAttribute(
            'has_recommendations',
            $this->recommendations->hasRecommendations($request)
        );

        return $request;
    }

    /**
     * Closed feed requests can be permanently removed with their match and
     * booking history. Other requests remain deletable only before matching.
     */
    public function deleteForLearner(
        int $learnerId,
        int $requestId
    ): bool {
        return DB::transaction(function () use ($learnerId, $requestId): bool {
            $request = $this->repository->findForLearner($learnerId, $requestId);
            $lockedRequest = PeerLearningRequest::query()
                ->whereKey($request->id)
                ->where('learner_id', $learnerId)
                ->lockForUpdate()
                ->first();

            if (
                $lockedRequest === null
                || $lockedRequest->source !== PeerLearningRequest::SOURCE_FEED
            ) {
                return false;
            }

            $matches = $lockedRequest->peerLearningMatches()
                ->lockForUpdate()
                ->get();

            if ($lockedRequest->status !== 'closed' && $matches->isNotEmpty()) {
                return false;
            }

            if ($lockedRequest->status === 'closed') {
                foreach ($matches as $match) {
                    $match->mentoringBookings()->lockForUpdate()->get()->each->delete();
                    $match->delete();
                }
            }

            return $this->repository->delete($lockedRequest);
        });
    }
}
