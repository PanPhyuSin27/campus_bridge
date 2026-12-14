<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Services\Auth\LoginTokenActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

final class SessionActivityController
{
    public function __invoke(Request $request, LoginTokenActivity $loginActivity): Response
    {
        $token = $request->user()->currentAccessToken();

        abort_unless($token instanceof PersonalAccessToken && $loginActivity->recordActivity($token), 401, 'Unauthenticated.');

        return response()->noContent();
    }
}
