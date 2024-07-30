<?php

namespace App\Auth;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class RequireActiveStaff
{
    public function handle(Request $request, Closure $next, ?string $role = null): Response
    {
        $staff = $request->user();
        abort_unless($staff?->active && $staff->currentAccessToken() instanceof PersonalAccessToken, 401, 'Unauthenticated.');
        abort_unless($role === null || $staff->role->value === $role, 403, 'Forbidden.');

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
