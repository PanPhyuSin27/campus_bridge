<?php

namespace App\Http\Controllers\Api\V1\Mentor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mentor\IndexMentorPostRequest;
use App\Http\Requests\Mentor\StoreMentorPostRequest;
use App\Http\Requests\Mentor\UpdateMentorPostRequest;
use App\Http\Resources\Mentor\MentorPostOwnerResource;
use App\Models\MentorPost;
use App\Models\User;
use App\Services\Mentor\MentorPostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MentorPostController extends Controller
{
    public function __construct(
        protected MentorPostService $service
    ) {}

    public function store(StoreMentorPostRequest $request): JsonResponse
    {
        $post = $this->service->createForUser(
            (int) $request->user()->getAuthIdentifier(),
            $request->validated()
        );

        return (new MentorPostOwnerResource($post))
            ->response()
            ->setStatusCode(201);
    }

    public function index(IndexMentorPostRequest $request): AnonymousResourceCollection
    {
        return MentorPostOwnerResource::collection(
            $this->service->listForUser(
                (int) $request->user()->getAuthIdentifier(),
                $request->validated()
            )
        );
    }

    public function show(Request $request, MentorPost $post): MentorPostOwnerResource
    {
        $this->authorize('view', $post);

        return new MentorPostOwnerResource(
            $this->service->findForUser(
                (int) $request->user()->getAuthIdentifier(),
                $post->id
            )
        );
    }

    public function update(
        UpdateMentorPostRequest $request,
        MentorPost $post
    ): MentorPostOwnerResource {
        return new MentorPostOwnerResource(
            $this->service->updateForUser(
                (int) $request->user()->getAuthIdentifier(),
                $post->id,
                $request->validated()
            )
        );
    }

    public function destroy(Request $request, MentorPost $post): JsonResponse
    {
        $this->authorize('update', $post);
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        $this->service->deleteForUser((int) $user->getAuthIdentifier(), $post->id);

        return response()->json(['message' => 'Mentor post deleted.']);
    }

    public function publish(Request $request, MentorPost $post): MentorPostOwnerResource
    {
        return $this->transition($request, $post, 'publish');
    }

    public function pause(Request $request, MentorPost $post): MentorPostOwnerResource
    {
        return $this->transition($request, $post, 'pause');
    }

    public function resume(Request $request, MentorPost $post): MentorPostOwnerResource
    {
        return $this->transition($request, $post, 'resume');
    }

    public function archive(Request $request, MentorPost $post): MentorPostOwnerResource
    {
        return $this->transition($request, $post, 'archive');
    }

    private function transition(
        Request $request,
        MentorPost $post,
        string $action
    ): MentorPostOwnerResource {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        $this->authorize('update', $post);

        return new MentorPostOwnerResource(
            $this->service->transition(
                (int) $user->getAuthIdentifier(),
                $post->id,
                $action
            )
        );
    }
}
