<?php

namespace App\Repositories\Eloquent\StudyMaterial;

use App\Models\StudyMaterial;
use App\Repositories\Contracts\StudyMaterial\StudyMaterialRepositoryInterface;

class StudyMaterialRepository implements StudyMaterialRepositoryInterface
{
    public function create(array $attributes): StudyMaterial
    {
        return StudyMaterial::query()->create($attributes);
    }
}
