<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\StoreAcademicYearRequest;
use App\Http\Requests\Academic\UpdateAcademicYearRequest;
use App\Http\Resources\Academic\AcademicYearResource;
use App\Models\AcademicYear;
use App\Services\Academic\AcademicYearService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as RoutingController;

class AcademicYearController extends RoutingController
{
    use AuthorizesRequests;
    public function __construct(
        protected AcademicYearService $service
    ) {}

    /**
     * Display all academic years.
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $this->authorize('viewAny', AcademicYear::class);

        $perPage = $validated['per_page'] ?? 10;

        unset($validated['per_page']);

        $academicYears = $this->service->getAll(
            $validated,
            $perPage
        );

        return AcademicYearResource::collection($academicYears);
    }

    /**
     * Store a new academic year.
     */
    public function store(StoreAcademicYearRequest $request): JsonResponse
    {
        $this->authorize('create', AcademicYear::class);

        $academicYear = $this->service->create(
            $request->validated()
        );

        return (new AcademicYearResource($academicYear))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display one academic year.
     */
    public function show(int $academicYear): AcademicYearResource
    {
        $record = $this->service->getById($academicYear);

        $this->authorize('view', $record);

        return new AcademicYearResource($record);
    }

    /**
     * Update an academic year.
     */
    public function update(
        UpdateAcademicYearRequest $request,
        int $academicYear
    ): AcademicYearResource {

        $record = $this->service->getById($academicYear);

        $this->authorize('update', $record);

        $updated = $this->service->update(
            $academicYear,
            $request->validated()
        );

        return new AcademicYearResource($updated);
    }

    /**
     * Delete an academic year.
     */
    public function destroy(int $academicYear): JsonResponse
    {
        $record = $this->service->getById($academicYear);

        $this->authorize('delete', $record);

        $this->service->delete($academicYear);

        return response()->json([
            'message' => 'Academic year deleted successfully.',
        ]);
    }
}
