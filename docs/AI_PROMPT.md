# AI prompt: build an API organized like Quottos

This file holds a prompt for an AI coding assistant (Claude Code, GitHub Copilot in agent mode, Cursor, …). Given a **clean Laravel installation**, it builds an API with the same organization as Quottos: the same layers, conventions, configuration, security, tests, CI and AI rules. It leaves out everything about Quottos's business: there are no quotes, authors, categories, moderation or quotas. Instead, it builds your first resource as an example that goes through every layer.

Every decision in the prompt is explained, with its trade-offs, in [ARCHITECTURE.md](ARCHITECTURE.md).

## How to use it

1. Install [PHP 8.5+](https://www.php.net/downloads) and [Composer](https://getcomposer.org/), then create a clean Laravel application, with Pest and SQLite and without a starter kit:

   ```bash
   laravel new my-api
   # or: composer create-project laravel/laravel my-api
   cd my-api
   git init && git add -A && git commit -m "chore: clean laravel installation"
   ```

   The commit lets you review everything the assistant changes with `git diff`.

2. Open your AI assistant in the `my-api` folder, in a mode that lets it edit files and run commands.
3. Copy the prompt below (the copy button is at its top right), and fill in the **Your project** section at its top. Leave it as it is to get an example `Note` resource.
4. Paste it, and let the assistant work through the steps. It will stop and ask you when a command needs your answers, such as `php artisan boost:install`.
5. When it's done, run `composer test` yourself, read the diff, and start building your own features following the rules in `.ai/rules`.

The prompt is long on purpose: every rule in it is a decision that the assistant would otherwise make differently.

## The prompt

````markdown
You are setting up a new API project. The current folder is a clean Laravel 13 installation. Turn it into an
API-only application organized exactly as described below. The reference implementation is the open-source
Quottos repository: https://github.com/diogoagc/quottos. If you can read it, use its files as the model for each
step, but never copy its business features: quotes, authors, categories, moderation (`HasModeration`, the
`moderation` endpoints, `ModerationTransition`), the content quota, the random quote and quote serves. If you
can't read it, the rules below are enough.

# Your project

- App name: <<MyApi>>
- First resource, built as the example of every layer: <<Note: title (string, required, max 255), body (text,
  optional, max 10000)>>
- Each record of the resource belongs to the user who created it, and is private to them: <<yes>>
- Usage log of every request (section 6): <<yes>>
- Audit log of important actions (section 6): <<yes>>

# How to work

- Do the steps in order. Finish each step with its check, and fix every failure before going on.
- Create files with `php artisan make:* --no-interaction` (`make:class` for plain classes), then adapt them.
- After changing PHP files, run `vendor/bin/pint --dirty`.
- Version constraints in `composer.json` are carets (`^1.2.3`), never exact pins.
- Don't add a dependency that isn't named in this prompt without asking me.
- When a command asks interactive questions you can't answer (like `php artisan boost:install`), stop and ask me
  to run it.
- Write explanations as PHPDoc blocks, not inline comments. Every method has typed parameters and a return type.
  Arrays have shapes in PHPDoc (`@param array{email: string, password: string} $credentials`).
- The goal is reached when `composer test` passes and every item of "Definition of done" holds.

# Step 1: Dependencies and tooling

1. Require PHP `^8.5` in `composer.json`.
2. Run `php artisan install:api`: it installs Sanctum, creates `routes/api.php` and the
   `personal_access_tokens` migration.
3. Require `dedoc/scramble` and `spatie/laravel-query-builder`, and as dev dependencies `larastan/larastan` and
   `laravel/boost`. Pest must be the latest major version, with `pestphp/pest-plugin-laravel`.
4. Remove the frontend: delete `package.json`, `package-lock.json`, `vite.config.js`, `resources/css`,
   `resources/js` and `resources/views/welcome.blade.php` (keep `resources/views/.gitkeep`), the `VITE_*` lines of
   `.env.example`, and every `npm`/`npx` call in `composer.json`'s scripts. The API needs no Node.js.
5. Set the Composer scripts:
   - `setup`: `composer install`, copy `.env.example` to `.env` if missing, `key:generate`, `migrate --force`;
   - `dev`: `Composer\\Config::disableProcessTimeout`, then `@php artisan serve`;
   - `lint`: `pint --parallel`; `test:lint`: `pint --parallel --test`; `analyse`: `phpstan analyse`;
   - `test`: `@php artisan config:clear --ansi`, `@test:lint`, `@analyse`, `@php artisan test`;
   - `update:requirements`: `composer bump`;
   - add `@php artisan boost:update --ansi` to `post-update-cmd`.
6. Create `phpstan.neon` including `vendor/larastan/larastan/extension.neon`, with `paths: [app/]` and `level: 6`.
7. Ask me to run `php artisan boost:install` (Claude Code and GitHub Copilot, guidelines and skills on).

Check: `composer install` and `composer analyse` succeed.

# Step 2: Foundation

1. **API only, versioned.** Every API route lives in `routes/api.php` inside `Route::prefix('v1')`, and
   `withRouting()` in `bootstrap/app.php` gets `apiPrefix: ''`, so under `/v1` with no `/api` prefix: the app is
   served on its own `api.` subdomain. Controllers go in `app/Http/Controllers/Api/V1`, Form Requests in `app/Http/Requests/Api/V1`.
2. **The root describes the API.** `routes/web.php` has only
   `Route::get('/', [HomeController::class, 'show'])->withoutMiddleware('web')->name('home');`. The `final`
   `HomeController::show()` answers JSON with the `Content-Type` `application/vnd.api+json`:
   `{"meta": {"name": "<app name> API", "version": "v1"}, "links": {"self", "api", "docs", "openapi"}}`, the links
   being `url('/')`, `url('v1')`, `url('docs/api')` and `url('docs/api.json')`.
3. **UUIDv7 keys everywhere.** In the users migration, `$table->uuid('id')->primary()` and
   `foreignUuid('user_id')` in `sessions`. In the `personal_access_tokens` migration, `uuidMorphs('tokenable')`.
   Every model uses `HasUuids`. Every foreign key is `foreignUuid(…)->constrained()` with an explicit on-delete
   action. Ids in requests are validated with the `uuid` rule.
4. **Admins.** Add `$table->boolean('is_admin')->default(false)` to users. `is_admin` is not fillable; the model has
   `protected $attributes = ['is_admin' => false]`, a `boolean` cast and an `isAdmin(): bool` method.
5. **SQLite locally and in the tests.** Keep `DB_CONNECTION=sqlite`. In `config/database.php`, set the SQLite
   connection's `busy_timeout` to `env('DB_BUSY_TIMEOUT', 5000)`, `journal_mode` to `env('DB_JOURNAL_MODE', 'wal')`
   and `synchronous` to `env('DB_SYNCHRONOUS', 'normal')`, with this comment above them: nearly every request writes,
   and in SQLite's default journal a write blocks every read; in WAL mode reads go on while one write runs, a write
   waits up to 5 seconds for the lock, NORMAL is safe with WAL, and WAL doesn't work on a network filesystem. Set
   `transaction_mode` to `IMMEDIATE`, with this comment above it: SQLite ignores `lockForUpdate()`; IMMEDIATE takes
   the write lock when a transaction begins, so transactions that read, check and then write run one after the other.
   Production can run on another engine, such as MySQL on Laravel Cloud, whose filesystem doesn't keep an SQLite file
   between deploys: migrations use Blueprint wherever it can express the change, and any raw SQL must work on both
   SQLite and the production engine.
6. **Environment.** In `.env.example`: `APP_NAME=<app name>`, `APP_URL=http://localhost:8000`,
   `CORS_ALLOWED_ORIGINS=*` and `LOGS_RETENTION_DAYS=90`, each under a one-line comment, and remove `BCRYPT_ROUNDS`.
   Create and commit `.env.testing` with `APP_ENV=testing`, a generated `APP_KEY`, `APP_URL=http://localhost`,
   `ARGON_MEMORY=1024` and `ARGON_TIME=1` under a comment saying a cheap Argon2id keeps the tests fast,
   `DB_CONNECTION=sqlite`, `DB_DATABASE=database/testing.sqlite`, `SESSION_DRIVER=array`, `CACHE_STORE=array`,
   `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`. In `phpunit.xml`, remove the `DB_CONNECTION` and `DB_DATABASE`
   env lines, and add an `Arch` test suite for `tests/Arch`.
7. **CORS.** Publish `config/cors.php` (`php artisan config:publish cors`). `paths` is
   `['v1/*']`, since the routes have no `/api` prefix. `allowed_origins` is
   `array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '*')))`, with a comment saying the API uses
   Bearer tokens, not cookies. `supports_credentials` stays `false`, and `max_age` is `3600`, so browsers remember a
   preflight answer for an hour. In `config/sanctum.php`, set `'guard' => []` (bearer tokens only, never a session)
   and add `'routes' => false` (no `/sanctum/csrf-cookie`), each with a comment saying why.
8. **Argon2id passwords.** Publish `config/hashing.php` (`php artisan config:publish hashing`). `driver` is
   `env('HASH_DRIVER', 'argon2id')`, with a comment saying bcrypt only reads the first 72 bytes of a password and
   silently ignores the rest.
9. **Nothing is queued.** Notifications are sent during the request. `composer dev` runs only `php artisan serve`.
10. **Trusted proxies.** Create `config/trustedproxy.php` with `'proxies' => env('TRUSTED_PROXIES') ?: null`, which
    Laravel's `TrustProxies` middleware reads, and a comment saying what it's for and that `null` trusts no proxy. Add
    an empty `TRUSTED_PROXIES=` to `.env.example` with a one-line comment.

Check: `php artisan migrate:fresh` works, and `GET /` answers the JSON document.

# Step 3: bootstrap/app.php

Use exactly this configuration (the middleware classes are created in later steps):

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->throttleApi();
    $middleware->trustHosts(at: fn (): array => request()->is('up') ? ['.*'] : []); // /up answers the platform's probe at the instance's IP
    $middleware->append(AddSecurityHeaders::class);
    $middleware->append(LogApiRequests::class); // only if the usage log is wanted
    $middleware->redirectGuestsTo(null);
    $middleware->alias(['verified' => EnsureEmailIsVerified::class]);
})
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('v1', 'v1/*') || $request->expectsJson());

    $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
        if (! $request->is('v1', 'v1/*') || ! $response instanceof JsonResponse || $response->getStatusCode() < 400) {
            return $response;
        }

        $status = $response->getStatusCode();
        $body = (array) $response->getData(true);

        $error = [
            'status' => (string) $status,
            'title' => Response::$statusTexts[$status] ?? 'Error',
        ];

        $source = fn (string $field): array => $request->isMethodSafe()
            ? ['parameter' => Str::of($field)->explode('.')->reduce(
                fn (?string $name, string $segment): string => $name === null ? $segment : "{$name}[{$segment}]",
            )]
            : ['pointer' => '/'.str_replace('.', '/', $field)];

        $errors = $status === 422 && ! empty($body['errors'])
            ? collect($body['errors'])
                ->flatMap(fn (array $messages, string $field): array => array_map(
                    fn (string $message): array => [...$error, 'detail' => $message, 'source' => $source($field)],
                    $messages,
                ))
                ->values()
                ->all()
            : [array_filter([
                ...$error,
                'detail' => $status === 404 ? 'Resource not found.' : ($body['message'] ?? $error['title']),
                'meta' => Arr::except($body, ['message', 'errors']),
            ])];

        return $response
            ->setData(['errors' => $errors])
            ->header('Content-Type', 'application/vnd.api+json');
    });
})
```

`Response` is `Symfony\Component\HttpFoundation\Response`. Give each call a PHPDoc comment explaining why (see the
reference repository): every error under `/v1` is a JSON:API error document whatever the `Accept` header, a 422
names body fields with a JSON pointer and query parameters by name, every 404 says `Resource not found.` so it never
names a model or tells a private record from a missing one, and `meta` holds the debug details only with
`APP_DEBUG` on. Controllers and services never build error JSON: they throw, and this hook formats it.

# Step 4: AppServiceProvider

`register()` calls `configureQueryBuilder()`. `boot()` only calls small protected methods, in this order, each
with a PHPDoc that says why it exists:

- `configureApiDocs()`: `Gate::define('viewApiDocs', fn (?User $user): bool => true)` so the docs are public, then
  Scramble transformers (step 10).
- `configureCommands()`: `DB::prohibitDestructiveCommands($this->app->isProduction())` and
  `SeedCommand::prohibit($this->app->isProduction())`, because the seeders create accounts whose password is
  `password`, and `--force` skips the confirmation.
- `configureHealthCheck()`: `Event::listen(DiagnosingHealth::class, fn (): array => DB::select('select 1'))`, so
  `/up` answers 500 instead of 200 when the database can't be read.
- `configureJsonApiResources()`: `JsonApiResource::maxRelationshipDepth(1)`, because show endpoints leave
  `include` to the resource, and a nested include would show related records the policies never checked.
- `configureModels()`: `Model::shouldBeStrict(! $this->app->isProduction())`.
- `configurePasswordDefaults()`: in production `Password::min(12)->mixedCase()->letters()->numbers()->symbols()`,
  elsewhere `Password::min(2)`. No `uncompromised()`: it calls an external service during the request.
- `configurePasswordResetMail()`: `ResetPassword::toMailUsing()` sends a plain mail with the reset token and the
  endpoint to `POST` it to (`route('auth.password.reset')`), and its expiry. There is no page to link to.
- `configureEmailVerificationMail()`: `VerifyEmail::createUrlUsing()` builds
  `URL::temporarySignedRoute('auth.verification.verify', now()->addMinutes(config('auth.verification.expire', 60)),
  ['id' => $user->getKey(), 'hash' => hash('sha256', $user->getEmailForVerification())])`, and
  `VerifyEmail::toMailUsing()` gives the link as text and says to `POST` it with the access token.
- `configureRateLimiting()`: the named limiters of step 7.
- `configureUrls()`: `URL::forceRootUrl(config('app.url'))` and
  `URL::forceScheme(parse_url($appUrl, PHP_URL_SCHEME) ?: null)`, so links in emails never come from a forged
  `Host` header.
- `configureQueryBuilder()`: bind `QueryBuilderRequest` to a copy of the request without the `fields` parameter,
  because `JsonApiResource` applies sparse fieldsets itself.

# Step 5: The layers and their rules

Apply these rules to every class you write, now and later.

**Models** (`app/Models`)
- `HasUuids`; `protected $fillable` and `$hidden` as arrays, never the `#[Fillable]` / `#[Hidden]` attributes.
- `#[UseFactory(XFactory::class)]` on the model, `#[UseModel(X::class)]` on the factory, `#[ObservedBy(…)]` for
  observers. Scopes are protected methods with `#[Scope]`.
- `@property` PHPDoc for every column. Models are `final`, except `User`.
- Every query on a model class starts with `Model::query()`, in the app, the seeders and the tests, never a static
  shortcut like `Model::where()`, `Model::find()`, `Model::create()` or `Model::all()`. A query from a record goes
  through its relationship method (`$note->tags()->exists()`).
- Reads and writes go through Eloquent, never `->toBase()` or a table name: bulk `update()`, `delete()` and
  `restore()` on a model query (inside `Model::withoutTimestamps()` when `updated_at` must not change), and
  `Rule::exists(X::class, 'id')` / `Rule::unique(X::class, …)`. The `DB` facade is only for `DB::transaction()`, a
  table without a model, the health check and migrations, which never use models.
- Shared behaviour is a trait in `app/Models/Concerns`. If records belong to users, create `HasCreator`: on
  `creating` it fills `created_by` with `auth()->id()` when empty, and it adds `creator(): BelongsTo`,
  `isOwnedBy(User $user): bool` and a protected `#[Scope] ownedBy(Builder $query, User $user)`.

**Form Requests** (`app/Http/Requests/Api/V1/<Resource>/`)
- One `final` Form Request per endpoint that takes input. `authorize()` asks the Policy:
  `$this->user()->can('create', X::class)`, or `return Gate::inspect('update', $this->route('x'));` when the policy
  can answer `denyAsNotFound()`, so the 404 isn't turned into a 403.
- When the data goes to a service write, `payload()` returns `StoreXDto::fromArray($this->validated())`.
- A list endpoint has `IndexXRequest` validating `page` (integer, min 1), `per_page` (integer, 1 to 100),
  `filter` (array) and each `filter.*`, `sort` and `include` (strings), with `perPage(): int` defaulting to 15.
  Each rule has a one-line PHPDoc stating its allowed values: Scramble publishes it.
- A request that accepts an `email` lowercases it in `prepareForValidation()` with `Str::lower()` when it's a string.

**DTOs** (`app/Dtos/<Resource>/<Store|Update><Resource>Dto.php`)
- `final readonly` classes implementing `Arrayable`, with a static `fromArray()` and a `toArray()` returning the
  columns to save. In Update DTOs, properties default to `null`, which means "not sent", and `toArray()` drops them.
- Only Form Requests build DTOs, and only Services and Actions read them.

**Controllers** (`app/Http/Controllers/Api/V1`)
- `final`, extend `App\Http\Controllers\Controller`, inject their Service or their Action as a `private readonly` promoted
  property. A resource controller calls its Service; a controller for a specific operation calls an Action.
- Only resource methods: `index`, `show`, `store`, `update`, `destroy`. A non-CRUD action gets its own noun-named
  controller (logging in is `AccessTokenController@store`).
- An action authorizes (via its Form Request, or `Gate::authorize('ability', $model)` first thing when it has
  none), calls one Service method or one Action, and returns a resource, or `response()->noContent()` when there is nothing to
  return. Never a `{"message": …}` body, never the `can:` middleware.
- Every action has a PHPDoc: first line a short summary (`Create a note.`), then a paragraph for API consumers
  (who may call it, what is refused). A `store` puts `/** @status 201 */` above its `return`.

**Services** (`app/Services/<Resource>/<Resource>Service.php`)
- One `final` service per resource holds its base operations and nothing else: `paginate()`, `create()`,
  `update()` and `delete()`, with their business rules, transactions and Eloquent queries. Any other operation is
  an Action. Only controllers call services. There is no repository layer, and no class may end with `Repository`. Reused
  query pieces become model scopes.
- Services receive the acting `User` as an argument and never use `auth()` or the `Auth` facade.
- A write that reads, checks, then writes runs in `DB::transaction()`, re-reads its record inside it with
  `->lockForUpdate()`, and only then checks.
- Every uniqueness rule is also a unique index. Catch `UniqueConstraintViolationException` and rethrow
  `ValidationException::withMessages([field => __('validation.unique', ['attribute' => field])])`, so a race gets a
  422 instead of a 500.
- Lists use Spatie `QueryBuilder::for(X::query()->visibleTo($user))` (or the scope that fits) with
  `allowedFilters()`, `allowedSorts()`, `allowedIncludes()` (relationships, so they're eager loaded),
  `defaultSort('-created_at', '-id')`, then `->paginate($perPage)->withQueryString()`. Partial filters use
  `->delimiter('')`.
- Single records are deleted permanently with `forceDelete()`.

**Actions** (`app/Actions/<Domain>/<Verb><Noun>.php`)
- Everything that isn't listing, creating, updating or deleting a resource is an action: a `final` class with one
  public `handle()` that does one named operation and returns what the caller reports (`LogInUser`,
  `ResetPassword`, `PromoteUserToAdmin`, `PruneLogs`). Controllers for a specific operation, commands, jobs and
  middleware call actions. Big deletes go a chunk at a time.
- Database writes happen in services and actions only: controllers, commands and middleware never write. The one
  exception is observers, which write the audit log and other history rows.
- Services and actions never call each other: a rule both need goes on the model (a method or a scope).

**Policies** (`app/Policies`)
- `final`, auto-discovered. Start with `before(User $user, string $ability): ?bool` returning `true` for admins
  and `null` otherwise. Private records deny non-owners with `Response::denyAsNotFound()`. A list applies the same
  rule with a scope. `restore` and `forceDelete` return `false`.

**Resources** (`app/Http/Resources`)
- Extend `Illuminate\Http\Resources\JsonApi\JsonApiResource`: relationships in `$relationships`, attributes in
  `toAttributes()` (plain names for columns, keyed entries for computed values). An attribute only some viewers may
  see uses `$this->when($request->user()?->can('view', $this->resource), …)`.

**Exceptions** (`app/Exceptions`)
- A domain error is a `final` class extending the matching Symfony HTTP exception (`ConflictHttpException` for
  409), built with a named constructor (`LastAdminException::cannotDelete()`), with no `render()` method.

**Enums and rules**: string-backed enums with TitleCase cases in `app/Enums`, validated with `Rule::enum()`;
custom validation rules are `final` classes implementing `ValidationRule` in `app/Rules`.

**Commands** (`app/Console/Commands`)
- Named `app:<verb>-<noun>`, with `#[Signature]` and `#[Description]` attributes. They inject an Action into
  `handle()`, never use models, `DB` or a service, and report with `$this->components`.
- Add `make:service {name}`: a `MakeClassCommand` abstract base (namespace, path, stub, type name; it turns
  `Note/NoteService` into the folder and class) and a `MakeServiceCommand`, with `stubs/service.stub` producing an
  empty `final class`.

# Step 6: Authentication, accounts and users

1. `User` implements `MustVerifyEmail`, uses `HasApiTokens`, `HasUuids`, `Notifiable` and `SoftDeletes` (add the
   `deleted_at` column). `password` has the `hashed` cast: never hash by hand.
2. Create `final` `EnsureEmailIsVerified` middleware: `abort(403, 'Your email address is not verified.')` unless
   the user `instanceof MustVerifyEmail` and `hasVerifiedEmail()`. It's registered under the `verified` alias.
3. One action per auth operation in `app/Actions/Auth`, and no auth service: `RegisterUser`, `LogInUser`,
   `LogOutUser`, `LogOutAllDevices`, `UpdatePassword`, `SendPasswordResetToken`, `ResetPassword`, `VerifyEmail`
   and `SendEmailVerificationLink`. A `UserService` (paginate, update, delete), and `RestoreUser` and
   `PromoteUserToAdmin` actions in `app/Actions/User`.
4. Routes, all named, in `routes/api.php` under `v1`:

   | Method and path | Controller | Middleware | Name |
   | --- | --- | --- | --- |
   | `POST /auth/register` | `Auth\RegisteredUserController@store` | `throttle:register` | `auth.register` |
   | `POST /auth/login` | `Auth\AccessTokenController@store` | `throttle:login` | `auth.login` |
   | `POST /auth/forgot-password` | `Auth\PasswordResetTokenController@store` | `throttle:password-reset` | `auth.password.forgot` |
   | `POST /auth/reset-password` | `Auth\PasswordResetController@store` | `throttle:password-reset` | `auth.password.reset` |
   | `POST /auth/logout` | `Auth\AccessTokenController@destroy` | `auth:sanctum`, `throttle:writes` | `auth.logout` |
   | `POST /auth/logout-all` | `Auth\AllAccessTokensController@destroy` | `auth:sanctum`, `throttle:writes` | `auth.logout-all` |
   | `GET /auth/user` | `Auth\CurrentUserController@show` | `auth:sanctum`, `throttle:writes` | `auth.me` |
   | `PATCH /auth/user` | `Auth\CurrentUserController@update` | same | `auth.me.update` |
   | `POST /auth/email/verify/{id}/{hash}` | `Auth\EmailVerificationController@store` | same + `signed`, `throttle:verification` | `auth.verification.verify` |
   | `POST /auth/email/verification-notification` | `Auth\EmailVerificationNotificationController@store` | same + `throttle:verification` | `auth.verification.send` |
   | `DELETE /auth/user` | `Auth\CurrentUserController@destroy` | `auth:sanctum`, `verified`, `throttle:writes`, `throttle:current-password` | `auth.me.destroy` |
   | `PUT /auth/password` | `Auth\PasswordController@update` | `auth:sanctum`, `verified`, `throttle:writes`, `throttle:current-password` | `auth.password.update` |
   | `Route::apiResource('users', UserController::class)->except('store')` | `UserController` | `auth:sanctum`, `verified`, `throttle:writes` | `users.*` |

5. Behaviour:
   - Register and login answer the `UserResource` with `meta: {token, token_type: "Bearer"}` (a `withToken()`
     method on the resource), and call `Auth::setUser()` first so the resource shows the user their private fields.
     Register fires `Registered`, which emails the verification link. Login with wrong credentials is a 422 on
     `email`: `The provided credentials are incorrect.` When no account has the email, `LogInUser` still hashes the
     password (`Hash::make()`), so an unknown email takes as long as a wrong password.
   - A mailer that fails never fails registering or forgot-password: the send is wrapped in `rescue()`, which
     reports the exception. What was saved stays saved, and the user asks for a new email.
   - Tokens never expire (`sanctum.expiration` stays `null`). Logout deletes the current token, logout-all every
     token; changing the password (`current_password` rule) and resetting it delete every token too.
   - Forgot-password always answers 204, whether the email has an account or not. Reset uses the password broker
     inside a transaction; an unknown email and a bad token get the same 422 on `token`.
   - The email of an account never changes: the update requests (the user's own and the admin's) declare
     `'email' => ['prohibited']` with the message `The email of an account can't be changed.`, and the update DTO
     has no email.
   - Deleting an account needs the `password` in the JSON body, revokes every token, and soft deletes the user and
     every record they own in one transaction, giving the records the user's own `deleted_at` so the `RestoreUser`
     action can bring back exactly those. Single records are still deleted permanently.
   - `UserPolicy`: `viewAny`, `update`, `delete` are admin-only (through `before()`), `view` is the user themselves.
     `UserResource` shows `email`, `email_verified_at` and `is_admin` only when the viewer `can('view')` the user.
   - The last admin can't be demoted or deleted: lock the admins with `lockForUpdate()` and throw
     `LastAdminException` (409).
   - `php artisan app:make-admin {email}` promotes an existing user through a `PromoteUserToAdmin` action, which
     returns whether it promoted them and throws `ModelNotFoundException` for an unknown email. The command
     lowercases the email typed, since emails are stored in lowercase.

Check: every endpoint works with `curl`, and unverified users get a 403 everywhere but the routes above them.

# Step 7: Rate limits

Named limiters only, defined in `configureRateLimiting()` and applied with `throttle:<name>`, never inline
(`throttle:5,1`):

| Name | Limit | Key |
| --- | --- | --- |
| `api` | 60 a minute (applied to every API route by `throttleApi()`) | user id, or IP |
| `writes` | none for safe methods, else 30 a minute (on every route behind `auth:sanctum`) | user id, or IP |
| `login` | 5 a minute, 20 a minute, 50 an hour | `'email-ip:'.email.'|'.ip`, `'ip:'.ip`, `'email:'.email` (email through `Str::transliterate(Str::lower())`) |
| `register` | 5 a minute, 20 an hour | `'minute:'.ip`, `'hour:'.ip` |
| `password-reset` | 5 a minute | IP |
| `current-password` | 5 a minute | user id, or IP |
| `verification` | 6 a minute, 10 an hour | `'minute:'` and `'hour:'` + user id, or IP |

A limiter with several limits returns an array of `Limit`s, each with its own key prefix, since limits of one
limiter with the same key share a counter. A 429 keeps its `Retry-After` header.

# Step 8: Your resource

Build the resource from "Your project" through every layer:

1. Migration: `uuid('id')->primary()`, its columns, `foreignUuid('created_by')->nullable()->constrained('users')
   ->nullOnDelete()` and an index on it, `timestamps()`, `softDeletes()` (for deleted accounts only).
2. Model following step 5, with `HasCreator`, a `visibleTo(User $user)` scope (admins see everything, users their
   own), and a factory and a seeder.
3. Policy: admins in `before()`, owners only, `denyAsNotFound()` for others.
4. `Index`, `Store` and `Update` Form Requests, `Store` and `Update` DTOs.
5. Service: `paginate()` with Query Builder (a partial `search` filter, `mine`, sorts on `created_at` and one column),
   `create()`, `update()` and `delete()`.
6. Controller with the five resource methods, and a `JsonApiResource` with a `creator` relationship.
7. `Route::apiResource()` in the `auth:sanctum`, `verified`, `throttle:writes` group.
8. Seeders: `DatabaseSeeder` creates `test@example.com` (a user) and `admin@example.com` (an admin), both with the
   password `password` and a verified email, then calls the resource seeder.

# Step 9: Security, logs and maintenance

1. `final` `AddSecurityHeaders` middleware, appended globally: `X-Content-Type-Options: nosniff`,
   `Referrer-Policy: no-referrer`, `X-Frame-Options: DENY` on every response;
   `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'` unless the response is `text/html` (the docs
   page loads scripts from a CDN); `Strict-Transport-Security: max-age=31536000` when the request is secure.
2. If wanted, the usage log: an `api_request_logs` table (uuid, nullable `user_id` nulled on delete, `method`,
   `route_name`, `route_pattern`, `status_code`, `duration_ms`, indexed `created_at`, no `updated_at`), an
   `ApiRequestLog` model, and a `final` `LogApiRequests` middleware appended globally. It measures the duration in
   `handle()` and, in `terminate()`, hands the row to a `RecordApiUsage` action (middleware never write
   themselves) for requests to `v1` and `v1/*`, with
   `$request->user('sanctum')`, the route name and `'/'.$route->uri()` (the pattern, never the real URL), inside
   `try { … } catch (Throwable $e) { report($e); }`. Nothing else is stored: no body, header, token or IP. It logs
   nothing when `app()->isDownForMaintenance()`.
3. If wanted, the audit log: an `audit_logs` table (uuid, nullable `actor_id`, indexed `event`,
   `nullableUuidMorphs('subject')`, json `properties`, `created_at` with 6-digit precision), an `AuditLog` model
   with `UPDATED_AT = null`, `$dateFormat = 'Y-m-d H:i:s.u'`, a static `record(string $event, Model $subject,
   array $properties = [])` crediting `Auth::id()`, and `updating`/`deleting` listeners that throw a
   `LogicException` (append-only). Observers attached with `#[ObservedBy]` write `<resource>.created`, `.edited`
   (with the names of the changed fillable attributes, never their values) and `.deleted` (on `forceDeleted`), and
   `user.deleted`, `user.promoted`, `user.demoted`. Services and controllers never write audit entries.
4. Retention: `config/logs.php` with `'retention_days' => is_numeric($days) ? (int) $days : null` from
   `LOGS_RETENTION_DAYS` (90 by default), and its comment. A `PruneLogs` action deletes the usage log rows older than
   a date, 1000 at a time, and `app:prune-logs` calls it (null keeps the logs forever, less than 1 day is an error).
5. Tokens: `PruneExpiredAccessTokens` (tokens past their own `expires_at`, or older than `sanctum.expiration` when
   it's set) and `PruneExpiredPasswordResetTokens` (`Password::broker()->getRepository()->deleteExpired()`)
   actions, called by `app:prune-expired-tokens`.
6. Unverified accounts: `config/accounts.php` with `unverified_retention_days` from
   `UNVERIFIED_ACCOUNTS_RETENTION_DAYS` (7 by default, `null` never deletes), built like `config/logs.php`. A
   `PruneUnverifiedUsers` action force deletes, 1000 at a time and without model events, the users created before a
   date whose `email_verified_at` is null, with their access tokens and password reset tokens. It keeps admins and
   soft deleted users. `app:prune-unverified-users` calls it with `now()->subDays($days)`, also when run by hand, so
   a new account is never deleted (null deletes nothing, less than 1 day is an error).
7. In `routes/console.php`: `Schedule::command(PruneExpiredTokensCommand::class)->daily();` and the same for
   `PruneLogsCommand` and `PruneUnverifiedUsersCommand`, with a comment saying production must run
   `php artisan schedule:run` every minute (a cron entry, or the platform's scheduler, such as Laravel Cloud's).

# Step 10: API documentation with Scramble

1. Publish `config/scramble.php`. Set `'api_path' => 'v1'`, the UI title, `'middleware' => [RestrictedDocsAccess::class]`
   (without `web`, so the public docs start no session), and
   `'security_strategy' => MiddlewareAuthSecurityStrategy::class` (a class name, not an object, which would break
   `config:cache`). Write `info.description` as a Markdown overview for API consumers: authentication with the
   Bearer token, tokens never expire, email verification, access rules, requests (plain JSON) and responses
   (JSON:API), lists (`page`, `per_page`, `filter`, `sort`, `include`, `fields`), errors, and the rate limits.
2. In `configureApiDocs()`, add an operation transformer that: adds a 429 response with a `Retry-After` integer
   header to every operation; adds a 400 to operations with a `sort` or `filter[…]` query parameter; replaces the
   403 of routes with the `verified` middleware by one saying the user may not do this or hasn't verified their
   email; and moves the query parameters of a `DELETE` into a JSON request body. Add a document transformer that
   registers a `JsonApiErrors` schema (`errors[]` of `status`, `title`, `detail`, `source.pointer`,
   `source.parameter`, `meta`) and uses it, as `application/vnd.api+json`, for every response with a status of 400
   or more.
3. Put `#[IgnoreResponse(<status>)]` on an action whose inferred response it never answers: a `@throws` of the
   service the request can't reach, the 422 of a Form Request without rules, the 403 of an ability that always
   allows.
4. Check: `php artisan scramble:analyze --fail-on-empty` prints no warning, and every operation has a summary.

# Step 11: Tests

1. `tests/Pest.php`: `pest()->extend(TestCase::class)->use(LazilyRefreshDatabase::class)->in('Feature');`, the
   functions `actingAsUser()`, `actingAsUnverifiedUser()` and `actingAsAdmin()` (create the user with its factory
   and call `Sanctum::actingAs()`), and the `TestResponse` macros `assertJsonApiValidationErrors(array $errors)`
   (matches each `field => exact message` against `errors[].detail` and `source.pointer` or `source.parameter`) and
   `assertSecurityHeaders()`. The `UserFactory` has `admin()` and `unverified()` states.
2. Tests use `it()`, never `test()`, in files whose path mirrors the class under test
   (`tests/Feature/Http/Controllers/Api/V1/NoteControllerTest.php`, `tests/Unit/Dtos/Note/StoreNoteDtoTest.php`).
   Controller tests have one `describe('<action>')` per action.
3. Each endpoint covers: the happy path (response and database), 401 without a token, 403 or 404 for a user who
   may not act, 404 for an unknown id (`(string) Str::uuid7()`), 422 with the exact message, 409 and 429 where they
   apply, and for writes, that another user can't change the record and an admin can. Use `route()` for URLs and
   named assertions (`assertNotFound()`, not `assertStatus(404)`). Don't mock application classes; use
   `Notification::fake()` or `Event::fake()` for what leaves the app.
4. Cross-cutting tests: every API route has `throttle:api` and every `auth:sanctum` route `throttle:writes`; every
   `auth:sanctum` route has `verified` except the account routes listed in step 6; the error format (401 without
   `Accept`, 422 pointers and parameters, uniform 404, 429 with `Retry-After`, a 500 without details, `meta` only in
   debug); the security headers; the schedule; the Scramble document (it builds, references resolve).
5. Architecture tests in `tests/Arch`, one file per layer: Pest's `php`, `security` and `laravel` presets;
   controllers final, extending `Controller`, never using `DB`; Form Requests final with `authorize()`; resources
   extend `JsonApiResource`; services final, suffixed `Service`, only used by controllers, never using `auth` or
   the `Auth` facade; only services, actions and providers use `DB`; no class suffixed `Repository`; actions final
   with `handle()`, only used by controllers, middleware, commands and jobs; middleware never use models or `DB`;
   DTOs final, readonly, `Arrayable`, with `fromArray()`, only used by requests, services and actions; models use `HasUuids` and never the `#[Fillable]`/`#[Hidden]` attributes; concerns are traits; a test
   that reads every PHP file in `app`, `database`, `routes` and `tests` and fails on a static query shortcut on a
   model (a static call that isn't a real method of the model, or is `all`, `with`, `on` or `destroy`);
   policies final with `before()`; rules final `ValidationRule`s; commands never use models or `DB`. Each suffix
   (`Service`, `Request`, `Resource`, `Policy`, `Dto`, `Command`) is only used in its folder.

Check: `composer test` passes.

# Step 12: CI, repository files and AI rules

1. `.github/workflows/tests.yml`, on pushes to `main` and pull requests, `permissions: contents: read`, on
   `ubuntu-latest` with the latest `actions/checkout`, `shivammathur/setup-php@v2` (PHP 8.5, no coverage) and
   `actions/cache` for Composer's cache directory: `composer install`, `composer audit`, create
   `database/database.sqlite` and `database/testing.sqlite` and run `php artisan migrate --force` (Scramble reads
   the columns), `composer test:lint`, `composer analyse`, `php artisan scramble:analyze --fail-on-empty`,
   `php artisan scramble:export --path=storage/app/openapi.json` checked with `jq` (OpenAPI 3.1, a title, paths),
   then `php artisan test`.
2. `.github/dependabot.yml`: weekly updates for `composer` (`versioning-strategy: increase`, minor and patch
   grouped) and `github-actions` (all grouped), with the commit prefix `chore`.
3. `.github/PULL_REQUEST_TEMPLATE.md` asking which issue the pull request fixes, and a `CONTRIBUTING.md` asking for
   an issue before any pull request.
4. Project rules for AI assistants in `.ai/rules`: one Markdown file per area (`app`, `actions`, `commands`,
   `config`, `controllers`, `database`, `dependencies`, `docs`, `dtos`, `exceptions`, `factories`, `feature`,
   `middleware`, `migrations`, `models`, `observers`, `policies`, `providers`, `requests`, `resources`, `routes`,
   `services`, `tests`). Each starts with YAML frontmatter listing the globs it applies to (`paths:` then
   `- 'app/Services/**'`), then `# <Area>` and one `## <Rule title>` section per rule, each one or two imperative
   sentences taken from the rules of this prompt. Then run `php artisan boost:index-rules` to build
   `.ai/rules/index.md`. Never edit `CLAUDE.md`, `AGENTS.md` or the skills folders: Boost generates them.
5. Docs: a `README.md` (what the API is, its features, a link to `/docs/api`, installation with
   `composer setup` and `composer dev`, the seeded accounts, how to run the tests), and `docs/ARCHITECTURE.md`
   explaining each decision of this prompt with its reasons, advantages and disadvantages.

# Definition of done

- `composer test` passes: Pint, Larastan level 6, and every unit, feature and architecture test.
- `php artisan scramble:analyze --fail-on-empty` prints no warning, and `/docs/api` documents every endpoint.
- `composer outdated --direct` prints nothing.
- `GET /` answers the JSON document; every error under `/v1` is a JSON:API error document; no API route redirects.
- There is no `package.json`, no repository class, no inline `throttle:x,y`, no `can:` middleware, no
  `Model::where()` static call, and no controller method outside the five resource methods.
- `.ai/rules/index.md` lists every rule file.

When you're done, summarize what you built, list anything you couldn't do or chose differently, and say why.
````
