<?php

namespace App\Repositories\Contracts\Mentor;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

interface MentorRecommendationRepositoryInterface
{
    /**
     * Return every published post with a usable future slot and an active
     * mentor. Topic, mode and learner-specific rules are applied by the
     * strategy so the manual and recommendation rules stay identical.
     *
     * @return Collection<int, \App\Models\MentorPost>
     */
    public function candidatePosts(CarbonImmutable $now): Collection;
}
