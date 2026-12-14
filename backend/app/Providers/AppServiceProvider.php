<?php

namespace App\Providers;

// Models
use App\Models\AcademicYear;
use App\Models\CampusLocation;
use App\Models\CustomTopic;
use App\Models\Major;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\MentoringBooking;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Models\Semester;
use App\Models\StudentAcademicEnrollment;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\YearLevel;
// Policies
use App\Policies\Academic\AcademicYearPolicy;
use App\Policies\Academic\MajorPolicy;
use App\Policies\Academic\SemesterPolicy;
use App\Policies\Academic\StudentAcademicEnrollmentPolicy;
use App\Policies\Academic\SubjectOfferingPolicy;
use App\Policies\Academic\SubjectPolicy;
use App\Policies\Academic\YearLevelPolicy;
use App\Policies\CampusLocationPolicy;
use App\Policies\MarketplaceCategoryPolicy;
use App\Policies\MarketplaceListingPolicy;
use App\Policies\Mentor\MentorPostPolicy;
use App\Policies\Mentor\MentorProfilePolicy;
use App\Policies\PeerLearning\CustomTopicPolicy;
use App\Policies\PeerLearning\MentoringBookingPolicy;
use App\Policies\PeerLearning\PeerLearningMatchPolicy;
use App\Policies\PeerLearning\PeerLearningRequestPolicy;
use App\Policies\StudyMaterial\StudyMaterialPolicy;
// Repository Interfaces
use App\Repositories\Contracts\Academic\AcademicYearRepositoryInterface;
use App\Repositories\Contracts\Academic\MajorRepositoryInterface;
use App\Repositories\Contracts\Academic\SemesterRepositoryInterface;
use App\Repositories\Contracts\Academic\StudentAcademicEnrollmentRepositoryInterface;
use App\Repositories\Contracts\Academic\SubjectOfferingRepositoryInterface;
use App\Repositories\Contracts\Academic\SubjectRepositoryInterface;
use App\Repositories\Contracts\Academic\YearLevelRepositoryInterface;
use App\Repositories\Contracts\Campus\CampusLocationRepositoryInterface;
use App\Repositories\Contracts\Marketplace\ListingRequestRepositoryInterface;
use App\Repositories\Contracts\Marketplace\MarketplaceCategoryRepositoryInterface;
use App\Repositories\Contracts\Marketplace\MarketplaceListingRepositoryInterface;
use App\Repositories\Contracts\Mentor\MentorDiscoveryRepositoryInterface;
use App\Repositories\Contracts\Mentor\MentorPostRepositoryInterface;
use App\Repositories\Contracts\Mentor\MentorProfileRepositoryInterface;
use App\Repositories\Contracts\Mentor\MentorRecommendationRepositoryInterface;
use App\Repositories\Contracts\Notification\NotificationRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\CustomTopicRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\MentoringBookingRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningRequestRepositoryInterface;
use App\Repositories\Contracts\StudyMaterial\StudyMaterialRepositoryInterface;
use App\Repositories\Eloquent\Academic\AcademicYearRepository;
// Eloquent Repositories
use App\Repositories\Eloquent\Academic\MajorRepository;
use App\Repositories\Eloquent\Academic\SemesterRepository;
use App\Repositories\Eloquent\Academic\StudentAcademicEnrollmentRepository;
use App\Repositories\Eloquent\Academic\SubjectOfferingRepository;
use App\Repositories\Eloquent\Academic\SubjectRepository;
use App\Repositories\Eloquent\Academic\YearLevelRepository;
use App\Repositories\Eloquent\Campus\CampusLocationRepository;
use App\Repositories\Eloquent\Marketplace\ListingRequestRepository;
use App\Repositories\Eloquent\Marketplace\MarketplaceCategoryRepository;
use App\Repositories\Eloquent\Marketplace\MarketplaceListingRepository;
use App\Repositories\Eloquent\Mentor\MentorDiscoveryRepository;
use App\Repositories\Eloquent\Mentor\MentorPostRepository;
use App\Repositories\Eloquent\Mentor\MentorProfileRepository;
use App\Repositories\Eloquent\Mentor\MentorRecommendationRepository;
use App\Repositories\Eloquent\Notification\NotificationRepository;
use App\Repositories\Eloquent\PeerLearning\CustomTopicRepository;
use App\Repositories\Eloquent\PeerLearning\MentoringBookingRepository;
use App\Repositories\Eloquent\PeerLearning\PeerLearningMatchRepository;
use App\Repositories\Eloquent\PeerLearning\PeerLearningRequestRepository;
use App\Repositories\Eloquent\StudyMaterial\StudyMaterialRepository;
use App\Services\Auth\LoginTokenActivity;
use App\Services\Matching\Strategies\MarketplaceMatchingStrategy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register application services.
     */
    public function register(): void
    {
        // Academic Repositories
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

        // Marketplace Repositories
        $this->app->bind(
            MarketplaceListingRepositoryInterface::class,
            MarketplaceListingRepository::class
        );

        $this->app->bind(
            MarketplaceCategoryRepositoryInterface::class,
            MarketplaceCategoryRepository::class
        );

        $this->app->bind(
            ListingRequestRepositoryInterface::class,
            ListingRequestRepository::class
        );

        // Campus Location Repository
        $this->app->bind(
            CampusLocationRepositoryInterface::class,
            CampusLocationRepository::class
        );

        // Peer Learning Repositories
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

        // Study Material Repository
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
            MentoringBookingRepositoryInterface::class,
            MentoringBookingRepository::class
        );

        $this->app->bind(
            MentorDiscoveryRepositoryInterface::class,
            MentorDiscoveryRepository::class
        );

        $this->app->bind(
            MentorRecommendationRepositoryInterface::class,
            MentorRecommendationRepository::class
        );

        $this->app->singleton(MarketplaceMatchingStrategy::class);

        // Notification Repository
        $this->app->bind(
            NotificationRepositoryInterface::class,
            NotificationRepository::class
        );
    }

    /**
     * Register application policies.
     */
    public function boot(LoginTokenActivity $loginActivity): void
    {
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $token, bool $valid): bool => $valid && $loginActivity->allowsAuthentication($token)
        );

        // Academic Policies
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

        // Marketplace Policies
        Gate::policy(
            MarketplaceCategory::class,
            MarketplaceCategoryPolicy::class
        );

        Gate::policy(
            MarketplaceListing::class,
            MarketplaceListingPolicy::class
        );

        // Campus Location Policy
        Gate::policy(
            CampusLocation::class,
            CampusLocationPolicy::class
        );

        // Peer Learning Policies
        Gate::policy(
            CustomTopic::class,
            CustomTopicPolicy::class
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
            MentoringBooking::class,
            MentoringBookingPolicy::class
        );

        // Study Material Policy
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
