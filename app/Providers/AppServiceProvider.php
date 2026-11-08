<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\QueryBuilder\QueryBuilderRequest;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->configureQueryBuilder();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureCommands();
        $this->configureModels();
        $this->configurePasswordDefaults();
        $this->configureRateLimiting();
    }

    /**
     * Block `db:wipe` and `migrate:fresh` / `refresh` / `reset` / `rollback` in production.
     */
    protected function configureCommands(): void
    {
        DB::prohibitDestructiveCommands($this->app->isProduction());
    }

    /**
     * Outside production, throw on lazy loading, on silently discarded attributes and on accessing missing attributes.
     */
    protected function configureModels(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
    }

    /**
     * Set the rule that `Password::defaults()` returns: strict in production, a plain minimum length elsewhere.
     */
    protected function configurePasswordDefaults(): void
    {
        Password::defaults(fn (): Password => $this->app->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : Password::min(2));
    }

    /**
     * Configure the named rate limiters used by the API routes.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(Str::transliterate(Str::lower($request->string('email')).'|'.$request->ip())));

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perMinute(5)
            ->by($request->ip()));

        /**
         * Endpoints that check the current password would otherwise let a stolen token guess it at the API rate.
         * They share one bucket per user, as strict as login.
         */
        RateLimiter::for('current-password', fn (Request $request): Limit => Limit::perMinute(5)
            ->by($request->user()?->id ?: $request->ip()));
    }

    /**
     * Hide the `fields` parameter from Spatie Query Builder. JsonApiResource applies sparse fieldsets when it serializes,
     * while Spatie would turn `fields` into a `select` and reject it with a 400 next to an `include`.
     */
    protected function configureQueryBuilder(): void
    {
        $this->app->bind(QueryBuilderRequest::class, function (Application $app): QueryBuilderRequest {
            $request = QueryBuilderRequest::fromRequest($app->make('request'));

            $request->query->remove(config('query-builder.parameters.fields', 'fields'));

            return $request;
        });
    }
}
