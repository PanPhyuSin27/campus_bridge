<?php

namespace App\Http\Controllers\Api\V1\Mentor;

use App\Http\Requests\Mentor\StoreMentorProfileRequest;
use App\Http\Requests\Mentor\UpdateMentorProfileRequest;
use App\Http\Resources\Mentor\MentorProfileResource;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentor\MentorProfileService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as RoutingController;

class MentorProfileController extends RoutingController
{
    use AuthorizesRequests;

    public function __construct(
        protected MentorProfileService $service
    ) {}

    public function store(
        StoreMentorProfileRequest $request
    ): JsonResponse {
        $this->authorize('create', MentorProfile::class);

        $user = $this->activeStudent($request);
        $profile = $this->service->createForUser(
            (int) $user->getAuthIdentifier(),
            $request->validated()
        );

        return (new MentorProfileResource($profile))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request): MentorProfileResource
    {
        $user = $this->activeStudent($request);
        $profile = $this->service->findForUser(
            (int) $user->getAuthIdentifier()
        );

        $this->authorize('view', $profile);

        return new MentorProfileResource($profile);
    }

    public function update(
        UpdateMentorProfileRequest $request
    ): MentorProfileResource {
        $user = $this->activeStudent($request);
        $profile = $this->service->findForUser(
            (int) $user->getAuthIdentifier()
        );

        $this->authorize('update', $profile);

        return new MentorProfileResource(
            $this->service->updateForUser(
                (int) $user->getAuthIdentifier(),
                $request->validated()
            )
        );
    }

    public function deactivate(Request $request): MentorProfileResource
    {
        $user = $this->activeStudent($request);
        $profile = $this->service->findForUser(
            (int) $user->getAuthIdentifier()
        );

        $this->authorize('deactivate', $profile);

        return new MentorProfileResource(
            $this->service->deactivateForUser(
                (int) $user->getAuthIdentifier()
            )
        );
    }

    public function reactivate(Request $request): MentorProfileResource
    {
        $user = $this->activeStudent($request);
        $profile = $this->service->findForUser(
            (int) $user->getAuthIdentifier()
        );

        $this->authorize('reactivate', $profile);

        return new MentorProfileResource(
            $this->service->reactivateForUser(
                (int) $user->getAuthIdentifier()
            )
        );
    }

    private function activeStudent(Request $request): User
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User
                && $user->role === 'student'
                && $user->status === 'active',
            403
        );

        return $user;
    }
}
