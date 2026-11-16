<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
<<<<<<< HEAD
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user();

        // Authentication required
        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        // Block suspended and inactive accounts
        if ($user->status !== 'active') {
=======
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->status !== 'active') {
>>>>>>> develop
            return response()->json([
                'message' => 'Your account is not active.',
            ], 403);
        }

        return $next($request);
    }
}
