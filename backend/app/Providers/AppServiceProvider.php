<?php

namespace App\Providers;

use App\Models\AcademicYear;
use App\Models\CampusLocation;
use App\Policies\Academic\AcademicYearPolicy;
use App\Repositories\Contracts\Academic\AcademicYearRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningRequestRepositoryInterface;
use App\Repositories\Eloquent\Academic\AcademicYearRepository;
use App\Repositories\Eloquent\PeerLearning\PeerLearningRequestRepository;
use App\Repositories\Contracts\PeerLearning\CustomTopicRepositoryInterface;
use App\Repositories\Eloquent\PeerLearning\CustomTopicRepository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

use App\Models\YearLevel;
use App\Policies\Academic\YearLevelPolicy;

use App\Repositories\Contracts\Academic\YearLevelRepositoryInterface;
use App\Repositories\Eloquent\Academic\YearLevelRepository;

use App\Models\Major;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\Semester;
use App\Models\Subject;
use App\Policies\Academic\MajorPolicy;
use App\Policies\Academic\SemesterPolicy;
use App\Policies\Academic\SubjectPolicy;
use App\Policies\CampusLocationPolicy;
use App\Policies\MarketplaceCategoryPolicy;
use App\Policies\MarketplaceListingPolicy;
use App\Repositories\Contracts\Academic\MajorRepositoryInterface;
use App\Repositories\Contracts\Academic\SemesterRepositoryInterface;
use App\Repositories\Contracts\Academic\SubjectRepositoryInterface;
use App\Repositories\Contracts\Campus\CampusLocationRepositoryInterface;
use App\Repositories\Contracts\Campus\EloquentCampusLocationRepository;
use App\Repositories\Contracts\Marketplace\EloquentMarketplaceCategoryRepository;
use App\Repositories\Contracts\Marketplace\MarketplaceCategoryRepositoryInterface;
use App\Repositories\Contracts\Marketplace\MarketplaceListingRepositoryInterface;
use App\Repositories\Eloquent\Academic\MajorRepository;
use App\Repositories\Eloquent\Academic\SemesterRepository;
use App\Repositories\Eloquent\Academic\SubjectRepository;
use App\Repositories\Eloquent\Campus\EloquentCampusLocationRepository as CampusEloquentCampusLocationRepository;
use App\Repositories\Eloquent\Marketplace\EloquentMarketplaceCategoryRepository as MarketplaceEloquentMarketplaceCategoryRepository;
use App\Repositories\Eloquent\Marketplace\EloquentMarketplaceListingRepository;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            AcademicYearRepositoryInterface::class,
            AcademicYearRepository::class
        );

        $this->app->bind(
            YearLevelRepositoryInterface::class,
            YearLevelRepository::class
        );

        $this->app->bind(
            MajorRepositoryInterface::class,
            MajorRepository::class
        );

        $this->app->bind(
            SemesterRepositoryInterface::class,
            SemesterRepository::class
        );

        $this->app->bind(
            SubjectRepositoryInterface::class,
            SubjectRepository::class
        );
        $this->app->bind(
            CampusLocationRepositoryInterface::class,
            CampusEloquentCampusLocationRepository::class
        );
        $this->app->bind(
            MarketplaceCategoryRepositoryInterface::class,
            MarketplaceEloquentMarketplaceCategoryRepository::class
        );
        $this->app->bind(
            MarketplaceListingRepositoryInterface::class,
            EloquentMarketplaceListingRepository::class
        );
    }

    public function boot(): void
    {
        Gate::policy(
            AcademicYear::class,
            AcademicYearPolicy::class
        );

        Gate::policy(
            YearLevel::class,
            YearLevelPolicy::class
        );

        Gate::policy(
            Major::class,
            MajorPolicy::class
        );

        Gate::policy(
            Semester::class,
            SemesterPolicy::class
        );

        Gate::policy(
            Subject::class,
            SubjectPolicy::class
        );
        Gate::policy(
            CampusLocation::class,
            CampusLocationPolicy::class
        );
        Gate::policy(
            MarketplaceCategory::class,
            MarketplaceCategoryPolicy::class
        );
        Gate::policy(
            MarketplaceListing::class,
            MarketplaceListingPolicy::class
        );
    }
}
