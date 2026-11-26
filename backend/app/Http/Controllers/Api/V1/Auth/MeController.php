<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Resources\Auth\AuthUserResource;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;




class MeController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request) : AuthUserResource
    {
        $user = $request->user();
        $user->loadMissing([
            'studentProfile',
            'academicEnrollments' => fn ($query) => $query
                ->where('status', 'active')
                ->with([
                    'academicYear:id,name',
                    'yearLevel:id,name',
                    'semester:id,name',
                    'major:id,name',
                ])
                ->orderByDesc('academic_year_id')
                ->orderByDesc('semester_id'),
        ]);

        return new AuthUserResource($user);
    }
}
