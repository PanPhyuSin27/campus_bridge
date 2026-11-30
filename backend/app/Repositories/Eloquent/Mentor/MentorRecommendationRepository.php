<?php

namespace App\Repositories\Eloquent\Mentor;

use App\Models\MentorPost;
use App\Repositories\Contracts\Mentor\MentorRecommendationRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

class MentorRecommendationRepository implements MentorRecommendationRepositoryInterface
{
    public function candidatePosts(CarbonImmutable $now): Collection
    {
        $query = MentorPost::query();

        MentorPostQuery::eligiblePost($query, $now);

        return $query
            ->with([
                'mentorProfile.user:id,name,role,status',
                'subjectOffering.subject',
                'customTopic',
                'customTopics',
                'campusLocation',
                'availabilities' => fn ($availabilityQuery) => $availabilityQuery
                    ->orderBy('start_date')
                    ->orderBy('start_time')
                    ->orderBy('id'),
            ])
            ->orderBy('mentor_profile_id')
            ->orderBy('id')
            ->get();
    }
}
