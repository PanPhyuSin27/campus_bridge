<?php

namespace App\Providers;

use App\Models\AcademicYear;
use App\Policies\Academic\AcademicYearPolicy;
use App\Repositories\Contracts\Academic\AcademicYearRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningRequestRepositoryInterface;
use App\Repositories\Eloquent\Academic\AcademicYearRepository;
use App\Repositories\Eloquent\PeerLearning\PeerLearningRequestRepository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            AcademicYearRepositoryInterface::class,
            AcademicYearRepository::class
        );

        $this->app->bind(
            PeerLearningRequestRepositoryInterface::class,
            PeerLearningRequestRepository::class
        );
    }

    public function boot(): void
    {
        Gate::policy(
            AcademicYear::class,
            AcademicYearPolicy::class
        );
    }
}
