<?php

namespace App\Services\AI\Tools;

use App\Models\MentorPost;
use App\Repositories\Eloquent\Mentor\MentorPostQuery;
use App\Services\Mentor\AvailabilityWindow;
use Illuminate\Database\Eloquent\Builder;

class MentorSearchTool
{
    /**
     * Search eligible published mentor posts by keyword.
     *
     * Supported search fields:
     * - Mentor name
     * - Post title
     * - Description
     * - Subject name and code
     * - Custom topic
     * - Additional topics
     */
    public function searchByKeyword(string $keyword): array
    {
        $keyword = trim($keyword);

        if ($keyword === '') {
            return [];
        }

        $search = '%' . $keyword . '%';

        $now = AvailabilityWindow::now();

        $query = MentorPost::query();

        // Preserve existing mentor eligibility and availability rules.
        MentorPostQuery::eligiblePost($query, $now);

        $posts = $query
            ->where(function (Builder $searchQuery) use ($search): void {

                // Search post title.
                $searchQuery->where('title', 'like', $search)

                    // Search post description.
                    ->orWhere('description', 'like', $search)

                    // Search mentor name.
                    ->orWhereHas(
                        'mentorProfile.user',
                        function (Builder $userQuery) use ($search): void {
                            $userQuery->where('name', 'like', $search);
                        }
                    )

                    // Search subject name and subject code.
                    ->orWhereHas(
                        'subjectOffering.subject',
                        function (Builder $subjectQuery) use ($search): void {
                            $subjectQuery->where(function (Builder $q) use ($search): void {
                                $q->where('subject_name', 'like', $search)
                                    ->orWhere('subject_code', 'like', $search);
                            });
                        }
                    )

                    // Search main custom topic.
                    ->orWhereHas(
                        'customTopic',
                        function (Builder $topicQuery) use ($search): void {
                            $topicQuery->where('title', 'like', $search);
                        }
                    )

                    // Search additional custom topics.
                    ->orWhereHas(
                        'customTopics',
                        function (Builder $topicQuery) use ($search): void {
                            $topicQuery->where('title', 'like', $search);
                        }
                    );
            })
            ->with([
                'mentorProfile.user:id,name',
                'subjectOffering.subject',
                'customTopic',
                'customTopics',
                'campusLocation',
                'availabilities',
            ])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return $posts->map(function (MentorPost $post): array {
            return [
                'mentor_name' => $post->mentorProfile?->user?->name,

                'mentor_profile_id' => $post->mentor_profile_id,

                'post_id' => $post->id,

                'title' => $post->title,

                'description' => $post->description,

                'subject' => $post->subjectOffering?->subject?->subject_name,

                'subject_code' => $post->subjectOffering?->subject?->subject_code,

                'custom_topic' => $post->customTopic?->title,

                'additional_topics' => $post->customTopics
                    ->pluck('title')
                    ->values()
                    ->all(),

                'teaching_mode' => $post->teaching_mode,

                'meeting_platform' => $post->meeting_platform,

                'campus_location' => $post->campusLocation?->name,

                'status' => $post->status,

                'max_participants' => $post->max_participants,

                'availability' => $post->availabilities
                    ->map(fn($availability) => [
                        'start_date' => $availability->start_date,
                        'end_date' => $availability->end_date,
                        'start_time' => $availability->start_time,
                        'end_time' => $availability->end_time,
                    ])
                    ->values()
                    ->all(),
            ];
        })->values()->all();
    }
}
