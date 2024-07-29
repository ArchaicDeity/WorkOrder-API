<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('staff-login', static function (Request $request): array {
            $email = $request->input('email');
            $principal = is_string($email) ? strtolower(trim(substr($email, 0, 254))) : '';

            return [
                Limit::perMinute(25)->by('address:'.$request->ip()),
                Limit::perMinute(5)->by('account:'.hash('sha256', $principal.'|'.$request->ip())),
            ];
        });
    }
}
