<?php

namespace App\Http\Controllers\Api\V1\PeerLearning;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PeerLearning\IndexMentorBookingsRequest;
use App\Http\Requests\PeerLearning\IndexLearnerBookingsRequest;
use App\Http\Requests\PeerLearning\ProposeMentoringSessionRequest;
use App\Http\Resources\PeerLearning\MentoringBookingResource;
use App\Models\MentoringBooking;
use App\Models\PeerLearningMatch;
use App\Services\PeerLearning\MentoringBookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MentoringBookingController extends Controller
{
    public function __construct(
        protected MentoringBookingService $service
    ) {}

    /**
     * Mentor proposes a session for selected accepted matches.
     */
    public function propose(
        ProposeMentoringSessionRequest $request,
        PeerLearningMatch $match
    ): JsonResponse {
        // The route-bound match is the authoritative post context. Requiring it
        // to be part of the submitted batch stops a request from silently
        // proposing a session for a different match than the route authorized.
        $mentorUserId = (int) $request->user()->getAuthIdentifier();
        $matchIds = array_map('intval', $request->validated('match_ids'));

        if (! in_array((int) $match->id, $matchIds, true)) {
            throw new ApiException(
                'The route match must be included in the selected match IDs.',
                'route_match_mismatch',
                422
            );
        }

        $mentorPostId = (int) $match->mentor_post_id;

        $bookings = $this->service->proposeSession(
            $mentorUserId,
            $mentorPostId,
            $request->validated()
        );

        $summary = [
            'total_learners' => count($bookings),
            'scheduled_learners' => count(array_filter($bookings, fn (MentoringBooking $booking): bool => $booking->status === 'pending')),
            'rejected_learners' => count(array_filter($bookings, fn (MentoringBooking $booking): bool => $booking->status === 'rejected')),
        ];

        return MentoringBookingResource::collection($bookings)
            ->additional(['message' => 'Session proposed successfully.', 'summary' => $summary])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Review current scheduling conflicts before the mentor confirms a session.
     */
    public function reviewConflicts(
        ProposeMentoringSessionRequest $request,
        PeerLearningMatch $match
    ): JsonResponse {
        $mentorUserId = (int) $request->user()->getAuthIdentifier();
        $matchIds = array_map('intval', $request->validated('match_ids'));

        if (! in_array((int) $match->id, $matchIds, true)) {
            throw new ApiException(
                'The route match must be included in the selected match IDs.',
                'route_match_mismatch',
                422
            );
        }

        $review = $this->service->reviewSession(
            $mentorUserId,
            (int) $match->mentor_post_id,
            $request->validated()
        );

        return response()->json(['data' => $review]);
    }

    /**
     * Get all bookings for the authenticated learner.
     */
    public function learnerBookings(IndexLearnerBookingsRequest $request): JsonResponse
    {
        $learnerUserId = (int) $request->user()->getAuthIdentifier();

        $bookings = $this->service->getLearnerBookings(
            $learnerUserId,
            $request->validated()
        );

        return MentoringBookingResource::collection($bookings)->response();
    }

    /**
     * Get all bookings for the authenticated mentor.
     */
    public function mentorBookings(IndexMentorBookingsRequest $request): JsonResponse
    {
        $mentorUserId = (int) $request->user()->getAuthIdentifier();

        $bookings = $this->service->getMentorBookings(
            $mentorUserId,
            $request->validated()
        );

        return MentoringBookingResource::collection($bookings)->response();
    }

    /**
     * Get authorized booking details.
     */
    public function show(Request $request, MentoringBooking $booking): JsonResponse
    {
        $userId = (int) $request->user()->getAuthIdentifier();

        $booking = $this->service->getBookingDetails($userId, $booking->id);

        if ($booking === null) {
            return response()->json([
                'message' => 'Booking not found.',
            ], 404);
        }

        return (new MentoringBookingResource($booking))->response();
    }

    /**
     * Reveal the private meeting link / place for a booking.
     *
     * The mentor always sees it. The learner only sees it once the booking is
     * confirmed. Cancelled and rejected proposals never expose it. This is the
     * only entry point that emits the link, so the list endpoints cannot leak
     * it by accident.
     */
    public function meetingLink(Request $request, MentoringBooking $booking): JsonResponse
    {
        $userId = (int) $request->user()->getAuthIdentifier();

        $booking = $this->service->getMeetingLink($userId, $booking->id);

        return response()->json([
            'data' => [
                'booking_id' => (int) $booking->id,
                'status' => $booking->status,
                'mode' => $booking->mode,
                'location_or_link' => $booking->location_or_link,
                'notes' => $booking->notes,
            ],
        ]);
    }

    /**
     * Learner confirms their pending booking.
     */
    public function confirm(Request $request, MentoringBooking $booking): JsonResponse
    {
        $learnerUserId = (int) $request->user()->getAuthIdentifier();

        $booking = $this->service->confirmBooking($learnerUserId, $booking->id);

        return (new MentoringBookingResource($booking))
            ->additional(['message' => 'Booking confirmed.'])
            ->response();
    }

    /**
     * Learner rejects their pending booking.
     */
    public function reject(Request $request, MentoringBooking $booking): JsonResponse
    {
        $learnerUserId = (int) $request->user()->getAuthIdentifier();

        $booking = $this->service->rejectBooking($learnerUserId, $booking->id);

        return (new MentoringBookingResource($booking))
            ->additional(['message' => 'Booking declined.'])
            ->response();
    }

    /**
     * Authorized user cancels a pending or confirmed booking.
     */
    public function cancel(Request $request, MentoringBooking $booking): JsonResponse
    {
        $userId = (int) $request->user()->getAuthIdentifier();

        $booking = $this->service->cancelBooking($userId, $booking->id);

        return (new MentoringBookingResource($booking))
            ->additional(['message' => 'Booking cancelled.'])
            ->response();
    }

    /**
     * Mentor marks a confirmed booking as completed.
     */
    public function complete(Request $request, MentoringBooking $booking): JsonResponse
    {
        $mentorUserId = (int) $request->user()->getAuthIdentifier();

        $booking = $this->service->completeBooking($mentorUserId, $booking->id);

        return (new MentoringBookingResource($booking))
            ->additional(['message' => 'Booking marked as completed.'])
            ->response();
    }

    /**
     * Get accepted matches available for scheduling on a mentor's post.
     */
    public function availableMatches(Request $request, int $mentorPostId): JsonResponse
    {
        $mentorUserId = (int) $request->user()->getAuthIdentifier();

        $matches = $this->service->getAvailableMatchesForPost($mentorUserId, $mentorPostId);

        return response()->json([
            'data' => $matches,
            'meta' => [
                'mentor_post_id' => $mentorPostId,
                'availability_slots' => $this->service->getAvailabilitySlotsForPost(
                    $mentorUserId,
                    $mentorPostId
                ),
            ],
        ]);
    }
}
