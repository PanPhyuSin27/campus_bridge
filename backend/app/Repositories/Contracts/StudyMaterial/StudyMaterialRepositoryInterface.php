<?php

namespace App\Repositories\Contracts\StudyMaterial;

use App\Models\StudyMaterial;

interface StudyMaterialRepositoryInterface
{
    public function create(array $attributes): StudyMaterial;
}
