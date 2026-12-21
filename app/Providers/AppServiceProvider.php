<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->configureDefaults();
        Gate::define(
            'moderator',
            static fn (?User $user): bool => $user?->role === UserRole::Moderator,
        );
        Gate::define(
            'admin',
            static fn (?User $user): bool => $user?->role === UserRole::Admin,
        );
        RateLimiter::for('message-send', fn (Request $request) => Limit::perMinute(20)->by(
            $request->user()?->getAuthIdentifier() ?? $request->ip(),
        ));
        RateLimiter::for('typing-update', fn (Request $request) => Limit::perMinute(30)->by(
            $request->user()?->getAuthIdentifier() ?? $request->ip(),
        ));
        RateLimiter::for('message-reaction', fn (Request $request) => Limit::perMinute(60)->by(
            $request->user()?->getAuthIdentifier() ?? $request->ip(),
        ));
        RateLimiter::for('notifications', fn (Request $request) => Limit::perMinute(60)->by(
            $request->user()?->getAuthIdentifier() ?? $request->ip(),
        ));
        RateLimiter::for('moderation-reports', fn (Request $request) => Limit::perMinute(60)->by(
            $request->user()?->getAuthIdentifier() ?? $request->ip(),
        ));
        RateLimiter::for('profile-photo-uploads', fn (Request $request) => Limit::perMinute(10)->by(
            $request->user()?->getAuthIdentifier() ?? $request->ip(),
        ));
        RateLimiter::for('identity-verification-uploads', fn (Request $request) => Limit::perMinute(5)->by(
            $request->user()?->getAuthIdentifier() ?? $request->ip(),
        ));
        RateLimiter::for('profile-photo-access', fn (Request $request) => Limit::perMinute(15)->by(
            $request->user()?->getAuthIdentifier() ?? $request->ip(),
        ));
        RateLimiter::for('profile-photo-view', fn (Request $request) => Limit::perMinute(60)->by(
            $request->user()?->getAuthIdentifier() ?? $request->ip(),
        ));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
