<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('admin', fn (User $user): bool => $user->is_admin === true);
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(180)->by($request->ip()));
        RateLimiter::for('auth-entry', fn (Request $request) => Limit::perMinute(15)->by($request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($this->emailKey($request)));
        RateLimiter::for('account-mail', fn (Request $request) => Limit::perMinute(3)->by($this->emailKey($request)));
        RateLimiter::for('account-password', fn (Request $request) => Limit::perMinute(5)->by(
            $request->user()?->id ?? $request->ip()
        ));
    }

    private function emailKey(Request $request): string
    {
        $email = $request->input('email');

        return is_string($email) ? hash('sha256', strtolower(trim($email))) : $request->ip();
    }
}
