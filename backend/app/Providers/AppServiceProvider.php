<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;

use App\Models\AcademicYear;
use App\Policies\Academic\AcademicYearPolicy;

use App\Repositories\Contracts\Academic\AcademicYearRepositoryInterface;
use App\Repositories\Eloquent\Academic\AcademicYearRepository;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            AcademicYearRepositoryInterface::class,
            AcademicYearRepository::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(
            AcademicYear::class,
            AcademicYearPolicy::class
        );
    }
}
