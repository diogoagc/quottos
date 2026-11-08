<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
        $this->configureApiDocs();
        $this->configureCommands();
        $this->configureModels();
        $this->configurePasswordDefaults();
        $this->configurePasswordResetMail();
        $this->configureRateLimiting();
    }

    /**
     * Let anyone, guests included, read the API docs at `/docs/api` in every environment, so the landing page can link
     * to them. They only describe endpoints the API already exposes. Locally, Scramble lets everyone in without the gate.
     */
    protected function configureApiDocs(): void
    {
        Gate::define('viewApiDocs', fn (?User $user): bool => true);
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

        /**
         * Requesting and using a password reset token share one bucket per IP, like register, so a new email doesn't
         * start a new bucket. The password broker already sends at most one token per email a minute.
         */
        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(5)
            ->by($request->ip()));
    }

    /**
     * There is no page to reset the password on, so the reset mail carries the token and the endpoint to send it to,
     * instead of a link to the `password.reset` route the framework expects.
     */
    protected function configurePasswordResetMail(): void
    {
        ResetPassword::toMailUsing(fn (User $user, string $token): MailMessage => (new MailMessage)
            ->subject('Reset your password')
            ->line('You are receiving this email because we received a password reset request for your account.')
            ->line('Your password reset token is:')
            ->line($token)
            ->line('Send it with your email, a new password and its confirmation to POST '.route('auth.password.reset').'.')
            ->line('This password reset token will expire in '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').' minutes.')
            ->line('If you did not request a password reset, no further action is required.'));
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
