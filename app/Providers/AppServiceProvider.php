<?php

namespace App\Providers;

use App\Services\Emails;
use App\Services\SmsNotices;
use App\Support\Phone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One for each request: notices wait in it until the answer is ready.
        $this->app->singleton(Emails::class);
        $this->app->singleton(SmsNotices::class);
    }

    public function boot(): void
    {
        $this->app->terminating(fn () => $this->app->make(Emails::class)->flush());
        $this->app->terminating(fn () => $this->app->make(SmsNotices::class)->flush());

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => Password::min(8));

        Gate::define('admin', fn ($user) => $user->isAdmin());
        Gate::define('finance', fn ($user) => $user->handlesFinance());
        Gate::define('see-finance', fn ($user) => $user->seesFinance());
        Gate::define('accounting', fn ($user) => $user->keepsBooks());
        Gate::define('staff', fn ($user) => $user->isStaff());
        Gate::define('see-report', fn ($user) => $user->seesReport());
        foreach (['members', 'testimonies', 'projects', 'report'] as $permission) {
            Gate::define($permission, fn ($user) => $user->may($permission));
        }

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinutes(15, 10)->by('phone:'.Phone::normalize($request->string('phone'))),
            Limit::perMinutes(15, 60)->by('ip:'.$request->ip()),
        ]);
        RateLimiter::for('code', fn (Request $request) => [
            Limit::perMinutes(15, 3)->by('code:'.Phone::normalize($request->string('phone'))),
            Limit::perHour(20)->by('code-ip:'.$request->ip()),
        ]);
        RateLimiter::for('partners', fn (Request $request) => Limit::perHour(20)->by($request->ip()));
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(60)->by($request->ip()));
    }
}
