<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Support\Telemetry\Telemetry;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
        $this->app->singleton(Telemetry::class, fn (): Telemetry => new Telemetry(config('webhooks.telemetry', [])));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (): bool => app(TenantContext::class)->can($permission));
        }

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(
                Str::lower($request->string('email')->toString()).'|'.$request->ip(),
            );
        });

        RateLimiter::for('webhooks', function (Request $request) {
            $source = $request->route('source');
            $sourceKey = is_object($source) ? (string) $source->getKey() : (string) $source;

            return Limit::perMinute(120)->by($sourceKey.'|'.$request->ip());
        });
    }
}
