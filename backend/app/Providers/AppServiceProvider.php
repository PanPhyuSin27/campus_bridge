<?php

namespace App\Providers;





use App\Models\StudyMaterial;


//Mentor
use App\Models\MentorProfile;
use App\Models\MentorPost;
use App\Policies\Mentor\MentorProfilePolicy;
use App\Policies\Mentor\MentorPostPolicy;

use App\Repositories\Contracts\Mentor\MentorProfileRepositoryInterface;
use App\Repositories\Contracts\Mentor\MentorPostRepositoryInterface;
use App\Repositories\Contracts\Mentor\MentorDiscoveryRepositoryInterface;
use App\Repositories\Eloquent\Mentor\MentorProfileRepository;
use App\Repositories\Eloquent\Mentor\MentorPostRepository;
use App\Repositories\Eloquent\Mentor\MentorDiscoveryRepository;


//PeerLearning
use App\Models\PeerLearningMatch;
use App\Policies\PeerLearning\PeerLearningMatchPolicy;
use App\Policies\PeerLearning\PeerLearningRequestPolicy;

use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningRequestRepositoryInterface;
use App\Repositories\Contracts\StudyMaterial\StudyMaterialRepositoryInterface;
use App\Repositories\Eloquent\PeerLearning\PeerLearningMatchRepository;
use App\Repositories\Eloquent\PeerLearning\PeerLearningRequestRepository;
use App\Repositories\Contracts\PeerLearning\CustomTopicRepositoryInterface;
use App\Repositories\Eloquent\PeerLearning\CustomTopicRepository;
use App\Repositories\Eloquent\StudyMaterial\StudyMaterialRepository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

// Models
use App\Models\AcademicYear;

use App\Models\YearLevel;
use App\Models\Major;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\PeerLearningRequest;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\StudentAcademicEnrollment;

// Policies
use App\Policies\Academic\AcademicYearPolicy;
use App\Policies\Academic\YearLevelPolicy;
use App\Policies\Academic\MajorPolicy;
use App\Policies\Academic\SemesterPolicy;
use App\Policies\Academic\SubjectPolicy;

use App\Policies\Academic\SubjectOfferingPolicy;
use App\Policies\Academic\StudentAcademicEnrollmentPolicy;

// Repository Interfaces
use App\Repositories\Contracts\Academic\AcademicYearRepositoryInterface;
use App\Repositories\Contracts\Academic\YearLevelRepositoryInterface;

//CampusLocation and MarketPlace
use App\Models\CampusLocation;

use App\Policies\CampusLocationPolicy;
use App\Policies\MarketplaceCategoryPolicy;
use App\Policies\MarketplaceListingPolicy;
use App\Repositories\Contracts\Campus\CampusLocationRepositoryInterface;
use App\Repositories\Contracts\Campus\EloquentCampusLocationRepository;
use App\Repositories\Contracts\Marketplace\EloquentMarketplaceCategoryRepository;
use App\Repositories\Contracts\Marketplace\MarketplaceCategoryRepositoryInterface;
use App\Repositories\Contracts\Marketplace\MarketplaceListingRepositoryInterface;

use App\Repositories\Eloquent\Campus\EloquentCampusLocationRepository as CampusEloquentCampusLocationRepository;
use App\Repositories\Eloquent\Marketplace\EloquentMarketplaceCategoryRepository as MarketplaceEloquentMarketplaceCategoryRepository;
use App\Repositories\Eloquent\Marketplace\EloquentMarketplaceListingRepository;

use App\Policies\StudyMaterial\StudyMaterialPolicy;

use App\Repositories\Contracts\Academic\MajorRepositoryInterface;
use App\Repositories\Contracts\Academic\SemesterRepositoryInterface;
use App\Repositories\Contracts\Academic\SubjectRepositoryInterface;
use App\Repositories\Contracts\Academic\SubjectOfferingRepositoryInterface;
use App\Repositories\Contracts\Academic\StudentAcademicEnrollmentRepositoryInterface;

// Repositories
use App\Repositories\Eloquent\Academic\AcademicYearRepository;
use App\Repositories\Eloquent\Academic\YearLevelRepository;
use App\Repositories\Eloquent\Academic\MajorRepository;
use App\Repositories\Eloquent\Academic\SemesterRepository;
use App\Repositories\Eloquent\Academic\SubjectRepository;
use App\Repositories\Eloquent\Academic\SubjectOfferingRepository;
use App\Repositories\Eloquent\Academic\StudentAcademicEnrollmentRepository;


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
            SubjectOfferingRepositoryInterface::class,
            SubjectOfferingRepository::class
        );

        $this->app->bind(
            StudentAcademicEnrollmentRepositoryInterface::class,
            StudentAcademicEnrollmentRepository::class
        );

        $this->app->bind(
            PeerLearningRequestRepositoryInterface::class,
            PeerLearningRequestRepository::class
        );

        $this->app->bind(
            PeerLearningMatchRepositoryInterface::class,
            PeerLearningMatchRepository::class
        );

        $this->app->bind(
            CustomTopicRepositoryInterface::class,
            CustomTopicRepository::class
        );

        $this->app->bind(
            StudyMaterialRepositoryInterface::class,
            StudyMaterialRepository::class
        );

            $this->app->bind(
            MentorProfileRepositoryInterface::class,
            MentorProfileRepository::class
    );

        $this->app->bind(
            MentorPostRepositoryInterface::class,
            MentorPostRepository::class
        );

        $this->app->bind(
            MentorDiscoveryRepositoryInterface::class,
            MentorDiscoveryRepository::class
        );

            $this->app->bind(
            CampusLocationRepositoryInterface::class,
            CampusEloquentCampusLocationRepository::class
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

            SubjectOffering::class,
            SubjectOfferingPolicy::class
        );

        Gate::policy(
            StudentAcademicEnrollment::class,
            StudentAcademicEnrollmentPolicy::class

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

        Gate::policy(
            PeerLearningRequest::class,
            PeerLearningRequestPolicy::class
        );

        Gate::policy(
            PeerLearningMatch::class,
            PeerLearningMatchPolicy::class
        );

        Gate::policy(
            StudyMaterial::class,
            StudyMaterialPolicy::class

        );

        Gate::policy(
        MentorProfile::class,
        MentorProfilePolicy::class
    );

        Gate::policy(
            MentorPost::class,
            MentorPostPolicy::class
        );
    }
}
