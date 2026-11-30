<?php

namespace App\Repositories\Eloquent\Mentor;

use App\Services\Mentor\AvailabilityWindow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Shared read-only query scopes for mentor eligibility. Both mentor discovery
 * and automatic recommendations use these so the public catalogue and the
 * matching candidates cannot drift apart.
 */
final class MentorPostQuery
{
    public static function eligibleMentor(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereHas('user', function (Builder $userQuery): void {
                $userQuery
                    ->where('role', 'student')
                    ->where('status', 'active');
            });
    }

    public static function publishedPost(
        Builder $query,
        CarbonImmutable $now
    ): Builder {
        return $query
            ->where('status', 'published')
            ->whereHas(
                'availabilities',
                fn (Builder $availabilityQuery) => AvailabilityWindow::constrainUsable(
                    $availabilityQuery,
                    $now
                )
            );
    }

    public static function eligiblePost(
        Builder $query,
        CarbonImmutable $now
    ): Builder {
        self::publishedPost($query, $now);

        return $query->whereHas(
            'mentorProfile',
            fn (Builder $profileQuery) => self::eligibleMentor($profileQuery)
        );
    }
}
