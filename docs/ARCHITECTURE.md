# Architecture and decisions

This document explains **every decision about how this repository is built**: how the code is organized, which patterns it uses, how Laravel is configured, and how quality is checked. For each decision you'll find **what** was decided, **why**, its **advantages** and **disadvantages**, and an example when it helps.

It doesn't explain what the application does. The business rules (quotes, moderation, who sees what) are in [QUOTTOS.md](QUOTTOS.md). If you want to build your own API organized like this one, [AI_PROMPT.md](AI_PROMPT.md) turns these decisions into a prompt for an AI assistant.

The examples use a neutral `Post` resource when the real code would only distract with business details. Each section names the files where you can see the real thing.

## Table of contents

1. [Starting point](#1-starting-point)
2. [The big picture](#2-the-big-picture)
3. [Foundation](#3-foundation)
4. [The request layers](#4-the-request-layers)
5. [Responses and errors](#5-responses-and-errors)
6. [Data integrity and concurrency](#6-data-integrity-and-concurrency)
7. [Authentication](#7-authentication)
8. [Authorization](#8-authorization)
9. [Security hardening](#9-security-hardening)
10. [Observability and maintenance](#10-observability-and-maintenance)
11. [Console commands](#11-console-commands)
12. [API documentation](#12-api-documentation)
13. [Configuration](#13-configuration)
14. [Testing](#14-testing)
15. [Code quality and tooling](#15-code-quality-and-tooling)
16. [AI-assisted development](#16-ai-assisted-development)
17. [Repository files](#17-repository-files)
18. [Decisions that were reversed](#18-decisions-that-were-reversed)

---

## 1. Starting point

The project started as a clean Laravel 13 installation (`laravel new`), followed by `php artisan install:api`, which added [Sanctum](https://laravel.com/docs/sanctum), `routes/api.php` and the `personal_access_tokens` table. Everything below is what changed from there.

The conventions borrow from a few public references, adapted where they didn't fit:

- [LaravelDaily/api-starter-kit](https://github.com/LaravelDaily/api-starter-kit) and Laravel Daily's videos on API starter kits and on Laravel 13 JSON:API with Spatie Query Builder and Scramble;
- [an opinionated agent skill for building REST APIs in Laravel](https://laravel-news.com/an-opinionated-agent-skill-for-building-rest-apis-in-laravel), by Steve McDougall;
- the official Laravel documentation, which always wins when a reference disagrees with it.

## 2. The big picture

### The directory map

Folders that a clean Laravel install doesn't have are marked **new**.

```
app/
├── Actions/                 new  Specific operations (moderate, log in, prune logs), one per class
├── Console/Commands/        new  Artisan commands: thin, they call an Action
├── Dtos/                    new  Immutable objects carrying validated input from Form Requests to Services
├── Enums/                   new  String-backed enums, cast on models and validated with Rule::enum()
├── Exceptions/              new  Domain errors that carry an HTTP status (409, …)
├── Http/
│   ├── Controllers/Api/V1/       Thin controllers, one folder per API version
│   ├── Middleware/          new  Global middleware and JSON-only replacements of framework middleware
│   ├── Requests/Api/V1/     new  One Form Request per endpoint that takes input: authorization + validation
│   └── Resources/           new  Laravel 13 JsonApiResource classes
├── Models/
│   └── Concerns/            new  Traits for behaviour several models share
├── Observers/               new  Side effects of model changes, such as the audit log
├── Policies/                new  Every authorization decision
├── Providers/                    One AppServiceProvider, split into small configure…() methods
├── Rules/                   new  Validation rules Laravel doesn't have
└── Services/                new  List, create, update and delete a resource, one Service per resource
docs/                        new  This document, the business rules and the AI prompt
stubs/                       new  The stub used by `php artisan make:service`
tests/
├── Arch/                    new  Architecture tests: the conventions, enforced
├── Feature/                      Tests that boot Laravel and use the database, mirroring app/
└── Unit/                         Tests of plain classes, without Laravel
.ai/rules/                   new  Path-scoped project rules for AI assistants
```

### The life of a request

```
HTTP request
  │
  ├─ global middleware ........ trusted hosts, security headers, usage log         bootstrap/app.php
  ├─ route middleware ......... throttle:api → auth:sanctum → verified → throttle:writes (+ stricter buckets)
  ├─ route model binding ...... unknown id → 404
  ├─ Form Request ............. authorize() asks the Policy → rules() validate → payload() builds a DTO
  ├─ Controller ............... calls one Service method (list, create, update, delete) or one Action (the rest)
  ├─ Service or Action ........ transaction, locks, business rules, Eloquent
  │     └─ model events ....... Observers write the audit log and the history
  └─ JsonApiResource .......... the JSON:API document
        (any exception on the way → bootstrap/app.php renders a JSON:API error document)
```

Each layer has one job, and architecture tests ([section 14.5](#145-architecture-tests)) stop a layer from doing another's.

---

## 3. Foundation

### 3.1 An API only, with no frontend

**Decision.** The application is a JSON API and nothing else. Vite, Tailwind, npm and the Blade welcome page were removed. `resources/views` is empty. A website or mobile app that uses the API is a separate project, like the Quottos website: it's served at `https://quottos.com` and calls the API at `https://api.quottos.com`.

**Why.** An API and a user interface change for different reasons, at different speeds, and are often built by different people. Keeping the UI out keeps the API repository small, and forces every feature to exist as an endpoint first.

**Advantages.**
- No Node.js toolchain: `composer install` is all a developer or a server needs.
- No frontend build in CI or in deployments.
- No mixed concerns: no sessions, cookies, CSRF or redirects to reason about.

**Disadvantages.**
- No admin panel: admins work through the API (or a client built later).
- Emails can't link to pages, so they carry tokens and endpoints instead ([section 7.4](#74-email-verification-and-password-reset-without-pages)).

**Where.** `composer.json` (no `npm` in the `setup` and `dev` scripts), `.github/dependabot.yml` (no npm ecosystem), empty `resources/views`.

### 3.2 PHP 8.5 and Laravel 13, always on the latest versions

**Decision.** The project requires PHP 8.5 (`"php": "^8.5"`), runs on the latest Laravel 13, and keeps every direct dependency on its latest version.

**Why.** A learning project should show the current way to write Laravel. Features this codebase relies on are recent: `JsonApiResource` (Laravel 13), PHP attributes such as `#[Scope]`, `#[UseFactory]`, `#[ObservedBy]` and `#[Signature]`, typed class constants (`public const int CONTENT_QUOTA`), and Pest 5.

**Advantages.**
- Security fixes and framework features arrive as soon as they are released.
- Small, frequent updates are easy. Large, rare ones are not.

**Disadvantages.**
- A server must run PHP 8.5, which not every host offers yet.
- Updating often means sometimes adapting the code to a change in a dependency.

See [section 15.4](#154-dependencies-always-latest-with-caret-constraints) for how updates are done.

### 3.3 Versioned routes under /v1

**Decision.** Every endpoint lives under `/v1`, without Laravel's usual `/api` prefix: `bootstrap/app.php` passes `apiPrefix: ''` to `withRouting()`. Controllers and Form Requests live in `Api\V1` namespaces (`app/Http/Controllers/Api/V1`, `app/Http/Requests/Api/V1`).

**Why.** The application is only an API and is served on its own subdomain, `https://api.quottos.com`, so an `/api` prefix would say the same thing twice. Clients can't all upgrade at the same time. When a breaking change is needed, a `v2` can live next to `v1` with its own controllers and requests, while models, services and policies are shared.

**Advantages.**
- Breaking changes have a clear place to go.
- The version is visible in every URL and in the documentation.

**Disadvantages.**
- The `V1` folder is noise while there is only one version.
- A second version would duplicate controllers and requests (but not the business logic in the services).

**Example.**

```php
// routes/api.php: bootstrap/app.php sets apiPrefix to '', so this file has no /api prefix
Route::prefix('v1')->group(function () {
    Route::apiResource('posts', PostController::class);
});
```

### 3.4 The root URL describes the API

**Decision.** `GET /` answers a small JSON:API document with the API's name and version and links to the API, its documentation and its OpenAPI document. The route skips the `web` middleware group.

```json
{
    "meta": { "name": "Quottos API", "version": "v1" },
    "links": {
        "self": "http://localhost:8000",
        "api": "http://localhost:8000/v1",
        "docs": "http://localhost:8000/docs/api",
        "openapi": "http://localhost:8000/docs/api.json"
    }
}
```

**Why.** Someone who opens the base URL in a browser, or a client exploring the API, should find their way to the documentation. Skipping `web` means no session or cookie is started for it.

**Advantages.** Discoverable, cheap, and consistent with the rest of the API (JSON, no HTML).

**Disadvantages.** None worth noting. The landing page is the separate website, `https://quottos.com`.

**Where.** `app/Http/Controllers/HomeController.php`, `routes/web.php`.

### 3.5 SQLite locally and in the tests, MySQL in production

**Decision.** SQLite is the database in development and in the tests. Production runs on MySQL ([Laravel MySQL](https://laravel.com/cloud/docs/resources/databases/laravel-mysql), on Laravel Cloud). The code doesn't know which one it runs on: it uses Eloquent and the query builder, and its only raw SQL is `lower(name)`, in a validation rule and a unique index, which both engines support. The SQLite connection runs in WAL mode, and its transactions use the `IMMEDIATE` mode (`config/database.php`). The MySQL connection is Laravel's default.

**Why SQLite locally.** It needs no server: `composer setup` creates the database file, so a contributor has nothing to install or configure.

Nearly every request writes something: a row in the usage log, the token's last use, a quote serve. In SQLite's default journal, a write blocks every read, so those small writes would keep making every other request wait. In WAL (write-ahead logging) mode, a write goes to a separate `-wal` file first and is merged into the database later, so reads go on while it runs. Writes still take turns: a write waits up to 5 seconds (`busy_timeout`) for the lock before it fails. `synchronous` is `NORMAL`, which is safe in WAL mode and faster than the default `FULL`.

SQLite has one more important difference: it ignores `lockForUpdate()`. A transaction that reads a row, checks something and then writes could act on a stale read when another request writes in between. In `IMMEDIATE` mode, a transaction takes the database's write lock as soon as it begins, so such transactions run one after the other.

**Why MySQL in production.** Laravel Cloud's filesystem is ephemeral: every deploy resets it, and each replica has its own. An SQLite file would lose its data on every deploy and couldn't be shared by several replicas, which is why Laravel Cloud doesn't support SQLite in production. Laravel MySQL is a managed database that every replica shares, with automated backups, and on it the `lockForUpdate()` calls lock rows as written ([section 6.1](#61-transactions-locks-and-re-reading)).

**Advantages.**
- Zero setup for contributors: no database server, no credentials.
- Production gets a managed database that survives deploys, is shared by every replica, and is backed up.
- Locally, reads never wait for a write.

**Disadvantages.**
- The tests don't run on the production engine, so a difference between SQLite and MySQL can pass every test and fail in production. One did: a migration dropped an index with a raw `DROP INDEX`, which only SQLite accepts, and failed the first MySQL deploy. That's why migrations use Blueprint wherever it can express the change ([section 6.4](#64-migrations)).
- Text comparisons differ. MySQL compares with the column's collation, Laravel's default `utf8mb4_unicode_ci`, which ignores case and accents, so `Café` and `Cafe` are the same name in production. SQLite's `lower()` only lowercases ASCII letters, so locally `ÉMILE` and `émile` are two different names.
- Locally, SQLite takes one writer at a time, and `IMMEDIATE` makes every transaction take the write lock, even one that ends up only reading.
- WAL keeps two more files next to the database (`-wal` and `-shm`), so PHP must be able to write to its folder. WAL doesn't work on a network filesystem: set `DB_JOURNAL_MODE=delete` there.

**Example.**

```php
// config/database.php
'sqlite' => [
    // ...
    'busy_timeout' => env('DB_BUSY_TIMEOUT', 5000), // Laravel leaves these three null
    'journal_mode' => env('DB_JOURNAL_MODE', 'wal'),
    'synchronous' => env('DB_SYNCHRONOUS', 'normal'),
    'transaction_mode' => 'IMMEDIATE', // the default is DEFERRED
],
```

### 3.6 No queue worker

**Decision.** Nothing is queued. Emails are sent during the request.

**Why.** A queue worker is one more process to deploy, supervise and monitor. At this API's scale, sending an email inline costs a few hundred milliseconds on a handful of endpoints (register, a new verification link, password reset).

**Advantages.** Simpler to run: `php artisan serve` locally, and in production an App cluster on Laravel Cloud with its scheduler on, without a worker cluster.

**Disadvantages.** A slow mail server slows those requests down. A failing one doesn't fail them: registering and asking for a password reset report the failure (`rescue()`) and answer as usual, because the account is already saved and the user can ask for a new email. Only `POST /auth/email/verification-notification`, whose whole job is sending, answers `500`. When that matters, making the notifications implement `ShouldQueue` and running a worker is a small change.

### 3.7 UUIDv7 primary keys

**Decision.** Every model uses `HasUuids`, which generates [UUIDv7](https://www.rfc-editor.org/rfc/rfc9562#name-uuid-version-7) keys. Every foreign key is a `foreignUuid`, Sanctum's token morph is a `uuidMorphs`, and route parameters are validated as UUIDs.

**Why.** Auto-increment ids leak information even when policies protect the records: how many users or records exist, how fast they grow, and which ids to try next. UUIDv7 keys start with a timestamp, so they stay sortable by creation time and index-friendly, unlike random UUIDv4 keys.

**Advantages.**
- Ids reveal nothing and can't be guessed.
- Ids can be generated before a row is saved.
- Sorting by id follows creation order, which makes `id` a good tie-breaker when sorting.

**Disadvantages.**
- Longer URLs and bigger indexes than integers.
- Harder to read and type when debugging.
- Changing key types after the first deployment is painful. Here it was free, because nothing had been deployed yet.

**Example.**

```php
// A migration
$table->uuid('id')->primary();
$table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();

// The model
final class Post extends Model
{
    use HasUuids;
}
```

**Where.** Every model, every migration. `tests/Arch/ModelsTest.php` fails if a model forgets `HasUuids`.

---

## 4. The request layers

### 4.1 Routes

**Decision.**
- Resources are declared with `Route::apiResource()` and `Route::apiSingleton()`, and every route has a name.
- Middleware is applied by groups: `auth:sanctum`, `verified` and the rate limiters ([section 9.1](#91-named-rate-limiters)).
- Authorization never happens in route middleware (`can:`): it's done in the Form Request or the controller ([section 8](#8-authorization)).

**Why.** Groups make the access level of each route visible in one place. Named routes let tests and code build URLs with `route()` instead of hard-coding paths.

**Advantages.** `routes/api.php` reads as a table of contents of the API, sorted by access level.

**Disadvantages.** A route added to the wrong group gets the wrong protection. That's why tests walk every route and check its middleware ([section 14.6](#146-tests-that-protect-every-route)).

**Where.** `routes/api.php`.

### 4.2 Form Requests: authorization, validation and a DTO

**Decision.** Every endpoint that takes input has its own `final` Form Request in `app/Http/Requests/Api/V1/<Resource>/`. It does three things:

1. `authorize()` asks the Policy whether the user may do this;
2. `rules()` validates the input;
3. `payload()` turns the validated data into a DTO for the Service.

List endpoints have an `Index<Resource>Request` that validates `page`, `per_page`, the `filter[…]` values, `sort` and `include`, and has a `perPage()` method (15 by default, 100 at most).

**Why.** The controller receives a request that is already authorized and valid, so it has nothing left to check. Validation rules live next to the endpoint they protect.

**Advantages.**
- Controllers stay a few lines long.
- Invalid or unauthorized requests stop before any business code runs.
- Scramble reads the rules to document the request body and query parameters.

**Disadvantages.** One more class per endpoint, even for small ones.

**Example.**

```php
final class StorePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Post::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
        ];
    }

    public function payload(): StorePostDto
    {
        return StorePostDto::fromArray($this->validated());
    }
}
```

Two more habits:

- When a policy answers with a `Response` (for example `Response::denyAsNotFound()`), `authorize()` returns `Gate::inspect(…)` instead of a boolean. A boolean would turn every refusal into a `403`, and the `404` that hides a private record would be lost.
- Form Requests that accept an `email` lowercase it in `prepareForValidation()`, so `Jane@Example.com` and `jane@example.com` are one account.

**Where.** `app/Http/Requests/Api/V1`. Each rule of an Index request has a one-line PHPDoc, because Scramble publishes it as the parameter's description.

### 4.3 DTOs between the request and the service

**Decision.** Validated input travels from the Form Request to the Service, or to the Action, as a DTO: a `final readonly` class in `app/Dtos/<Resource>/`, implementing `Arrayable`, with a `fromArray()` named constructor and a `toArray()` that returns the columns to save. In Update DTOs, `null` means "not sent".

**Why.** An array of validated data says nothing about its shape: a typo in a key is a silent bug. A DTO has typed, named properties that the IDE and static analysis check. Update requests are partial, so the DTO must tell "not sent" (keep the value) from "sent empty".

**Advantages.**
- Typed input for services, checked by Larastan.
- Services can be called from anywhere (a command, a test) with a DTO, without an HTTP request.
- The "not sent" versus "empty" difference is handled once, in `fromArray()`.

**Disadvantages.**
- One more class per write endpoint.
- No automatic mapping: `fromArray()` and `toArray()` are written by hand. (A package such as `spatie/laravel-data` would do it, at the cost of a dependency and its conventions.)

**Example.**

```php
/**
 * @implements Arrayable<string, mixed>
 */
final readonly class UpdatePostDto implements Arrayable
{
    public function __construct(
        public ?string $title = null,
        public ?array $tagIds = null, // null: not sent, keep the tags. []: remove them all.
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            title: $data['title'] ?? null,
            tagIds: array_key_exists('tags', $data) ? array_values($data['tags']) : null,
        );
    }

    /** The columns to save: what wasn't sent is left out, so it keeps its value. */
    public function toArray(): array
    {
        return array_filter(['title' => $this->title], fn (mixed $value): bool => $value !== null);
    }
}
```

**Where.** `app/Dtos`. `tests/Arch/DtosTest.php` checks that DTOs are final, readonly and `Arrayable`, and that only Form Requests and Services use them. `tests/Unit/Dtos` tests each one without booting Laravel.

### 4.4 Thin, final controllers with resource methods only

**Decision.** Controllers are `final`, receive their Service or their Action through constructor injection (`private readonly`), and each action does at most three things: authorize (when there is no Form Request), call one Service method or one Action, and return a JSON:API resource or `204 No Content`. A resource controller calls its Service; a controller for a specific operation calls an Action ([section 4.6](#46-actions-for-specific-operations)). They only use resource method names: `index`, `show`, `store`, `update` and `destroy`.

An action that isn't CRUD gets **its own controller, named after a noun**:

| Action | Instead of | Controller |
| --- | --- | --- |
| Log in / log out | `AuthController@login`, `@logout` | `AccessTokenController@store`, `@destroy` |
| Log out everywhere | `AuthController@logoutAll` | `AllAccessTokensController@destroy` |
| Register | `AuthController@register` | `RegisteredUserController@store` |
| Approve or reject a record | `PostController@moderate` | `PostModerationController@update`, on `Route::apiSingleton('posts.moderation', …)` |

**Why.** When every controller only has the five resource methods, the routes stay predictable and no controller grows into a list of unrelated actions. This approach is often called ["cruddy by design"](https://www.youtube.com/watch?v=MF0jFKvS4SI).

**Advantages.**
- Every controller is short and does one thing.
- Business logic can't hide in controllers: there's nowhere to put it.
- Finding the code for an endpoint is mechanical: route → controller → service.

**Disadvantages.**
- More controller files, some of them with a single method.
- Naming the noun behind a verb ("moderation", "access token") takes some thought.

**Example.**

```php
final class PostController extends Controller
{
    public function __construct(
        private readonly PostService $postService
    ) {}

    /**
     * Create a post.
     *
     * An account can own at most 1000 posts: past that, creating one answers 409.
     */
    public function store(StorePostRequest $request): PostResource
    {
        $post = $this->postService->create($request->user(), $request->payload());

        /** @status 201 */
        return new PostResource($post);
    }

    /**
     * Delete a post.
     */
    public function destroy(Post $post): Response
    {
        Gate::authorize('delete', $post);

        $this->postService->delete($post);

        return response()->noContent();
    }
}
```

The PHPDoc of each action is the public API documentation ([section 12](#12-api-documentation)).

**Where.** `app/Http/Controllers/Api/V1`. `tests/Arch/Http/ControllersTest.php` checks that they are final and never use the `DB` facade, and Pest's Laravel preset checks that they only have resource methods.

### 4.5 One Service per resource, and no repositories

**Decision.** Each resource has one `final` Service, at `app/Services/<Resource>/<Resource>Service.php`, that holds its base operations and nothing else: listing (`paginate()`), `create()`, `update()` and `delete()`, with their business rules, transactions and Eloquent queries. Any other operation is an Action ([section 4.6](#46-actions-for-specific-operations)). Only the resource's controllers call the Service. Services receive the acting user as an argument and never read `auth()`. There is **no repository layer**. Query pieces that are reused become model scopes.

**Why services.** Creating, updating and deleting a resource share its rules ("an account can't own more than N records", "the last admin can't be deleted"). Putting them in a Service means one place to read, change and test them, and keeps the controllers thin. Limiting a Service to the base operations keeps every Service the same shape, so a reader knows what is in it without opening it.

**Why the user is an argument.** A Service that reads `auth()` depends on the logged-in user without saying so. Passing the user makes the dependency visible and lets a test call the Service for any user.

**Why no repositories.** The project used to have a Repository under every Service. It was removed because the pattern doesn't fit Eloquent:

- **Eloquent is Active Record.** A model already loads and saves itself: `Post::query()`, `$post->save()`, `$post->comments()->exists()`. The Repository pattern comes from Data Mapper ORMs such as Doctrine, where an entity can't load or save itself. On top of Eloquent, a repository hides nothing: it returns the same models and paginators, which can still lazy-load, save or delete. Most repository methods only forwarded one call.
- **Laravel queries the database in many places by design**, outside any repository: route model binding, `Rule::exists()` and `Rule::unique()` in validation, model events and traits, Sanctum resolving the user and the token, policies receiving models, and Spatie Query Builder reading `filter`, `sort` and `include` from the request. Sending every query through a repository would mean switching these features off.
- **The promised gains never showed up.** Eloquent isn't going to be replaced by another storage, and the tests run against a real database, so no test ever mocked a repository.

A class behind an interface still makes sense for data that doesn't come from Eloquent, such as an external API.

**Advantages.**
- One place for each resource's rules, used by every caller.
- Less code: no forwarding layer.
- Laravel's features (route model binding, validation rules, Query Builder) work as documented.

**Disadvantages.**
- Two kinds of classes hold business rules, so each new piece of work needs the question "is this a base operation of a resource?" answered first. Section 4.6 gives the rule.
- Services depend on Eloquent directly, so changing the ORM would touch them. That's a deliberate trade.

**Example.**

```php
final class PostService
{
    /**
     * @throws ContentQuotaExceededException
     */
    public function create(User $owner, StorePostDto $payload): Post
    {
        return DB::transaction(function () use ($owner, $payload): Post {
            User::query()->whereKey($owner->getKey())->lockForUpdate()->first();

            if ($owner->hasReachedContentQuota()) {
                throw ContentQuotaExceededException::reached();
            }

            return Post::query()->create($payload->toArray());
        });
    }
}
```

`php artisan make:service Post/PostService` creates the file from `stubs/service.stub` ([section 11.2](#112-a-generator-for-services)).

**Where.** `app/Services`. `tests/Arch/ServicesTest.php` checks that services are final, are only used by controllers, never use `auth()` or the `Auth` facade, and that no class ends with `Repository`.

### 4.6 Actions for specific operations

**Decision.** Everything that isn't a base operation of a resource is an Action: a `final` class at `app/Actions/<Domain>/<Verb><Noun>.php` with one public `handle()` method that does one named operation.

The question to ask is **"is this listing, creating, updating or deleting a resource?"**

| The work | Where it goes | Examples |
| --- | --- | --- |
| List, create, update or delete a resource | A method of the resource's Service | `PostService::paginate()`, `create()`, `update()`, `delete()` |
| Anything else: one specific operation | An Action | `ModeratePost`, `LogInUser`, `ResetPassword`, `PromoteUserToAdmin`, `PruneLogs` |

So a Service never has more than those methods, and each Action's name says what it does. Authentication has no Service at all: registering, logging in, resetting a password are each one Action.

Who calls what:

- A **resource controller** (`PostController`) calls its **Service**.
- A **controller for a specific operation** (`PostModerationController`, `AccessTokenController`) calls an **Action**.
- **Commands, jobs and middleware** call **Actions**. The scheduler runs commands, so it reaches Actions through them.
- Services and Actions **never call each other**. A rule both need lives on the model (a method such as `$user->isAdmin()`, or a scope), where both can reach it.

**Why.** A Service that also moderates, serves a random record and restores accounts is a list of unrelated methods, and nobody can say what belongs in it. With the split, a Service is predictable (the same four methods for every resource) and an operation is easy to find: its class is named after it. An Action takes plain arguments, returns what its caller reports (the record, the rows deleted, whether a user was promoted), and can be called from a controller, a command, a job or a test.

Actions are also preferred over Laravel's `Prunable` models and `model:prune`: an Action can delete in chunks, return what it deleted for the command to report, and work on tables that aren't models (like Sanctum's tokens through the broker).

**Where the database is read and written.** Writes happen in Services and Actions only. Controllers, commands and middleware never write: the usage log middleware gathers what to log and hands it to the `RecordApiUsage` action. There is one named exception: **observers** write the audit log and the moderation history, because those rows are side effects of a model changing, whoever changed it ([section 10.2](#102-an-append-only-audit-log-written-by-observers)).

Reads also happen where Laravel puts them: route model binding, validation rules (`Rule::exists()`, `Rule::unique()`, the custom rules), policies, Sanctum resolving the token, and model methods and scopes (`$user->ownedContentCount()`), which is how a Service, an Action and a Policy share a rule.

**Advantages.**
- Every Service looks the same, and every operation has a name.
- Controllers, commands and middleware stay thin and testable.
- One class, one job, one test file.

**Disadvantages.**
- More classes: each operation is its own file.
- An endpoint and a command that change the same thing each have their own code (`PATCH /users/{user}` and `app:make-admin` both set `is_admin`), and a rule they share must move to the model.
- Nothing in the class name marks an Action, so no test can catch an Action-like class placed outside `app/Actions`.

**Example.**

```php
final class PruneLogs
{
    public function __construct(
        private readonly int $chunkSize = 1000,
    ) {}

    /** @return int the number of rows deleted */
    public function handle(CarbonInterface $createdBefore): int
    {
        $deleted = 0;

        do {
            $deletedInChunk = ApiRequestLog::query()
                ->where('created_at', '<', $createdBefore)
                ->limit($this->chunkSize)
                ->delete();

            $deleted += $deletedInChunk;
        } while ($deletedInChunk === $this->chunkSize);

        return $deleted;
    }
}
```

Deleting a chunk at a time keeps each statement short, so no statement holds the database's locks for long (SQLite's write lock locally, MySQL's row locks in production) and the API's own writes run between the chunks.

**Where.** `app/Actions`. Create one with `php artisan make:class Actions/<Domain>/<Name>`. `tests/Arch/ActionsTest.php` checks that actions are final, have `handle()` and are only used by controllers, middleware, commands and jobs. `tests/Arch/Http/MiddlewareTest.php` and `tests/Arch/Console/CommandsTest.php` forbid models and the `DB` facade in middleware and commands.

### 4.7 Models

**Decision.**
- Every model uses `HasUuids` ([section 3.7](#37-uuidv7-primary-keys)).
- Mass assignment is declared with `protected $fillable` and `$hidden` arrays, not with the `#[Fillable]` and `#[Hidden]` attributes.
- Factories are linked with `#[UseFactory(PostFactory::class)]` on the model and `#[UseModel(Post::class)]` on the factory. Observers are attached with `#[ObservedBy]`.
- Scopes are protected methods with the `#[Scope]` attribute.
- Every query on a model class starts with `Model::query()`: `Post::query()->where(…)`, `Post::query()->create(…)`, never a static shortcut such as `Post::where(…)`, `Post::find(…)`, `Post::create(…)` or `Post::all()`. This applies everywhere: the application, the seeders and the tests. A query that starts from a record goes through its relationship method (`$post->comments()->exists()`), which is just as visible.
- Reads and writes go through Eloquent, never `->toBase()` or a table name. Bulk `update()`, `delete()` and `restore()` run on a model query, inside `Model::withoutTimestamps()` when `updated_at` must not change, and validation rules take the model class (`Rule::exists(Post::class, 'id')`). The `DB` facade is kept for what Eloquent has no API for: `DB::transaction()`, the `password_reset_tokens` table, which has no model, the health check's `select 1`, and migrations. The one raw fragment, `lower(name)`, is a `whereRaw()` on an Eloquent query, because it must match the unique index exactly.
- Models have `@property` PHPDocs for every column, for static analysis.
- Models are `final`, except `User`.

**Why.**
- `$fillable` arrays put the whole list of assignable columns in one visible place. They are also what the rest of the ecosystem expects (packages, tutorials).
- `Model::query()` makes the start of a query explicit, so a reader sees at once where the code talks to the database. It also gives the IDE and Larastan the right return type, and avoids the magic static calls.
- A query built on the model takes its table, connection, global scopes (soft deletes) and timestamps from the model, so it can't forget them, and a rule that names the model follows a renamed table. Migrations are the exception: they run against the schema of their date, while a model describes today's, so they use `DB::table()` and Blueprint.
- `#[Scope]` methods are the Laravel 12+ way to declare scopes, without the `scope` prefix.

**Advantages.** Consistent, typed models that static analysis understands.

**Disadvantages.** Some of these are style choices that are still debated (the attributes versus the arrays). The point is to pick one and enforce it.

**Example.**

```php
/**
 * @property string $id
 * @property string $title
 * @property string|null $created_by
 */
#[ObservedBy(ContentAuditObserver::class)]
#[UseFactory(PostFactory::class)]
final class Post extends Model
{
    use HasCreator;

    /** @use HasFactory<PostFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
    ];

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }
}

Post::query()->published()->paginate();
```

**Where.** `app/Models`. `tests/Arch/ModelsTest.php` checks the UUIDs, forbids the `#[Fillable]` and `#[Hidden]` attributes, and reads every PHP file in `app`, `database`, `routes` and `tests` to fail on a static query shortcut. `.ai/rules/app.md` records the `Model::query()` rule.

### 4.8 Model concerns for shared behaviour

**Decision.** Behaviour that several models share is a trait in `app/Models/Concerns`, booted with Laravel's `boot<Trait>()` and `initialize<Trait>()` conventions:

| Concern | What it gives a model |
| --- | --- |
| `HasCreator` | A `created_by` column filled with the logged-in user on creation, a `creator()` relationship, `isOwnedBy($user)` and an `ownedBy($user)` scope |
| `HasModeration` | A status, a revision, the methods to change them, scopes, and a history written by an observer |
| `HasUniqueSlug` | A slug made from another column on creation, kept stable on updates, unique within a group of columns |

**Why.** Ownership or slugs are the same logic for every model that has them. Writing it once removes copies that drift apart, and the trait's name tells the reader what the model can do.

**Advantages.**
- One implementation, tested once (`tests/Feature/Models/Concerns`).
- Models read as a list of capabilities: `use HasCreator, HasModeration, HasUuids`.

**Disadvantages.**
- Behaviour hidden in model events can surprise: saving a model does more than save it. The PHPDoc of each concern says exactly what it does.
- `HasCreator` reads the logged-in user. That's the one place outside a request that knows about authentication, which is why Services may still pass the owner explicitly.

**Where.** `app/Models/Concerns`. `tests/Arch/ModelsTest.php` checks that everything in that folder is a trait.

### 4.9 Enums and custom validation rules

**Decision.** Fixed sets of values are string-backed enums in `app/Enums`, with TitleCase cases (`Pending = 'pending'`). Models cast them, and Form Requests validate them with `Rule::enum()`. Validation Laravel doesn't have is a `final` class in `app/Rules` that implements `ValidationRule`.

**Why.** An enum gives the IDE and static analysis the list of valid values, and one place to document each of them. A rule class can be reused and tested on its own.

**Example.** `UniqueNameForOwner` checks that a name is unique per owner, ignoring case, which `Rule::unique()` can't do because it always compares exactly. A unique `(created_by, lower(name))` index backs it in the database ([section 6.2](#62-unique-indexes-as-the-last-guard)).

**Where.** `app/Enums`, `app/Rules`. `tests/Arch/RulesTest.php` checks that rules are final and implement `ValidationRule`.

---

## 5. Responses and errors

### 5.1 Plain JSON in, JSON:API out

**Decision.** Requests are plain JSON objects. Responses follow the [JSON:API](https://jsonapi.org/) specification, through Laravel 13's `JsonApiResource`.

| | Format | Example |
| --- | --- | --- |
| Request | Plain JSON | `{"title": "Hello"}` |
| Response | JSON:API | `{"data": {"id": "…", "type": "posts", "attributes": {"title": "Hello"}}}` |

**Why.** JSON:API gives responses a well-known shape: `data`, `id`, `type`, `attributes`, `relationships`, `included`, `links`, `meta`, and standard query parameters for includes and sparse fieldsets. Laravel 13 supports it natively for responses, but not for requests, and full JSON:API request documents are verbose for clients. Plain JSON in, JSON:API out uses what the framework supports.

**Advantages.**
- Clients and tools that know JSON:API understand the responses.
- Includes (`?include=author`) and sparse fieldsets (`?fields[posts]=title`) come for free.

**Disadvantages.**
- It isn't strict JSON:API, since requests aren't JSON:API documents.
- Responses are more verbose than a flat JSON object.

### 5.2 JsonApiResource classes

**Decision.** Every response goes through a resource that extends `Illuminate\Http\Resources\JsonApi\JsonApiResource`. Relationships are declared in `$relationships`, attributes in `toAttributes()`. Three settings complete it:

- `JsonApiResource::maxRelationshipDepth(1)` in `AppServiceProvider`: `include` follows one level only.
- An attribute only some viewers may see is wrapped in `$this->when($request->user()?->can('view', $this->resource), …)`, so the Policy decides.
- A resource whose relationships were loaded on purpose calls `includePreviouslyLoadedRelationships()`.

**Why.** Returning a model or an array would leak every column and make the shape depend on the database. A resource is the API's contract.

The depth limit closes a hole: the lists check their includes with Query Builder, but the show endpoints leave `include` to the resource, which would follow a nested path such as `author.posts`. The policies only check the record being shown, so a nested include could show related records the user may not see.

**Advantages.** The response shape is explicit, versioned with the code, and documented by Scramble.

**Disadvantages.** Nested includes aren't available.

**Example.**

```php
class PostResource extends JsonApiResource
{
    public $relationships = [
        'author' => AuthorResource::class,
    ];

    public function toAttributes(Request $request): array
    {
        return [
            'title',          // read from the model
            'created_at',
        ];
    }
}
```

**Where.** `app/Http/Resources`. `tests/Arch/Http/ResourcesTest.php` checks that every resource is a `JsonApiResource`.

### 5.3 Lists with Spatie Query Builder

**Decision.** List endpoints use [Spatie Laravel Query Builder](https://spatie.be/docs/laravel-query-builder) in the Service, with whitelisted filters, sorts and includes, a default sort with a tie-breaker, and pagination that keeps the query string.

```php
return QueryBuilder::for(Post::query()->visibleTo($user))
    ->allowedFilters(
        AllowedFilter::exact('author', 'author_id'),
        AllowedFilter::partial('search', 'title')->delimiter(''),
    )
    ->allowedSorts('created_at', 'title')
    ->defaultSort('-created_at', '-id')
    ->allowedIncludes(AllowedInclude::relationship('author'))
    ->paginate($perPage)
    ->withQueryString();
```

**Why.**
- Whitelisting means a client can't filter or sort on a column that isn't meant to be public. An unknown name answers `400`.
- `-id` as a second sort makes the order deterministic when two rows share a `created_at`, so a record never appears on two pages.
- Includes are eager loaded, so a list never loads relationships one row at a time (no N+1 queries).
- `->delimiter('')` stops Query Builder from splitting a search text on commas.
- `withQueryString()` keeps the filters in the `next` and `prev` links.

The Index Form Request validates the *values* (`per_page` between 1 and 100, ids are UUIDs), and Query Builder checks the *names*.

One adjustment: `AppServiceProvider::configureQueryBuilder()` hides the `fields` parameter from Query Builder, because `JsonApiResource` applies sparse fieldsets itself, while Query Builder would turn them into a `select` and reject them next to an `include`.

**Advantages.** Filtering, sorting and including with very little code, in the JSON:API query style.

**Disadvantages.** One more dependency, and its conventions to learn.

**Where.** The `paginate()` method of each Service.

### 5.4 One error format, rendered in one place

**Decision.** Every error under `/v1` is a JSON:API error document, whatever the `Accept` header says, and it's built in one place: the `respond()` hook in `bootstrap/app.php`.

```json
{
    "errors": [
        {
            "status": "422",
            "title": "Unprocessable Content",
            "detail": "The title field is required.",
            "source": { "pointer": "/title" }
        }
    ]
}
```

- A `422` has one error per message. `source.pointer` names a body field as a JSON pointer (`/tags/0`), and `source.parameter` a query parameter of a GET request (`filter[tag]`).
- Every `404` says `Resource not found.`, so the message never names a model class, and never tells a private record apart from a missing one.
- With `APP_DEBUG` on, `meta` holds the exception, file, line and trace.
- Laravel renders the response first, so the status code and headers (`Retry-After`, `Allow`) are kept.

**Why.** Clients should parse one error shape, never an HTML page or a redirect. Laravel's default is `{message, errors}` for JSON and an HTML page otherwise. Rendering errors in one hook means controllers and services never build error JSON: they throw, and the hook formats.

**Advantages.**
- One format for validation, authorization, not found, conflicts, rate limits and server errors.
- Requests without `Accept: application/json` still get JSON.

**Disadvantages.**
- Laravel's test helper `assertJsonValidationErrors()` can't read this format, so the tests use their own macro ([section 14.4](#144-test-helpers)).

**Where.** `bootstrap/app.php`, tested in `tests/Feature/Bootstrap/AppTest.php` and `tests/Feature/Contracts/ApiContractTest.php`.

### 5.5 Domain exceptions that carry their status

**Decision.** An error the client must see with a specific status is a `final` class in `app/Exceptions` that extends the matching Symfony HTTP exception, built with a named constructor. It has no `render()` method.

```php
final class ResourceInUseException extends ConflictHttpException
{
    public static function stillHas(Model $resource, string $dependents): self
    {
        $resourceName = Str::snake(class_basename($resource), ' ');

        return new self("This {$resourceName} cannot be deleted while it still has {$dependents}.");
    }
}

throw ResourceInUseException::stillHas($tag, 'posts'); // → 409, "This tag cannot be deleted while it still has posts."
```

**Why.** Extending `ConflictHttpException` gives the status (`409`) for free, and Laravel doesn't report HTTP exceptions as bugs. Named constructors keep messages consistent and make the throwing code read like a sentence.

**Advantages.** No custom rendering code, and one place for each message.

**Disadvantages.** The exceptions are tied to HTTP. That's acceptable because Services, and the Actions that throw them (moderation), are only called by controllers. The Actions that commands call don't throw them.

### 5.6 Status codes

| Code | When |
| --- | --- |
| `200` | A read or an update |
| `201` | A create (`/** @status 201 */` tells Scramble) |
| `204` | A delete, a logout, an action with nothing to return. Never a `{"message": …}` body |
| `400` | A filter, sort or include that isn't allowed |
| `401` | No token, or an invalid one |
| `403` | The user may not do this, or hasn't verified their email |
| `404` | It doesn't exist, or the user may not know it exists |
| `409` | The request conflicts with the data (a business rule) |
| `422` | Validation failed |
| `429` | Too many requests, with `Retry-After` |

---

## 6. Data integrity and concurrency

### 6.1 Transactions, locks and re-reading

**Decision.** A Service method that reads, checks and then writes runs in `DB::transaction()`, locks what it checks with `lockForUpdate()`, and reads the record again inside the transaction instead of trusting the copy route model binding loaded.

```php
return DB::transaction(function () use ($post, $payload): Post {
    $post = Post::query()->whereKey($post->getKey())->lockForUpdate()->firstOrFail();

    if ($post->revision !== $payload->revision) {
        throw ConflictException::stale($post);
    }

    // ... change and save
});
```

**Why.** Two requests can check the same condition at the same time and both pass ("is there still an admin left?", "is this record still unchanged?"). The lock and the fresh read make the second request see the first one's result. In production, on MySQL, the locks work as written. On SQLite, locally and in the tests, `lockForUpdate()` does nothing, and the `IMMEDIATE` transaction mode does the same job ([section 3.5](#35-sqlite-locally-and-in-the-tests-mysql-in-production)).

**Advantages.** Race conditions are handled in the code, the same way on every database.

**Disadvantages.** Locks serialize requests on the locked rows: correct, but slower under heavy contention.

### 6.2 Unique indexes as the last guard

**Decision.** Every uniqueness rule is also a unique index in the database. When two requests pass validation at the same time and the second one hits the index, the Service catches `UniqueConstraintViolationException` and throws a `ValidationException` with the rule's own message, so the client gets a `422` instead of a `500`.

```php
try {
    return Tag::query()->create($payload->toArray());
} catch (UniqueConstraintViolationException) {
    throw ValidationException::withMessages([
        'name' => __('validation.unique', ['attribute' => 'name']),
    ]);
}
```

A uniqueness rule that Blueprint can't express, such as one that ignores case, is a raw statement in the migration, written so that both SQLite and MySQL accept it:

```php
DB::statement('CREATE UNIQUE INDEX tags_created_by_name_unique ON tags (created_by, (lower(name)))');
```

**Why.** Validation alone can't prevent duplicates: there is always a moment between the check and the insert. The database is the only place that can guarantee it.

**Advantages.** No duplicates, ever, and the client gets the same error either way.

**Disadvantages.** The rule is written twice, once in validation and once in the schema.

### 6.3 Strict models outside production

**Decision.** `Model::shouldBeStrict()` is on everywhere but in production.

**Why.** It throws on three silent bugs: lazy loading a relationship (an N+1 query in a loop), assigning an attribute that isn't fillable (silently dropped), and reading an attribute that wasn't selected (silently `null`). In production, it's off so that a missed case degrades performance instead of failing a request.

**Advantages.** These bugs fail the tests instead of reaching production.

**Disadvantages.** Code that relied on lazy loading must eager load explicitly.

**Where.** `AppServiceProvider::configureModels()`.

### 6.4 Migrations

**Decision.**
- Primary keys are `$table->uuid('id')->primary()`.
- Foreign keys are `foreignUuid(…)->constrained()` with an **explicit** on-delete action: `nullOnDelete()` for "who did it" columns such as `created_by`, and `restrictOnDelete()` or `cascadeOnDelete()` otherwise.
- Columns used in filters, joins and sorts get an index.
- Once a migration may have run somewhere, a change is a **new** migration, and a migration that changes the meaning of data also migrates the existing rows. Before the first deployment, the original migrations were edited in place (for example to switch to UUIDs).
- Migrations run on SQLite locally and on MySQL in production, so they use Blueprint wherever it can express the change, and a raw statement must work on both. Dropping an index is `$table->dropUnique('…')`, never a raw `DROP INDEX`, whose syntax differs between the two.

**Why.** Writing the on-delete action every time forces the question "what should happen to these rows?" instead of inheriting a default. Data migrations keep existing databases consistent with the new code.

**Disadvantages.** More verbose migrations.

**Where.** `database/migrations`.

### 6.5 Soft deletes, used sparingly

**Decision.** Soft deletes (`SoftDeletes`) are used only where restoring makes sense: accounts, and the content deleted with an account. Everything else is deleted permanently with `forceDelete()`. When an account is soft deleted, its content gets the account's own `deleted_at`, so restoring the account brings back exactly what was deleted with it.

**Why.** Soft deletes everywhere make every query, unique index and count harder to get right, and keep data the user asked to delete. They are worth it only where an undo is a real need.

**Advantages.** Simple data for everyday deletes, a safety net for accounts.

**Disadvantages.** Soft-deleted rows still count for unique indexes: a deleted account keeps its email address taken. Here that's intended.

---

## 7. Authentication

### 7.1 Sanctum personal access tokens, no sessions

**Decision.** Clients authenticate with [Sanctum](https://laravel.com/docs/sanctum) personal access tokens, sent as `Authorization: Bearer <token>`. The API uses no sessions, cookies or CSRF tokens. The token comes back in the `meta` of the user resource when registering or logging in. `config/sanctum.php` says so too: `guard` is empty, so Sanctum only reads the bearer token and never a session, and `routes` is `false`, so `/sanctum/csrf-cookie` doesn't exist.

**Why.** Bearer tokens work the same from a browser, a mobile app, a server or `curl`. Sanctum is Laravel's own, light, and stores tokens hashed in the database.

**Advantages.**
- Stateless: every request carries its credentials.
- A token can be revoked on its own, and a user can have one per device.

**Disadvantages.**
- A browser client has to store the token somewhere (memory, storage), with the risks that come with it. Sanctum's cookie-based SPA authentication is an alternative for a first-party website on the same domain, such as `quottos.com` for `api.quottos.com`.

### 7.2 Hand-written auth controllers, no starter kit

**Decision.** Registering, logging in, logging out, the current user, email verification and password reset are plain controllers, requests and one Action per operation (`RegisterUser`, `LogInUser`, `ResetPassword`, … in `app/Actions/Auth`), without Fortify, Breeze or Jetstream. There is no auth Service: none of these is a base operation of a resource.

**Why.** The starter kits are built around pages and sessions. An API needs a small subset of their features, and owning that code makes every step visible and testable.

**Advantages.** No hidden routes or behaviour, and every endpoint follows the same conventions as the rest of the API.

**Disadvantages.** More code to maintain, and security-sensitive code at that. Laravel's own building blocks are used wherever possible to limit that risk: the password broker, the `MustVerifyEmail` contract, signed URLs and the `hashed` cast.

### 7.3 Tokens that never expire

**Decision.** `sanctum.expiration` is `null`: tokens work until they're revoked. Logging out revokes the token sent, logging out everywhere revokes all of them, and changing or resetting the password or deleting the account revokes them all too.

**Why.** Expiring tokens need a refresh flow, which complicates every client. Revoking on the events that matter (password change, account deletion, an explicit logout) covers the important cases.

**Advantages.** Simple clients, no refresh tokens.

**Disadvantages.** A stolen token works until it's revoked. If that risk grows, setting `sanctum.expiration` (or giving tokens an `expires_at`) is enough: the daily `app:prune-expired-tokens` command already deletes expired tokens.

### 7.4 Email verification and password reset without pages

**Decision.** Both flows work entirely through the API:

- The verification email contains a **signed URL** to an API endpoint, which the client calls with `POST` and the user's token. The mail gives the link as text and says how to use it, instead of a button a mail client would open with a `GET`.
- The password reset email contains the **token** and the endpoint to send it to.
- `EnsureEmailIsVerified` replaces Laravel's `verified` middleware under the same alias. Laravel's version redirects to a notice page; this one always answers a JSON `403`.
- Every route behind `auth:sanctum` also has `verified`, except what an unverified account needs to verify itself.

**Why.** There are no pages to send users to. Laravel's notifications are customized in `AppServiceProvider` (`VerifyEmail::createUrlUsing()`, `VerifyEmail::toMailUsing()`, `ResetPassword::toMailUsing()`) instead of reimplemented.

**Advantages.** The flows work for any client, and use Laravel's own signing, expiry and throttling.

**Disadvantages.** A user must copy a link or a token into a client, the Quottos website included: the emails point to the API, not to pages of `quottos.com`.

### 7.5 401 and 403 instead of redirects

**Decision.** `$middleware->redirectGuestsTo(null)` makes `auth:sanctum` answer guests with a `401` instead of redirecting them to a `login` route that doesn't exist. Together with the error renderer ([section 5.4](#54-one-error-format-rendered-in-one-place)), no API route ever redirects.

**Where.** `bootstrap/app.php`.

---

## 8. Authorization

### 8.1 Every decision is a Policy

**Decision.** Every "may this user do this?" question is answered by a `final` Policy in `app/Policies`, auto-discovered by Laravel. Admins pass every check in `before()`. The Policy is asked in the Form Request's `authorize()` or, for actions without a Form Request, with `Gate::authorize()` at the top of the controller action. The `can:` middleware isn't used.

```php
final class PostPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->isAdmin() ? true : null; // null: ask the ability method
    }

    public function update(User $user, Post $post): Response
    {
        return $post->isOwnedBy($user) ? Response::allow() : Response::denyAsNotFound();
    }
}
```

**Why.** One place per model for every rule, testable on its own (`tests/Feature/Policies`). No inline `if ($user->isAdmin())` scattered around: an admin check is always `before()`.

**Advantages.** Authorization is consistent, discoverable and tested once.

**Disadvantages.** `before()` makes admins pass everything, so an ability admins must not have needs a different approach (none exists here).

### 8.2 404 for what the user may not know about

**Decision.** For private records, the policy denies other users with `Response::denyAsNotFound()`: they get the same `404` as for a record that doesn't exist. Lists apply the same rule with a scope (for example `visibleTo($user)`), so a record a user may not see never appears in a list either. When a user may see a record but not change it, the answer is `403`.

**Why.** A `403` confirms that the record exists, which is already a leak for private data. With UUIDs ([section 3.7](#37-uuidv7-primary-keys)) and uniform `404` messages ([section 5.4](#54-one-error-format-rendered-in-one-place)), nothing tells the two cases apart.

**Disadvantages.** A real permission problem looks like a missing record, which can confuse during development.

### 8.3 Visibility of attributes through the policy

**Decision.** When only some viewers may see an attribute (for example a user's email, visible to the user and admins only), the resource asks the policy: `$this->when($request->user()?->can('view', $this->resource), …)`. Endpoints that return a user before the request is authenticated (register, login) log the user in for that request with `Auth::setUser()`, so the policy sees them.

**Why.** The same rule (who may see this account) is then used everywhere, instead of flags passed to the resource.

---

## 9. Security hardening

### 9.1 Named rate limiters

**Decision.** Every limit is a named `RateLimiter::for()` limiter in `AppServiceProvider::configureRateLimiting()`, applied with `throttle:<name>`. Inline limits such as `throttle:5,1` aren't used.

| Limiter | Applies to | Limit |
| --- | --- | --- |
| `api` | Every API route (`$middleware->throttleApi()`) | 60 a minute per user, or per IP for guests |
| `writes` | Every route behind `auth:sanctum` | 30 a minute per user, for `POST`, `PUT`, `PATCH` and `DELETE` only |
| Stricter buckets | Endpoints that guess passwords, send emails or check signatures | 5 or 6 a minute, per IP, email + IP or user. `login`, `register` and `verification` add more limits (see below) |

A limiter can return several `Limit`s, and a request is refused as soon as one is reached. `login` counts per email + IP, per IP (so one IP can't spray a few passwords over every account) and per email (so guesses spread over many IPs stop too). `register` and `verification`, which send emails, add an hourly cap to their per-minute one. Each `Limit` in the array gets its own key prefix (`ip:`, `email:`, `hour:`, …): limits of one limiter with the same key would share one counter.

**Why.** Names document intent, let several routes share one bucket, and can be tested. The `writes` limiter lets safe methods through, so it can be applied to whole route groups, and a new write endpoint is limited without anyone thinking about it.

**Advantages.** Every route is protected, and the limits are in one file.

**Disadvantages.** The counters live in the cache store (the database by default), so with several replicas, the store must be one they all share, such as the MySQL database or Redis, never `file`: on Laravel Cloud, each replica has its own disk.

**Where.** `AppServiceProvider::configureRateLimiting()`. `tests/Feature/Bootstrap/AppTest.php` fails when a route misses `api` or `writes`.

### 9.2 Security headers on every response

**Decision.** The global `AddSecurityHeaders` middleware adds to every response, errors included:

| Header | Why |
| --- | --- |
| `X-Content-Type-Options: nosniff` | Browsers keep the declared JSON type instead of guessing a dangerous one |
| `Referrer-Policy: no-referrer` | A link followed from a response never sends its URL, which may hold a signature |
| `X-Frame-Options: DENY` | No response can be framed by another site |
| `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'` | JSON opened in a browser can't load or run anything. The HTML docs page doesn't get it, because it loads scripts from a CDN |
| `Strict-Transport-Security: max-age=31536000` | Over HTTPS only: browsers keep using HTTPS for a year |

**Why.** Global middleware runs for unknown routes and errors too, which route middleware wouldn't.

**Disadvantages.** These headers usually belong to the web server too. Setting them in the application makes them work everywhere the app runs, at the cost of being set twice in some setups.

The responses that carry an access token (logging in and registering) also get `Cache-Control: no-store`, from `UserResource::withResponse()`, so no browser or proxy keeps a copy of the token. Only those responses get it: the others hold nothing secret, and the header is set where the token is added.

### 9.3 URLs built from APP_URL, and trusted hosts

**Decision.** `AppServiceProvider::configureUrls()` builds every URL from `APP_URL`, its scheme included (`URL::forceRootUrl()`, `URL::forceScheme()`), and `$middleware->trustHosts()` makes the request's host checks answer `400` to a forged `Host` header. The health check `/up` is the exception and answers whatever the host, because Laravel Cloud probes each instance at its IP address (`Host: [2a05:…]`): without it, every deploy fails its startup check. `/up` builds nothing from the request's URL, so it has no host to forge.

**Why.** URLs in emails are built during a request. Built from the `Host` header, anyone could get a genuine password reset email sent that tells its recipient to send their token to another host.

**Disadvantages.** `APP_URL` must be exactly the URL the API is served at, or signatures won't match. The tests run with the host checks off, as Laravel turns them off there, so `tests/Feature/Bootstrap/AppTest.php` switches to production to check them.

**Behind a proxy.** `config/trustedproxy.php` reads `TRUSTED_PROXIES`: the IPs or CIDR ranges of the proxies in front of the app (a load balancer, Cloudflare), or `*`. Laravel's `TrustProxies` middleware then takes the client's IP and the scheme from their `X-Forwarded-*` headers. Without it, every client behind the proxy has the proxy's IP, so each per-IP rate limit is one bucket shared by everybody, and the app sees HTTP, so it sends no `Strict-Transport-Security`. It's empty by default: no proxy is trusted, so a client can't forge its IP. `tests/Feature/Config/TrustedProxyTest.php` checks both.

### 9.4 CORS for token clients

**Decision.** `config/cors.php` allows the origins in `CORS_ALLOWED_ORIGINS`, a comma-separated list such as `https://quottos.com,http://localhost:3000` (every origin, `*`, by default), with `supports_credentials` off. Its `paths` are `v1/*` instead of Laravel's `api/*`, since the routes have no `/api` prefix, and `max_age` is an hour, so a browser doesn't send a preflight request before every call.

**Why.** The API uses Bearer tokens, not cookies, so a page on another origin can only send a token it already has. Restricting origins is still possible per environment.

### 9.5 Production safeguards

**Decision.** In production only:

- `Password::defaults()` requires 12 characters, mixed case, letters, numbers and symbols, without `uncompromised()`: that rule sends part of the password's hash to an external service during the request, and the API calls no external service to check a password. Elsewhere, 2 characters are enough, to keep local testing fast.
- `DB::prohibitDestructiveCommands()` blocks `db:wipe` and `migrate:fresh`, `refresh`, `reset` and `rollback`.
- `SeedCommand::prohibit()` blocks `db:seed`, `--force` included: the seeders create accounts whose password is `password`.

**Why.** Strong rules where they matter, convenience where they don't. One wrong command in production shouldn't erase the database, or add accounts anyone can log in to.

**Where.** `AppServiceProvider::configurePasswordDefaults()` and `configureCommands()`.

### 9.6 Argon2id password hashes

**Decision.** Passwords are hashed with Argon2id instead of Laravel's default, bcrypt (`config/hashing.php`). The tests use a cheap Argon2id (`ARGON_MEMORY` and `ARGON_TIME` in `.env.testing`).

**Why.** bcrypt only reads the first 72 bytes of a password and silently ignores the rest, so two long passwords that start the same way are the same password. Argon2id has no such limit, and it's the algorithm the [OWASP Password Storage Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html) recommends first. It was chosen before launch, while no password had been hashed yet: switching later means re-hashing each user's password the next time they log in.

**Disadvantages.**
- Each hash takes 64 MB of memory by default, on every register, login and password change.
- PHP must be built with Argon2 support. The usual Linux packages and Herd are.
- Laravel refuses a bcrypt hash once the driver is Argon2id, and the login then fails with an error. A local database seeded before the switch needs `php artisan migrate:fresh --seed`.

**Where.** `config/hashing.php`. `tests/Feature/Config/HashingTest.php` checks that a password differing only after its 72nd byte is rejected.

---

## 10. Observability and maintenance

### 10.1 A usage log written after the response

**Decision.** The global `LogApiRequests` middleware records one row per `/v1` request in `api_request_logs`, through the `RecordApiUsage` action: the user (or `null`), the method, the route name and pattern, the status code and the duration. It writes in `terminate()`, after the response has been sent, and a failing write is reported without failing the request. Nothing is logged in maintenance mode (`php artisan down`), so the database gets no writes while it's restored or migrated.

**Why.** Usage statistics without an external service. Keeping the route *pattern* (`/v1/posts/{post}`) instead of the URL makes requests to one endpoint add up, and keeps ids, query strings and signatures out of the log. No body, header, token or IP address is stored.

**Disadvantages.** One insert per request, and a table that grows with traffic, hence the retention ([section 10.3](#103-retention-and-scheduled-cleanups)).

### 10.2 An append-only audit log, written by observers

**Decision.** Important actions are recorded in `audit_logs` by **model observers** attached with `#[ObservedBy]`, through `AuditLog::record($event, $subject, $properties)`. Controllers and services never write audit entries. The `AuditLog` model throws on `updating` and `deleting`, so entries can't be changed through the application, and timestamps keep microseconds so entries of one request stay in order. Properties hold names and statuses, never values or secrets.

**Why.** An observer sees every change, whatever code path made it, so nothing is forgotten. An append-only log can be trusted.

**Advantages.** Auditing is impossible to skip and invisible to the business code.

**Disadvantages.**
- Bulk queries (`update()` or `restore()` on a model query) fire no model events, so they aren't audited row by row. That's used on purpose where one entry covers the whole change.
- The log isn't exposed by the API yet: it's read in the database.

### 10.3 Retention and scheduled cleanups

**Decision.** Tables that grow with traffic keep their rows for `LOGS_RETENTION_DAYS` days, 90 by default (`config/logs.php`, `null` keeps them forever). Accounts that never verify their email are kept `UNVERIFIED_ACCOUNTS_RETENTION_DAYS` days, 7 by default (`config/accounts.php`, `null` keeps them forever). Three commands, scheduled daily in `routes/console.php`, clean up through Actions:

| Command | Action(s) | What it deletes |
| --- | --- | --- |
| `app:prune-logs` | `PruneLogs` | Log rows older than the retention, a chunk at a time |
| `app:prune-expired-tokens` | `PruneExpiredAccessTokens`, `PruneExpiredPasswordResetTokens` | Expired password reset tokens, and access tokens given an expiry |
| `app:prune-unverified-users` | `PruneUnverifiedUsers` | Accounts older than their retention that never verified their email, for good, with their tokens. Admins and deleted accounts are kept |

In production, Laravel Cloud runs `php artisan schedule:run` every minute, once the **Scheduler** is turned on in the App cluster's settings.

**Why.** Logs that grow forever slow the database and keep personal data longer than needed. The retention is configurable because the right value depends on the use. An email can never be changed, so an account registered with a mistyped address, or with somebody else's, would keep that email taken forever: deleting it frees the email. A command run by hand applies the same retention as the schedule, so it never deletes an account that was just created.

**Disadvantages.** The scheduler must be turned on: forgetting it means nothing is cleaned. With several replicas, Laravel Cloud runs the schedule on each of them, and the tasks don't use `onOneServer()`, so each cleanup runs once per replica: harmless, since a second run finds nothing left to delete, but wasted work.

### 10.4 Health check

**Decision.** The application uses Laravel's built-in `/up` route (`health: '/up'` in `bootstrap/app.php`) instead of an API endpoint of its own. `AppServiceProvider::configureHealthCheck()` makes it query the database with `select 1`.

**Why.** It already exists, answers without touching the API's middleware, and is what monitoring tools and Laravel's deployment tools expect. On its own, `/up` answers 200 as long as PHP runs, even when the database can't be reached, so an uptime monitor would miss the one failure that breaks every endpoint. With the query, a broken database makes `/up` answer 500 (`{"status": "down"}` in JSON) and report the exception.

---

## 11. Console commands

### 11.1 Thin application commands

**Decision.** Application commands are named `app:<verb>-<noun>`, declare their signature and description with the `#[Signature]` and `#[Description]` attributes, and inject the Action they need into `handle()` ([section 4.6](#46-actions-for-specific-operations)). They never use models, the `DB` facade or a Service: they read their input, call one Action (or a few, one after the other), and report with `$this->components`.

```php
// Simplified from app/Console/Commands/MakeAdminCommand.php
#[Signature('app:make-admin {email : The email of the registered user to promote}')]
#[Description('Grant admin rights to an existing user')]
class MakeAdminCommand extends Command
{
    public function handle(PromoteUserToAdmin $promoteUserToAdmin): int
    {
        // Emails are stored in lowercase, so the input is lowercased, as in the Form Requests.
        $email = Str::lower($this->argument('email'));

        try {
            $promoted = $promoteUserToAdmin->handle($email);
        } catch (ModelNotFoundException) {
            $this->components->error("No user found with the email [{$email}].");

            return self::FAILURE;
        }

        $this->components->info($promoted ? 'Promoted.' : 'Already an admin.');

        return self::SUCCESS;
    }
}
```

**Why.** The same reason as thin controllers: a command is only an entry point. It turns its input into one call and the result into output, and the work it starts can be tested on its own.

**Where.** `app/Console/Commands`. `tests/Arch/Console/CommandsTest.php` forbids models and the `DB` facade in commands, and `tests/Arch/ServicesTest.php` keeps Services out of them.

### 11.2 A generator for services

**Decision.** `php artisan make:service Post/PostService` creates a `final` service class from `stubs/service.stub`. `MakeServiceCommand` extends a small `MakeClassCommand` base, so another generator is four short methods.

**Why.** Laravel has no `make:service`. A generator keeps new services in the right folder, namespace and style.

---

## 12. API documentation

**Decision.** The API reference is generated from the code by [Scramble](https://scramble.dedoc.co/), served at `/docs/api` (and `/docs/api.json` for the OpenAPI 3.1 document), and readable by anyone, guests included. The code is written for it:

- The **first line** of each controller action's PHPDoc is the operation's summary (`Create a post.`), and the next paragraph its description, written for API consumers: who may call it and what is refused.
- Each rule of an Index Form Request has a one-line PHPDoc that becomes the parameter's description.
- `/** @status 201 */` above a `return` documents a `201 Created`.
- `AppServiceProvider::configureApiDocs()` adds what Scramble can't infer: the `429` with its `Retry-After` header on every operation, the `400` of the lists, the `403` of unverified users, the JSON:API error schema for every error, and the body of a `DELETE` that takes one.
- `#[IgnoreResponse(…)]` on an action removes a response Scramble infers but the action never answers: the `409` of the profile update, which never changes the admin flag, the `422` of the email verification, whose request has no rules, and the `403` of the random quote, which anyone may see.
- `config/scramble.php` documents only `v1`, holds the overview shown on the docs home page, and uses `MiddlewareAuthSecurityStrategy`, which marks every route behind `auth:sanctum` as needing a Bearer token. Its `middleware` leaves out the `web` group, so opening the docs starts no session and sets no cookie.

**Why.** Hand-written API docs drift from the code. Generated docs can't, and writing them as PHPDoc keeps the explanation next to the code it explains.

**Advantages.**
- Always up to date, and checked in CI: `php artisan scramble:analyze --fail-on-empty` fails on errors, and the exported document must be valid OpenAPI 3.1 with paths.
- A "try it" console for free.

**Disadvantages.**
- Scramble infers from code, and some responses need the transformers or `#[IgnoreResponse]` above.
- The overview in `config/scramble.php` is written by hand, so a change to the rate limits, the quota or the token rules must update it too.
- The docs are public. They only describe endpoints the API already exposes, so they reveal nothing an attacker couldn't find, and they make the root link useful.

**Where.** `config/scramble.php`, `AppServiceProvider::configureApiDocs()`, every controller. `tests/Feature/Config/ScrambleTest.php` checks that every reference resolves, every operation has a summary and responses, and the responses an endpoint never answers are left out.

---

## 13. Configuration

### 13.1 Every change to Laravel's defaults

| File | Change | Why |
| --- | --- | --- |
| `bootstrap/app.php` | `apiPrefix: ''`, `throttleApi()`, `trustHosts()`, two global middleware, `redirectGuestsTo(null)`, the `verified` alias, JSON errors | Sections [5.4](#54-one-error-format-rendered-in-one-place), [7.5](#75-401-and-403-instead-of-redirects), [9](#9-security-hardening), [10.1](#101-a-usage-log-written-after-the-response) |
| `config/database.php` | SQLite in WAL mode, with a 5-second `busy_timeout`, `synchronous` set to `NORMAL` and `transaction_mode` to `IMMEDIATE`. The MySQL connection, used in production, is Laravel's default | [Section 3.5](#35-sqlite-locally-and-in-the-tests-mysql-in-production) |
| `config/hashing.php` | Published, `driver` set to `argon2id` | [Section 9.6](#96-argon2id-password-hashes) |
| `config/cors.php` | Published, `paths` on `v1/*`, origins from `CORS_ALLOWED_ORIGINS`, no credentials, `max_age` of an hour | [Section 9.4](#94-cors-for-token-clients) |
| `config/sanctum.php` | Published by `install:api`, `expiration` left `null`, `guard` emptied and `routes` off | Sections [7.1](#71-sanctum-personal-access-tokens-no-sessions) and [7.3](#73-tokens-that-never-expire) |
| `config/scramble.php` | Published, only `v1`, the overview, the security strategy, no `web` middleware | [Section 12](#12-api-documentation) |
| `config/logs.php` | New: `retention_days` from `LOGS_RETENTION_DAYS` | [Section 10.3](#103-retention-and-scheduled-cleanups) |
| `config/accounts.php` | New: `unverified_retention_days` from `UNVERIFIED_ACCOUNTS_RETENTION_DAYS` | [Section 10.3](#103-retention-and-scheduled-cleanups) |
| `config/trustedproxy.php` | New: `proxies` from `TRUSTED_PROXIES`, none by default | [Section 9.3](#93-urls-built-from-app_url-and-trusted-hosts) |
| `.env.example` | `APP_NAME`, `APP_URL=http://localhost:8000`, `CORS_ALLOWED_ORIGINS`, `TRUSTED_PROXIES`, `UNVERIFIED_ACCOUNTS_RETENTION_DAYS`, `LOGS_RETENTION_DAYS`, no `VITE_*`, no `BCRYPT_ROUNDS` | `APP_URL` matches `php artisan serve`, so signed links work locally. Laravel's default `MAIL_MAILER=log` is kept: mails go to the log file. Passwords use Argon2id ([section 9.6](#96-argon2id-password-hashes)) |
| `.env.testing` | New, committed: SQLite at `database/testing.sqlite`, array cache, mail and session, `sync` queue, a cheap Argon2id | [Section 14.2](#142-a-real-database) |
| `phpunit.xml` | An `Arch` test suite, and no database override | The tests use `.env.testing`'s database |
| `routes/web.php` | Only `/`, without the `web` group | [Section 3.4](#34-the-root-url-describes-the-api) |
| `routes/console.php` | The daily schedule | [Section 10.3](#103-retention-and-scheduled-cleanups) |
| `database/migrations/0001_…_create_users_table.php` | UUID key, `is_admin`, UUID `user_id` in sessions | [Section 3.7](#37-uuidv7-primary-keys) |

### 13.2 Rules for configuration

- A setting of the application's own gets its own file in `config/`, with a comment that says what it does, its default and what `null` means, and an env variable documented in `.env.example`.
- Code reads settings with `config()`, never `env()`, so `php artisan config:cache` works.
- Config files hold scalars and arrays only: an object in a config file breaks `config:cache`.
- A changed key in a framework config file has a comment above it that says why.

### 13.3 One service provider, split into small methods

**Decision.** All application setup is in `AppServiceProvider`. `boot()` is a list of calls to small `protected` methods, each with a PHPDoc explaining why it exists:

```php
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
```

**Why.** `boot()` reads as a table of contents, and each concern can be read on its own. One provider is enough at this size, and avoids hunting across files.

**Disadvantages.** The file grows with the application. When one concern becomes large, it can move to its own provider.

---

## 14. Testing

### 14.1 Pest, with folders that mirror app/

**Decision.** Tests use [Pest](https://pestphp.com/) 5 with `it()` (never `test()`), in a file whose path mirrors the class under test:

```
app/Http/Controllers/Api/V1/PostController.php  →  tests/Feature/Http/Controllers/Api/V1/PostControllerTest.php
app/Dtos/Post/StorePostDto.php                  →  tests/Unit/Dtos/Post/StorePostDtoTest.php
```

Controller tests group their cases in one `describe('<action>')` block per action. There are three suites: `Unit` (plain classes, no Laravel), `Feature` (Laravel and the database) and `Arch` (architecture rules).

**Why.** Finding the tests of a class is mechanical, and so is noticing a class that has none.

### 14.2 A real database

**Decision.** Feature tests run through the real services and a real SQLite database file (`database/testing.sqlite`, set in the committed `.env.testing`), with `LazilyRefreshDatabase`: the schema is migrated the first time a test needs it, and each test runs inside a transaction that is rolled back. Application classes aren't mocked. Laravel's own fakes are used for what leaves the application (`Notification::fake()`, `Event::fake()`), and mails go to the `array` mailer.

**Why.** A mocked service tests the mock. Running the real code on the real engine catches what matters: queries, constraints, transactions, events.

**Advantages.** High confidence, and refactoring internals doesn't break tests.

**Disadvantages.** Slower than pure unit tests (the whole suite takes about half a minute). The tests run on SQLite while production runs on MySQL, so a difference between the two engines isn't caught ([section 3.5](#35-sqlite-locally-and-in-the-tests-mysql-in-production)).

### 14.3 What an endpoint test covers

Each endpoint's `describe()` block covers:

- the happy path, asserting the response **and** the database;
- `401` without a token;
- `403` for a user who may not act, or `404` when the record is private;
- `404` for an unknown id (`(string) Str::uuid7()`);
- `422` with the **exact** validation message;
- `409` and `429` where the endpoint has a conflict or its own rate limiter;
- for writes, that another user can't change the record and that an admin can.

Assertions use named helpers (`assertNotFound()`, not `assertStatus(404)`), and URLs come from `route()`.

### 14.4 Test helpers

`tests/Pest.php` holds what many tests share:

| Helper | What it does |
| --- | --- |
| `actingAsUser()`, `actingAsAdmin()`, `actingAsUnverifiedUser()` | Create a user and authenticate the next requests as Sanctum would |
| `assertJsonApiValidationErrors([field => message])` | Assert JSON:API validation errors by field, matching body pointers and query parameters |
| `assertSecurityHeaders()` | Assert the security headers of a JSON response |
| `ownContent()` | Create many records quickly, without model events, for quota tests |

### 14.5 Architecture tests

**Decision.** The conventions that can be read from the code's shape are Pest `arch()` tests in `tests/Arch`, one file per layer:

| Test file | Enforces |
| --- | --- |
| `PresetsTest.php` | Pest's `php` (no debugging or deprecated functions), `security` (no insecure functions) and `laravel` (Laravel conventions, resource-only controllers) presets |
| `Http/ControllersTest.php` | Controllers are final, extend the base controller and never use `DB` |
| `Http/MiddlewareTest.php` | Middleware never use models or `DB` |
| `Http/RequestsTest.php` | Form Requests are final, live in `Requests` and have `authorize()` |
| `Http/ResourcesTest.php` | Resources are `JsonApiResource`s and live in `Resources` |
| `ServicesTest.php` | Services are final, only used by controllers, never read `auth()`; only services, actions and providers use `DB`; no repositories |
| `ActionsTest.php` | Actions are final, have `handle()` and are only used by controllers, middleware, commands and jobs |
| `DtosTest.php` | DTOs are final, readonly, `Arrayable`, and only used by requests, services and actions |
| `ModelsTest.php` | Models use UUIDs and `$fillable` arrays; concerns are traits; every query on a model class starts with `Model::query()` |
| `PoliciesTest.php` | Policies are final and have `before()` |
| `RulesTest.php` | Rules are final `ValidationRule`s |
| `Console/CommandsTest.php` | Commands never use models or `DB` |

**Why.** A convention written in a document is forgotten. A convention that fails `composer test` isn't.

### 14.6 Tests that protect every route

Some tests don't test one endpoint but walk the whole route list, so a new route can't forget its protection:

- every API route has the `api` limiter, and every authenticated route has `writes`;
- every authenticated route has `verified`, except the ones an unverified account needs;
- a permission matrix calls every route as a guest, an unverified user, a user and an admin;
- contract tests pin the shape of every error and of the main documents.

**Where.** `tests/Feature/Bootstrap/AppTest.php`, `tests/Feature/Http/Middleware/EnsureEmailIsVerifiedTest.php`, `tests/Feature/Routes/ApiTest.php`, `tests/Feature/Contracts/ApiContractTest.php`.

---

## 15. Code quality and tooling

### 15.1 Pint for code style

**Decision.** [Pint](https://laravel.com/docs/pint) with its default Laravel preset (no `pint.json`). `composer lint` formats, `composer test:lint` checks.

**Why.** No style discussions: the tool decides, and the default preset is what the Laravel ecosystem uses.

### 15.2 Larastan for static analysis

**Decision.** [Larastan](https://github.com/larastan/larastan) at level 6 on `app/` (`phpstan.neon`), run with `composer analyse`. Models have `@property` PHPDocs, generics are documented (`@return LengthAwarePaginator<int, Post>`, `@use HasFactory<PostFactory>`), and arrays have shapes (`@param array{email: string, password: string} $credentials`).

**Why.** Level 6 checks types, return types and generics without demanding the strictness of the highest levels, which would cost more than it catches here.

### 15.3 Composer scripts

| Script | What it runs |
| --- | --- |
| `composer setup` | Install, create `.env`, generate the key, migrate |
| `composer dev` | `php artisan serve` |
| `composer lint` | Pint, fixing the style |
| `composer test:lint` | Pint, checking only |
| `composer analyse` | Larastan |
| `composer test` | Clear the config cache, Pint check, Larastan, then the whole Pest suite: the full quality gate |
| `composer update:requirements` | `composer bump`: raise the constraints in `composer.json` to the installed versions |

After `composer update`, `php artisan boost:update` runs automatically ([section 16](#16-ai-assisted-development)).

### 15.4 Dependencies: always latest, with caret constraints

**Decision.** `composer outdated --direct` must print nothing. Updating is `composer update -W`, then `composer update:requirements`. Constraints are carets (`^13.42`), never exact pins. [Dependabot](https://docs.github.com/en/code-security/dependabot) opens weekly, grouped updates for Composer and GitHub Actions, and CI runs `composer audit`, which fails on a known vulnerability.

**Why.** Small, regular updates are cheap. `composer bump` keeps `composer.json` honest about the versions the code is tested with.

**Disadvantages.** Requiring the latest versions makes the project harder to install next to older code.

### 15.5 Continuous integration

**Decision.** GitHub Actions (`.github/workflows/tests.yml`) runs on every push to `main` and every pull request, with PHP 8.5 and read-only permissions:

1. `composer install` (with the Composer cache);
2. `composer audit`;
3. create the SQLite databases, and migrate the default one, because Scramble reads the models' columns from it;
4. Pint, in check mode;
5. Larastan;
6. `scramble:analyze --fail-on-empty`, then `scramble:export`, and a check that the export is OpenAPI 3.1 with paths;
7. Pest, with the architecture tests.

**Why.** The same gate as `composer test`, plus the checks that only matter before merging (security advisories, the docs).

---

## 16. AI-assisted development

### 16.1 Laravel Boost

**Decision.** [Laravel Boost](https://laravel.com/docs/boost) is installed for Claude Code and GitHub Copilot (`boost.json`). It writes `CLAUDE.md`, `AGENTS.md` and the skills in `.claude/skills` and `.github/skills`, with guidelines that match the installed package versions. `composer update` runs `boost:update`, so the guidelines follow the dependencies. These files are generated: they aren't edited by hand.

**Why.** AI assistants write better Laravel code when they know the versions in use and the framework's conventions.

### 16.2 Project rules in .ai/rules

**Decision.** This project's own conventions are short, path-scoped rule files in `.ai/rules`, one per area (`controllers.md`, `services.md`, …). Each starts with `paths:` frontmatter listing the files it applies to, and `php artisan boost:index-rules` builds `.ai/rules/index.md`, the table that maps paths to rules. The Boost guidelines tell assistants to read the matching rules before editing a file.

```markdown
---
paths:
  - 'app/Services/**'
---

# Services

## One final Service per resource, for its base operations only, no repositories
Each resource has one `final` service that lists, creates, updates and deletes it …
```

**Why.** An assistant (or a new contributor) editing a controller needs the controller rules, not the whole manual. Rules close to the paths they govern are read when they matter.

**Advantages.** The conventions are written once, in plain language, and the architecture tests enforce the ones that can be checked.

**Disadvantages.** Rules must be kept in step with the code. `.ai/rules/app.md` reminds that a change to the organization also updates this document and the rules.

---

## 17. Repository files

| File | Purpose |
| --- | --- |
| `README.md` | What an API is, what Quottos is, how to install it |
| `docs/` | This document, the business rules ([QUOTTOS.md](QUOTTOS.md)), the AI prompt ([AI_PROMPT.md](AI_PROMPT.md)) |
| `CONTRIBUTING.md` | How to suggest changes: issues first, then pull requests |
| `LICENSE` | MIT |
| `.github/PULL_REQUEST_TEMPLATE.md` | Asks which issue a pull request fixes |
| `.github/FUNDING.yml` | Sponsorship links |
| `.github/dependabot.yml`, `.github/workflows/tests.yml` | Dependency updates and CI |
| `.editorconfig` | UTF-8, LF line endings, 4 spaces (2 for YAML) |
| `.env.example`, `.env.testing` | The local and test environments. `.env.testing` is committed: it only holds a key for the tests |

---

## 18. Decisions that were reversed

Changing your mind is part of building something. These were tried and removed, and why:

| Tried | Replaced by | Why |
| --- | --- | --- |
| A Repository under every Service, and a `make:repository` generator | Services that query Eloquent directly | The pattern doesn't fit Active Record ([section 4.5](#45-one-service-per-resource-and-no-repositories)) |
| One `AuthController` with `register`, `login`, `logout` and `me` methods | `RegisteredUserController`, `AccessTokenController`, `CurrentUserController`, … | Resource methods only ([section 4.4](#44-thin-final-controllers-with-resource-methods-only)) |
| Auto-increment integer ids | UUIDv7 | Integer ids leak counts and growth ([section 3.7](#37-uuidv7-primary-keys)) |
| SQLite in production | MySQL on Laravel Cloud | Laravel Cloud's filesystem is reset on every deploy, so an SQLite file can't keep its data ([section 3.5](#35-sqlite-locally-and-in-the-tests-mysql-in-production)) |
| A Blade landing page with Vite and Tailwind | A JSON document at `/`, no npm | The project is an API only ([section 3.1](#31-an-api-only-with-no-frontend)) |
| A custom `/v1/health` endpoint | Laravel's `/up` | It already exists ([section 10.4](#104-health-check)) |
| Laravel's default error format | JSON:API errors for everything | One shape for every error ([section 5.4](#54-one-error-format-rendered-in-one-place)) |
| `#[Fillable]` and `#[Hidden]` attributes | `$fillable` and `$hidden` arrays | One visible list, the ecosystem's default ([section 4.7](#47-models)) |
| Exact version pins | Caret constraints | Pins blocked updates ([section 15.4](#154-dependencies-always-latest-with-caret-constraints)) |
| Hashing the password by hand before saving | The model's `hashed` cast | The cast already hashes it on save, so the manual hash was code for nothing |
