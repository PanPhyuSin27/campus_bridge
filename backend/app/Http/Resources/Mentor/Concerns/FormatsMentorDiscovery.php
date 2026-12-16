<?php

namespace App\Http\Resources\Mentor\Concerns;

use App\Models\Availability;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Services\Mentor\AvailabilityWindow;
use Carbon\CarbonImmutable;

trait FormatsMentorDiscovery
{
    protected function mentorSummaryPayload(MentorProfile $profile): array
    {
        $posts = $profile->relationLoaded('mentorPosts')
            ? $profile->mentorPosts
            : collect();

        $now = CarbonImmutable::now('Asia/Yangon');
        $slots = [];

        foreach ($posts as $post) {
            foreach ($this->availabilitySlotsForPost($post, $now) as $slot) {
                if ($slot['is_upcoming']) {
                    $slots[] = $slot;
                }
            }
        }

        return [
            'id' => (int) $profile->id,
            'name' => $profile->user?->name,
            'avatar_url' => $profile->user?->studentProfile?->avatar_url,
            'introduction' => $profile->introduction,
            'experience' => $profile->experience,
            'academic_summary' => $this->academicSummary($profile),
            'published_posts_count' => (int) (
                $profile->published_posts_count ?? $posts->count()
            ),
            'topics' => $this->aggregateTopics($posts),
            'teaching_modes' => $this->aggregateTeachingModes($posts),
            'next_available_at' => $this->nextAvailableAt($slots),
            'has_upcoming_availability' => $slots !== [],
        ];
    }

    protected function mentorIdentityPayload(MentorProfile $profile): array
    {
        return [
            'id' => (int) $profile->id,
            'user_id' => (int) $profile->user_id,
            'name' => $profile->user?->name,
            'avatar_url' => $profile->user?->studentProfile?->avatar_url,
            'introduction' => $profile->introduction,
            'experience' => $profile->experience,
            'academic_summary' => $this->academicSummary($profile),
        ];
    }

    protected function topicsForPost(MentorPost $post): array
    {
        $topics = [];

        if ($post->subject_offering_id !== null) {
            $subject = $post->relationLoaded('subjectOffering')
                ? $post->subjectOffering?->subject
                : null;

            $topics[] = [
                'type' => 'official',
                'id' => (int) $post->subject_offering_id,
                'title' => $subject?->subject_name
                    ?? "Official subject #{$post->subject_offering_id}",
                'subtitle' => $subject?->subject_code,
            ];
        }

        if ($post->relationLoaded('customTopics')) {
            foreach ($post->customTopics as $topic) {
                $topics[] = [
                    'type' => 'custom',
                    'id' => (int) $topic->id,
                    'title' => $topic->title,
                    'subtitle' => $topic->subtitle,
                ];
            }
        }

        if (
            $topics === []
            && $post->relationLoaded('customTopic')
            && $post->customTopic !== null
        ) {
            $topics[] = [
                'type' => 'custom',
                'id' => (int) $post->customTopic->id,
                'title' => $post->customTopic->title,
                'subtitle' => $post->customTopic->subtitle,
            ];
        }

        return $this->uniqueTopics($topics);
    }

    protected function availabilitySlotsForPost(
        MentorPost $post,
        ?CarbonImmutable $now = null
    ): array {
        $now ??= CarbonImmutable::now('Asia/Yangon');

        if (! $post->relationLoaded('availabilities')) {
            return [];
        }

        return $post->availabilities
            ->sortBy(fn (Availability $slot): string => implode(' ', [
                (string) $slot->start_date,
                (string) $slot->start_time,
                (string) $slot->id,
            ]))
            ->map(fn (Availability $slot): array => [
                'start_date' => $slot->start_date
                    ? substr((string) $slot->start_date, 0, 10)
                    : null,
                'end_date' => $slot->end_date
                    ? substr((string) $slot->end_date, 0, 10)
                    : null,
                'start_time' => $slot->start_time
                    ? substr((string) $slot->start_time, 0, 5)
                    : null,
                'end_time' => $slot->end_time
                    ? substr((string) $slot->end_time, 0, 5)
                    : null,
                'is_upcoming' => $this->slotIsUpcoming($slot, $now),
            ])
            ->values()
            ->all();
    }

    protected function aggregateTopics(iterable $posts): array
    {
        $topics = [];

        foreach ($posts as $post) {
            foreach ($this->topicsForPost($post) as $topic) {
                $topics[] = $topic;
            }
        }

        return $this->uniqueTopics($topics);
    }

    protected function aggregateTeachingModes(iterable $posts): array
    {
        $modes = [];
        $order = ['online' => 0, 'in_person' => 1, 'both' => 2];

        foreach ($posts as $post) {
            if (is_string($post->teaching_mode) && $post->teaching_mode !== '') {
                $modes[$post->teaching_mode] = true;
            }
        }

        $modes = array_keys($modes);
        usort(
            $modes,
            fn (string $left, string $right): int => ($order[$left] ?? 99)
                <=> ($order[$right] ?? 99)
        );

        return $modes;
    }

    protected function nextAvailableAt(array $upcomingSlots): ?array
    {
        if ($upcomingSlots === []) {
            return null;
        }

        $today = CarbonImmutable::now('Asia/Yangon')->toDateString();
        $sorted = $upcomingSlots;
        usort($sorted, function (array $left, array $right) use ($today): int {
            $leftDate = max((string) $left['start_date'], $today);
            $rightDate = max((string) $right['start_date'], $today);

            return [$leftDate, (string) $left['start_time']]
                <=> [$rightDate, (string) $right['start_time']];
        });

        $first = $sorted[0];

        return [
            'start_date' => max((string) $first['start_date'], $today),
            'end_date' => $first['end_date'],
            'start_time' => $first['start_time'],
            'end_time' => $first['end_time'],
        ];
    }

    private function academicSummary(MentorProfile $profile): ?array
    {
        $user = $profile->user;

        if ($user === null || ! $user->relationLoaded('academicEnrollments')) {
            return null;
        }

        $enrollment = $user->academicEnrollments->firstWhere('status', 'active')
            ?? $user->academicEnrollments->first();

        if ($enrollment === null) {
            return null;
        }

        return [
            'academic_year' => $enrollment->academicYear?->name,
            'year_level' => $enrollment->yearLevel?->name,
            'major' => $enrollment->major?->name,
            'semester' => $enrollment->semester?->name,
        ];
    }

    private function uniqueTopics(array $topics): array
    {
        $unique = [];

        foreach ($topics as $topic) {
            $key = $topic['type'].':'.$topic['id'];
            $unique[$key] ??= $topic;
        }

        $unique = array_values($unique);
        $order = ['official' => 0, 'custom' => 1];

        usort($unique, function (array $left, array $right) use ($order): int {
            return [
                $order[$left['type']] ?? 99,
                strtolower((string) $left['title']),
                (int) $left['id'],
            ] <=> [
                $order[$right['type']] ?? 99,
                strtolower((string) $right['title']),
                (int) $right['id'],
            ];
        });

        return $unique;
    }

    protected function slotIsUpcoming(
        Availability $slot,
        CarbonImmutable $now
    ): bool {
        return AvailabilityWindow::isUsable($slot, $now);
    }
}
