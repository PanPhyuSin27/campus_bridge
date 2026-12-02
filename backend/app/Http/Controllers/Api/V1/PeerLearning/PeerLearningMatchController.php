<?php

namespace App\Http\Controllers\Api\V1\PeerLearning;

use App\Http\Controllers\Controller;
use App\Http\Requests\PeerLearning\ConfirmArrangementRequest;
use App\Http\Requests\PeerLearning\StorePeerLearningMatchRequest;
use App\Http\Resources\PeerLearning\LearnerMatchResource;
use App\Http\Resources\PeerLearning\PeerLearningMatchResource;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Services\PeerLearning\PeerLearningArrangementService;
use App\Services\PeerLearning\PeerLearningMatchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PeerLearningMatchController extends Controller
{
    public function __construct(
        protected PeerLearningMatchService $service,
        protected PeerLearningArrangementService $arrangements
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

    /**
     * Accepted and completed matches plus any pending match whose mentor has
     * since changed the arrangement. Pending learners need the same review
     * surface: otherwise an outdated request can only be discovered indirectly
     * from the request list, with no way to acknowledge or cancel it here.
     */
    public function learnerMatches(Request $request): JsonResponse
    {
        $learnerUserId = (int) $request->user()->getAuthIdentifier();

        $matches = PeerLearningMatch::query()
            ->whereHas(
                'peerLearningRequest',
                fn (Builder $query) => $query->where('learner_id', $learnerUserId)
            )
            ->where(function (Builder $query): void {
                $query->whereIn('status', ['accepted', 'completed'])
                    ->orWhere(function (Builder $query): void {
                        $query->where('status', 'pending')
                            ->whereHas(
                                'mentorPost',
                                fn (Builder $post) => $post->whereColumn(
                                    'mentor_posts.arrangement_version',
                                    '>',
                                    'peer_learning_matches.confirmed_arrangement_version'
                                )
                            );
                    });
            })
            ->with([
                'mentorPost',
                'mentorProfile.user.studentProfile',
                'peerLearningRequest.customTopic',
                'peerLearningRequest.subjectOffering.subject',
                'mentoringBookings',
            ])
            ->latest()
            ->get();

        return LearnerMatchResource::collection($matches)->response();
    }

    /**
     * Accepted matches on the mentor's posts that do not yet have an active
     * booking. Drives the Accepted Learners scheduling surface.
     *
     * Returns a plain {data: [...]} payload instead of a Laravel resource
     * collection so the keys are never wrapped twice (data.data). The shape is
     * the match summary plus the learner's display name, which is all the
     * scheduling UI reads.
     */
    public function mentorAcceptedMatches(Request $request): JsonResponse
    {
        $mentorUserId = (int) $request->user()->getAuthIdentifier();

        $matches = PeerLearningMatch::query()
            ->whereHas(
                'mentorPost.mentorProfile',
                fn (Builder $query) => $query->where('user_id', $mentorUserId)
            )
            ->where('status', 'accepted')
            ->whereDoesntHave(
                'mentoringBookings',
                fn (Builder $query) => $query->whereIn('status', ['pending', 'confirmed'])
            )
            ->with([
                'mentorPost',
                'peerLearningRequest.learner',
                'peerLearningRequest.customTopic',
                'peerLearningRequest.subjectOffering.subject',
            ])
            ->latest()
            ->get();

        return response()->json([
            'data' => $matches->map(function (PeerLearningMatch $match): array {
                $request = $match->peerLearningRequest;

                return [
                    'id' => (int) $match->id,
                    'peer_learning_request_id' => (int) $match->peer_learning_request_id,
                    'mentor_profile_id' => (int) $match->mentor_profile_id,
                    'mentor_post_id' => $match->mentor_post_id === null
                        ? null
                        : (int) $match->mentor_post_id,
                    'message' => $match->message,
                    'status' => $match->status,
                    'requires_confirmation' => $match->requiresReconfirmation(),
                    'arrangement_version' => $match->mentorPost?->arrangement_version,
                    'created_at' => $match->created_at?->toISOString(),
                    'mentor_post' => $match->mentorPost ? [
                        'id' => (int) $match->mentorPost->id,
                        'title' => $match->mentorPost->title,
                        'teaching_mode' => $match->mentorPost->teaching_mode,
                        'status' => $match->mentorPost->status,
                    ] : null,
                    'peer_learning_request' => $request ? [
                        'id' => (int) $request->id,
                        'title' => $request->title,
                        'description' => $request->description,
                        'topic_title' => $request->customTopic?->title
                            ?? $request->subjectOffering?->subject?->subject_name,
                        'learner' => $request->learner ? [
                            'id' => (int) $request->learner->id,
                            'name' => $request->learner->name,
                        ] : null,
                    ] : null,
                ];
            })->values()->all(),
        ]);
    }

    /**
     * Learner acknowledges the mentor post's latest arrangement version.
     */
    public function confirmChanges(
        ConfirmArrangementRequest $request,
        PeerLearningMatch $match
    ): JsonResponse {
        $result = $this->arrangements->confirm(
            $request->user(),
            $match,
            (int) $request->validated('arrangement_version')
        );

        $matched = $result['match']->load(['mentorPost', 'peerLearningRequest', 'mentorProfile.user']);

        return (new PeerLearningMatchResource($matched))
            ->additional([
                'message' => 'Arrangement confirmed.',
                'arrangement_version' => $result['version'],
            ])
            ->response();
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

    /**
     * Learner withdraws their own pending or accepted mentor request.
     */
    public function cancel(Request $request, PeerLearningMatch $match): JsonResponse
    {
        $updated = $this->service->cancelForLearner(
            (int) $request->user()->getAuthIdentifier(),
            $match
        );

        return (new PeerLearningMatchResource($updated))
            ->additional(['message' => 'Mentor request cancelled.'])
            ->response();
    }
}
