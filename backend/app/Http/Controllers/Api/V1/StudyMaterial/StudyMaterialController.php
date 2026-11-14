<?php

namespace App\Http\Controllers\Api\V1\StudyMaterial;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudyMaterial\StoreStudyMaterialRequest;
use App\Http\Resources\StudyMaterial\StudyMaterialResource;
use App\Services\StudyMaterial\StudyMaterialService;
use Illuminate\Http\JsonResponse;

class StudyMaterialController extends Controller
{
    public function __construct(
        protected StudyMaterialService $service
    ) {}

    public function store(StoreStudyMaterialRequest $request): JsonResponse
    {
        $material = $this->service->upload(
            $request->user(),
            $request->validated()
        );

        return (new StudyMaterialResource($material))
            ->response()
            ->setStatusCode(201);
    }
}
