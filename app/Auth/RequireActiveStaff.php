<?php

namespace App\Auth;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class RequireActiveStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user();
        abort_unless($staff?->active && $staff->currentAccessToken() instanceof PersonalAccessToken, 401, 'Unauthenticated.');

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
