<?php

namespace App\Services\Mentor;

use App\Models\MentorPost;
use App\Repositories\Contracts\Mentor\MentorPostRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use App\Services\PeerLearning\MentorMatchRules;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class MentorPostService
{
    private const ONLINE_PLATFORMS = [
        'Google Meet',
        'Zoom',
        'Microsoft Teams',
        'Jitsi Meet',
        'Other',
    ];

    /**
     * Capacity changes must not strand accepted participants, so the post row
     * is locked and the occupied count read from current committed state before
     * any max_participants update is applied.
     */
    public function __construct(
        protected MentorPostRepositoryInterface $repository,
        protected PeerLearningMatchRepositoryInterface $matches,
        protected MentorMatchRules $rules
    ) {}

    public function listForUser(int $userId, array $filters = []): Collection
    {
        $profile = $this->repository->findProfileForUser($userId);

        return $this->repository->listForProfile($profile->id, $filters);
    }

    public function createForUser(int $userId, array $data): MentorPost
    {
        return DB::transaction(function () use ($userId, $data): MentorPost {
            $profile = $this->repository->findProfileForUser($userId, true);
            $slots = $data['availability_slots'] ?? [];
            unset($data['availability_slots']);
            $topicIds = $this->extractCustomTopicIds($data);
            unset($data['custom_topic_ids']);

            if ($slots === []) {
                throw ValidationException::withMessages([
                    'availability_slots' => 'At least one availability slot is required.',
                ]);
            }

            $data['custom_topic_id'] = ($data['subject_offering_id'] ?? null) !== null
                ? null
                : ($topicIds[0] ?? null);

            $post = $this->repository->createForProfile($profile->id, $data);
            $this->repository->syncCustomTopics($post, $topicIds);
            $this->repository->syncAvailabilitySlots($post, $profile->id, $slots);

            return $this->repository->reload($post);
        });
    }

    public function findForUser(int $userId, int $postId): MentorPost
    {
        $profile = $this->repository->findProfileForUser($userId);
        $post = $this->repository->findOwnedPost($profile->id, $postId);

        return $this->repository->reload($post);
    }

    public function updateForUser(int $userId, int $postId, array $data): MentorPost
    {
        return DB::transaction(function () use ($userId, $postId, $data): MentorPost {
            $post = $this->repository->findOwnedPostForUpdate($userId, $postId);
            $this->ensureEditable($post);
            $profile = $this->repository->findProfileForUser($userId, true);

            // findOwnedPostForUpdate() already holds the post row lock, so the
            // occupied count read here is current committed state.
            $this->ensureCapacityNotBelowOccupied(
                $post,
                array_key_exists('max_participants', $data)
                    ? (int) $data['max_participants']
                    : null
            );
            $slotsWereProvided = array_key_exists('availability_slots', $data);
            $slots = $data['availability_slots'] ?? [];
            unset($data['availability_slots']);
            $topicsWereProvided = array_key_exists('custom_topic_ids', $data);
            $topicIds = $topicsWereProvided
                ? $this->normalizeTopicIds($data['custom_topic_ids'])
                : [];
            unset($data['custom_topic_ids']);
            $legacyWasProvided = array_key_exists('custom_topic_id', $data);
            $effectiveSubjectId = array_key_exists('subject_offering_id', $data)
                ? $data['subject_offering_id']
                : $post->subject_offering_id;
            $clearsTopics = $topicsWereProvided
                || (
                    $effectiveSubjectId !== null
                    && $legacyWasProvided
                    && $data['custom_topic_id'] === null
                );

            if ($topicsWereProvided) {
                $data['custom_topic_id'] = $topicIds[0] ?? null;
            } elseif ($effectiveSubjectId !== null && $legacyWasProvided) {
                $data['custom_topic_id'] = null;
            }

            $this->repository->update($post, $data);

            if ($clearsTopics) {
                $this->repository->syncCustomTopics($post, $topicIds);
            }

            if ($slotsWereProvided) {
                if ($slots === []) {
                    throw ValidationException::withMessages([
                        'availability_slots' => 'At least one availability slot is required.',
                    ]);
                }

                $this->repository->syncAvailabilitySlots($post, $profile->id, $slots);
            }

            $post = $this->repository->reload($post);

            if ($post->status === 'published') {
                $this->ensurePublishable($post, $profile->is_active);
            }

            return $post;
        });
    }

    public function transition(int $userId, int $postId, string $action): MentorPost
    {
        return DB::transaction(function () use ($userId, $postId, $action): MentorPost {
            $post = $this->repository->findOwnedPostForUpdate($userId, $postId);
            $profile = $this->repository->findProfileForUser($userId, true);

            $targetStatus = match ($action) {
                'publish' => $this->transitionFrom($post, 'draft', 'published', $action),
                'pause' => $this->transitionFrom($post, 'published', 'paused', $action),
                'resume' => $this->transitionFrom($post, 'paused', 'published', $action),
                'archive' => $this->archiveTransition($post),
                default => throw new \LogicException('Unsupported mentor post transition.'),
            };

            if (in_array($action, ['publish', 'resume'], true)) {
                $this->ensurePublishable($post, $profile->is_active);
            }

            $post->status = $targetStatus;
            $post->save();

            return $this->repository->reload($post);
        });
    }

    private function transitionFrom(
        MentorPost $post,
        string $expected,
        string $target,
        string $action
    ): string {
        if ($post->status === 'archived') {
            throw new ConflictHttpException('Archived mentor posts cannot be changed.');
        }

        if ($post->status !== $expected) {
            $verb = match ($action) {
                'publish' => 'published',
                'pause' => 'paused',
                'resume' => 'resumed',
                default => $action,
            };

            throw new ConflictHttpException(
                "A mentor post cannot be {$verb} from the {$post->status} state."
            );
        }

        return $target;
    }

    private function archiveTransition(MentorPost $post): string
    {
        if (! in_array($post->status, ['draft', 'published', 'paused'], true)) {
            throw new ConflictHttpException('Archived mentor posts cannot be changed.');
        }

        return 'archived';
    }

    private function extractCustomTopicIds(array $data): array
    {
        if (array_key_exists('custom_topic_ids', $data)) {
            return $this->normalizeTopicIds($data['custom_topic_ids']);
        }

        $legacyId = $data['custom_topic_id'] ?? null;

        return $legacyId === null ? [] : [(int) $legacyId];
    }

    private function normalizeTopicIds(mixed $topicIds): array
    {
        if (! is_array($topicIds)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $topicIds)));
    }

    private function ensureEditable(MentorPost $post): void
    {        if ($post->status === 'archived') {
            throw new ConflictHttpException('Archived mentor posts cannot be edited.');
        }
    }

    private function ensurePublishable(MentorPost $post, bool $profileIsActive): void
    {
        if (! $profileIsActive) {
            throw new ConflictHttpException(
                'An active mentor profile is required to publish or resume a post.'
            );
        }

        $topicIsValid = ($post->subject_offering_id !== null)
            !== $post->customTopics->isNotEmpty();
        if (! $topicIsValid) {
            throw ValidationException::withMessages([
                'subject_offering_id' => 'Exactly one subject offering or a set of custom topics must be selected.',
            ]);
        }

        $usesOnline = in_array($post->teaching_mode, ['online', 'both'], true);
        $usesCampus = in_array($post->teaching_mode, ['in_person', 'both'], true);

        if (
            ! in_array($post->teaching_mode, ['online', 'in_person', 'both'], true)
            || ($usesOnline && (
                ! in_array($post->meeting_platform, self::ONLINE_PLATFORMS, true)
                || ! is_string($post->meeting_url)
                || ! filter_var($post->meeting_url, FILTER_VALIDATE_URL)
                || ! str_starts_with(strtolower($post->meeting_url), 'https://')
            ))
            || (! $usesOnline && (
                $post->meeting_platform !== null || $post->meeting_url !== null
            ))
        ) {
            throw ValidationException::withMessages([
                'teaching_mode' => 'The post has an invalid online meeting configuration.',
            ]);
        }

        if ($usesCampus) {
            if (
                $post->campusLocation === null
                || ! $post->campusLocation->is_active
            ) {
                throw ValidationException::withMessages([
                    'campus_location_id' => 'An active campus location is required for in-person teaching.',
                ]);
            }
        } elseif ($post->campus_location_id !== null) {
            throw ValidationException::withMessages([
                'campus_location_id' => 'A campus location is only allowed for in-person teaching.',
            ]);
        }

        if (! AvailabilityWindow::hasUsableSlot($post->availabilities)) {
            throw ValidationException::withMessages([
                'availability_slots' => 'At least one valid future availability slot is required to publish.',
            ]);
        }
    }

    private function ensureCapacityNotBelowOccupied(
        MentorPost $post,
        ?int $requestedCapacity
    ): void {
        if ($requestedCapacity === null) {
            return;
        }

        $occupied = $this->matches->occupiedParticipantCount((int) $post->id, true);

        if ($requestedCapacity < $occupied) {
            throw ValidationException::withMessages([
                'max_participants' => 'Capacity cannot be reduced below the number of accepted participants ('.$occupied.').',
            ]);
        }
    }

    public function pauseExpiredPublishedPosts(): int
    {
        return $this->repository->pauseExpiredPublishedPosts(AvailabilityWindow::now());
    }
}
