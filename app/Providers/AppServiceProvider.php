<?php

namespace App\Providers;

use App\Models\User;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\Header;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Path;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        $this->configureHealthCheck();
        $this->configureJsonApiResources();
        $this->configureModels();
        $this->configurePasswordDefaults();
        $this->configurePasswordResetMail();
        $this->configureEmailVerificationMail();
        $this->configureRateLimiting();
        $this->configureUrls();
    }

    /**
     * Let anyone, guests included, read the API docs at `/docs/api` in every environment, so the root (`/`) can link to
     * them. They only describe endpoints the API already exposes. Locally, Scramble lets everyone in without the gate.
     *
     * Scramble assumes Laravel's error format and doesn't know about rate limits or Spatie Query Builder, so the
     * generated document is adjusted to what the API really answers.
     */
    protected function configureApiDocs(): void
    {
        Gate::define('viewApiDocs', fn (?User $user): bool => true);

        Scramble::configure()
            ->withOperationTransformers($this->documentOperation(...))
            ->withDocumentTransformers($this->documentJsonApiErrors(...));
    }

    /**
     * Add the responses Scramble can't infer to an operation, and move the fields of a DELETE into its body.
     *
     * - Every API route is rate limited, so every operation can answer 429.
     * - A list that takes `filter[…]` or `sort` answers 400 for a name its Query Builder doesn't allow, and so does
     *   the random quote, which allows no filter at all.
     * - A route behind `verified` answers 403 while the user's email address isn't verified. Scramble only knows the
     *   403 of a policy, so the two are documented as one response.
     * - Scramble documents the fields of a DELETE as query parameters, but `DELETE /auth/user` reads the password from
     *   the JSON body, which keeps it out of URLs and logs.
     */
    protected function documentOperation(Operation $operation, RouteInfo $routeInfo): void
    {
        if (in_array($routeInfo->route->getName(), ['auth.login', 'auth.register'], true)) {
            foreach ($operation->responses ?? [] as $response) {
                if (! $response instanceof Response || ! in_array((int) $response->code, [200, 201], true)) {
                    continue;
                }

                foreach (array_keys($response->content) as $mediaType) {
                    $schema = $response->getContent($mediaType);

                    if ($schema instanceof Schema && $schema->type instanceof ObjectType) {
                        $schema->type->addProperty('meta', (new ObjectType)
                            ->addProperty('token', new StringType)
                            ->addProperty('token_type', (new StringType)->enum(['Bearer']))
                            ->setRequired(['token', 'token_type']))
                            ->addRequired(['meta']);
                    }
                }
            }
        }

        if (in_array('verified', $routeInfo->route->gatherMiddleware(), true)) {
            $isForbidden = fn (mixed $response): bool => match (true) {
                $response instanceof Response => (int) $response->code === 403,
                $response instanceof Reference => rescue(fn (): bool => (int) $response->resolve()->code === 403, false, report: false),
                default => false,
            };

            $mayBeUnauthorized = collect($operation->responses)->contains($isForbidden);

            $operation->responses = collect($operation->responses)->reject($isForbidden)->values()->all();

            $operation->addResponse(Response::make(403)->setDescription($mayBeUnauthorized
                ? 'You may not do this, or your email address is not verified yet.'
                : 'Your email address is not verified yet.'));
        }

        $queryParameters = collect($operation->parameters)
            ->filter(fn (mixed $parameter): bool => $parameter instanceof Parameter && $parameter->in === 'query');

        $checksQueryBuilderNames = $routeInfo->route->getName() === 'quotes.random'
            || $queryParameters->contains(fn (Parameter $parameter): bool => $parameter->name === 'sort' || Str::startsWith($parameter->name, 'filter['));

        if ($checksQueryBuilderNames) {
            $operation->addResponse(Response::make(400)
                ->setDescription('The query asks for a filter, sort or include that isn\'t allowed.'));
        }

        $operation->addResponse(Response::make(429)
            ->setDescription('Too many requests.')
            ->addHeader('Retry-After', new Header(
                description: 'The number of seconds to wait before trying again.',
                schema: Schema::fromType(new IntegerType),
            )));

        if ($operation->method === 'delete' && $queryParameters->isNotEmpty()) {
            $operation->parameters = collect($operation->parameters)
                ->reject(fn (mixed $parameter): bool => $parameter instanceof Parameter && $parameter->in === 'query')
                ->values()
                ->all();

            $operation->addRequestBodyObject(RequestBodyObject::make()
                ->setContent('application/json', Schema::createFromParameters($queryParameters->values()->all())));
        }
    }

    /**
     * Describe every error response with the JSON:API error objects that `bootstrap/app.php` renders, instead of the
     * `{message, errors}` format Scramble assumes.
     */
    protected function documentJsonApiErrors(OpenApi $openApi): void
    {
        $errorObject = (new ObjectType)
            ->addProperty('status', (new StringType)->setDescription('The HTTP status code, e.g. `422`.'))
            ->addProperty('title', (new StringType)->setDescription('The HTTP status text, e.g. `Unprocessable Content`.'))
            ->addProperty('detail', (new StringType)->setDescription('What went wrong. Every 404 says `Resource not found.`'))
            ->addProperty('source', (new ObjectType)
                ->addProperty('pointer', (new StringType)->setDescription('A body field as a JSON pointer, e.g. `/categories/0`.'))
                ->addProperty('parameter', (new StringType)->setDescription('A query parameter of a GET request, e.g. `filter[category]`.'))
                ->setDescription('The field that failed validation, on 422 errors only.'))
            ->addProperty('meta', (new ObjectType)->setDescription('The exception, file, line and trace, only when `APP_DEBUG` is on.'))
            ->setRequired(['status', 'title', 'detail']);

        $errors = $openApi->components->addSchema('JsonApiErrors', Schema::fromType((new ObjectType)
            ->addProperty('errors', (new ArrayType)->setItems($errorObject))
            ->setRequired(['errors'])));

        collect($openApi->components->responses)
            ->values()
            ->merge(collect($openApi->paths)
                ->flatMap(fn (Path $path): array => array_values($path->operations))
                ->flatMap(fn (Operation $operation): array => $operation->responses ?? []))
            ->filter(fn (mixed $response): bool => $response instanceof Response && (int) $response->code >= 400)
            ->each(function (Response $response) use ($errors): void {
                $response->content = [];
                $response->setContent('application/vnd.api+json', $errors);
            });
    }

    /**
     * Block `db:wipe` and `migrate:fresh` / `refresh` / `reset` / `rollback` in production, and `db:seed` too: the
     * seeders create accounts whose password is `password`. `--force` skips the confirmation, not this.
     */
    protected function configureCommands(): void
    {
        DB::prohibitDestructiveCommands($this->app->isProduction());
        SeedCommand::prohibit($this->app->isProduction());
    }

    /**
     * Make `/up` query the database, so it answers 500 instead of 200 when the database can't be read.
     */
    protected function configureHealthCheck(): void
    {
        Event::listen(DiagnosingHealth::class, fn (): array => DB::select('select 1'));
    }

    /**
     * Follow one level of `include` only, such as `include=author,categories`.
     *
     * The lists check their includes with Query Builder, but the show endpoints leave `include` to `JsonApiResource`,
     * which would follow a nested path such as `author.quotes`. The policies only check the resource being shown, so
     * that path would show the other quotes of another user's author, unpublished ones included. It is ignored instead.
     */
    protected function configureJsonApiResources(): void
    {
        JsonApiResource::maxRelationshipDepth(1);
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
     *
     * `uncompromised()` is left out on purpose: it sends part of the password's hash to an external service
     * (Have I Been Pwned) during the request, and the API calls no external service to check a password.
     */
    protected function configurePasswordDefaults(): void
    {
        Password::defaults(fn (): Password => $this->app->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
            : Password::min(2));
    }

    /**
     * Configure the named rate limiters used by the API routes.
     *
     * Every API request counts against `api`. Authenticated requests that change data also count against `writes`,
     * and the endpoints that guess passwords, send emails or check signatures have stricter buckets of their own.
     * These limit the request rate. How much content an account may keep is the separate content quota.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($request->user()?->id ?: $request->ip()));

        /**
         * Creating, changing and deleting cost more than reading, so they get half the API rate per user. The limiter
         * covers every authenticated route and lets reads through, so a new write endpoint is limited too.
         */
        RateLimiter::for('writes', fn (Request $request): Limit => $request->isMethodSafe()
            ? Limit::none()
            : Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));

        /**
         * Login has three buckets, each with its own key prefix so they never share a counter:
         *
         * - 5 a minute for one email from one IP: the password guesses on one account.
         * - 20 a minute for one IP, whatever the email: otherwise an IP could try a few passwords on every account
         *   (password spraying), and make the server hash a password with Argon2id for each attempt.
         * - 50 an hour for one email, whatever the IP: guesses spread over many IPs. It is loose on purpose, so
         *   someone who knows an email can't easily lock its owner out.
         */
        RateLimiter::for('login', function (Request $request): array {
            $email = Str::transliterate(Str::lower($request->string('email')));

            return [
                Limit::perMinute(5)->by('email-ip:'.$email.'|'.$request->ip()),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
                Limit::perHour(50)->by('email:'.$email),
            ];
        });

        /**
         * Registering emails a verification link to any address, so an IP also gets an hourly cap: otherwise it could
         * send one email every 12 seconds, all day, from the app's domain.
         */
        RateLimiter::for('register', fn (Request $request): array => [
            Limit::perMinute(5)->by('minute:'.$request->ip()),
            Limit::perHour(20)->by('hour:'.$request->ip()),
        ]);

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

        /**
         * Asking for a verification link sends an email, and using one checks a signature. They share one bucket per
         * user, as Laravel's own verification routes do, with an hourly cap on top: an account registered with
         * someone else's email could otherwise send them a link every 10 seconds, all day.
         */
        RateLimiter::for('verification', function (Request $request): array {
            $key = $request->user()?->id ?: $request->ip();

            return [
                Limit::perMinute(6)->by('minute:'.$key),
                Limit::perHour(10)->by('hour:'.$key),
            ];
        });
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
     * There is no page to verify the email on either, so the verification link points to the API endpoint, which
     * takes a POST with the account's access token. The mail gives the link as text and says how to send it, instead
     * of a button a mail client would open with a GET.
     */
    protected function configureEmailVerificationMail(): void
    {
        VerifyEmail::createUrlUsing(fn (User $user): string => URL::temporarySignedRoute(
            'auth.verification.verify',
            now()->addMinutes((int) config('auth.verification.expire', 60)),
            ['id' => $user->getKey(), 'hash' => hash('sha256', $user->getEmailForVerification())],
        ));

        VerifyEmail::toMailUsing(fn (User $user, string $url): MailMessage => (new MailMessage)
            ->subject('Verify your email address')
            ->line('Please verify your email address to start using your account.')
            ->line('Send a POST request to this link, with the access token you got when you registered or logged in:')
            ->line($url)
            ->line('This link will expire in '.config('auth.verification.expire', 60).' minutes. POST '.route('auth.verification.send').' sends a new one.')
            ->line('If you did not create an account, no further action is required.'));
    }

    /**
     * Build every URL from `APP_URL`, its scheme included, instead of the request's `Host` header and scheme.
     *
     * The password reset and verification emails carry URLs built during the request. Built from the `Host` header,
     * anyone could get a genuine reset email sent that tells its recipient to send their token to another host.
     */
    protected function configureUrls(): void
    {
        $appUrl = (string) config('app.url');

        URL::forceRootUrl($appUrl);
        URL::forceScheme(parse_url($appUrl, PHP_URL_SCHEME) ?: null);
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
