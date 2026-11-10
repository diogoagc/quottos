# Quottos: Status & Roadmap

> Snapshot taken on **2026-10-21** at commit `c80e5a4`: Laravel 13.35, PHP 8.4.26 (local), Pest 4.7.
>
> Tick the boxes as you go. Aim for one checkbox per commit.
>
> **Since 2026-11-09, Quottos is API-only**: the home page, Tailwind, Vite and npm are gone, `/` answers JSON, and content goes through moderation, email verification, a content quota, audit and usage logs. The [README](README.md#architecture) describes the current architecture. The snapshot below is kept as it was.

- [1. The goal](#1-the-goal)
- [2. What's done](#2-whats-done-)
- [3. What's missing or wrong](#3-whats-missing-or-wrong)
- [4. Decisions to take first](#4-decisions-to-take-first)
- [5. Step-by-step guide](#5-step-by-step-guide)
- [6. Definition of done](#6-definition-of-done)
- [Appendix: target endpoints](#appendix-target-endpoints)

---

## 1. The goal

Quottos should be a small, **practical reference API** built the Laravel way:

- **Quotes API.** Users register, then create their own **authors**, **categories** and **quotes**.
- **Public quotes, private catalogs.** Any user can read anyone's quotes, but only the owner can change them. Authors and categories are private to their creator, with names unique per owner, and a quote can only use its creator's authors and categories.
- **Two roles.** `admin` can do anything. `user` owns their content and can read everyone's quotes.
- **Responses follow JSON:API** and are versioned under `/api/v1`. Scramble documents the API, Pest tests cover it, and Pint + Larastan check it in CI.
- **Dependencies stay on their latest versions.**

### House rules (from your references)

The rest of this document applies these conventions. The numbers in the "Sources" column refer to:

1. Laravel Daily: *API Starter Kit* video
2. [`LaravelDaily/api-starter-kit`](https://github.com/LaravelDaily/api-starter-kit)
3. Laravel Daily: *Laravel 13 JSON:API + Spatie Query Builder + Scramble* video
4. [`JustSteveKing/api-skill`](https://laravel-news.com/an-opinionated-agent-skill-for-building-rest-apis-in-laravel)
5. *Advanced Laravel API: Repository, Service Layer, DTO & Caching*

| Topic | Rule for Quottos | Sources |
|---|---|---|
| Versioning | Put everything under `/api/v1`. Use the `Api\V1` namespace for controllers, requests and tests. | 1, 2, 4 |
| Auth | Use stateless Sanctum Bearer tokens. Keep the auth code in plain controllers you own (no Fortify). | 1, 2, 4 |
| Rate limiting | Apply `throttle:api` (60/min per user or IP) to every route, and stricter limiters to `login` (5/min per email + IP) and `register` (5/min per IP). | 1, 2, 4 |
| Controllers | Thin `apiResource` controllers with explicit return types. | 2, 3, 5 |
| Validation | One Form Request per endpoint that takes input. Only validated data travels further. | all |
| Data passing | `payload()` returns an immutable `final readonly` DTO from `app/Dtos/`, not an array. | 4, 5 |
| Logic | One Service per resource holds the business rules, transactions and Eloquent queries. There is no Repository layer: see the note below. | 2, 3, 4 |
| Authorization | Every action goes through a Policy. Admins short-circuit in `before()`. | 2, 4 |
| Responses | Always a Laravel 13 `JsonApiResource`, never a raw model or array. | 3, 4 |
| Status codes | `201` create · `204` delete/logout · `401` · `403` · `404` · `409` · `422` · `429` | 2, 4 |
| Errors | The API never returns HTML. All errors share one JSON shape. | 2, 4 |
| Lists | Spatie Query Builder with whitelisted `filter`, `sort` and `include`, paginated with a maximum page size. | 3, 4 |
| Writes | Multi-step writes run inside a DB transaction. | 3, 4 |
| Docs | Scramble at `/docs/api`, with Bearer auth documented. | 1, 2, 3 |
| Tests | One Pest HTTP feature test per endpoint, covering the happy path and 401/403/404/422. | 2, 4 |
| Quality gate | `composer test` runs Pint → Larastan → Pest. GitHub Actions runs the same steps. | 2 |
| Models | `Model::shouldBeStrict()` outside production. Declare `protected $fillable` / `$hidden` as one-per-line arrays, not the `#[Fillable]` / `#[Hidden]` attributes. | 2, 4 |

> **About repositories:** Quottos used to have a Repository under every Service. It was removed because the pattern doesn't fit Eloquent.
>
> - **Eloquent is Active Record.** A model already handles its own data access: `Author::query()`, `$author->save()`, `$author->quotes()->exists()`. The Repository pattern comes from Data Mapper ORMs such as Doctrine, where an entity can't load or save itself. On top of Eloquent it hides nothing. It hands back the same models and paginators, so every caller can still lazy-load, save or delete through them. Most of our repository methods only forwarded one call (`delete()`, `hasQuotes()`, `createToken()`, `loadRelations()`).
> - **Laravel queries the database in many places by design, outside any repository.** In this codebase:
>   - Route model binding loads `Author $author` before the controller runs.
>   - `Rule::exists()` in `StoreQuoteRequest` and the `UniqueNameForOwner` rule query during validation.
>   - `HasUniqueSlug` looks for taken slugs, and `HasCreator` reads the logged-in user, inside model events.
>   - Sanctum resolves the user and their token, and policies receive models.
>   - Spatie Query Builder reads `filter`, `sort` and `include` straight from the request, so not even `paginate()` was storage-only.
>
>   Sending every query through a repository would mean switching these features off or wrapping each one (`Route::bind()`, hand-made rules, no relationships). At that point the project no longer uses Laravel.
> - **The promised gains never showed up.** Eloquent isn't going to be swapped for another storage. The tests run against a real database (`LazilyRefreshDatabase` and factories), so no test ever mocked a repository.
>
> **The rule now:** Services own the business rules, transactions and Eloquent queries. Query pieces that get reused go in model scopes (`ownedBy()`, `validated()`), not in new classes. A repository-like class behind a contract still makes sense for data that doesn't come from Eloquent, such as an external API.

---

## 2. What's done ✅

| Area | What's there |
|---|---|
| Routing | `/api/v1` prefix, named `apiResource` routes for authors, categories and quotes, plus `/api/v1/health`. |
| Auth | Sanctum register, login, logout and current user (`/auth/user`). |
| Data model | `Author` 1-N `Quote`, `Quote` N-N `Category` (pivot `category_quote`), with foreign keys and unique slugs. |
| Ownership | `created_by` is filled automatically (`HasCreator`) and checked with `isOwnedBy()`. Admins are flagged by `users.is_admin` and `User::isAdmin()`. |
| Moderation fields | `validated_by` and `validated_at` columns plus the `HasValidator` trait. No endpoint uses them yet. |
| Slugs | `HasUniqueSlug` generates unique slugs automatically and keeps them stable on update. |
| Authorization | `AuthorPolicy`, `CategoryPolicy` and `QuotePolicy` let the owner or an admin update/delete. Only the Update Form Requests use them so far. |
| Validation | Store/Update Form Requests per resource. `payload()` whitelists DB columns, and `categories()` tells "not sent" apart from "empty". |
| Responses | Laravel 13 `JsonApiResource` for authors, categories and quotes, with sparse fieldsets and `?include=author,categories`. Creates return 201 and deletes return 204. |
| Architecture | A Service and a Repository per resource, plus `make:service` / `make:repository` generators with stubs. |
| Pagination | `?per_page=` on every index (default 15). |
| Docs | Scramble is installed (`/docs/api`, local only). |
| Factories & seeders | Factories for every model (with `validated()` and `withCategories()` states). Seeders for authors, categories and quotes. |
| Tooling | Pint, Pest 4, Pail, and Laravel Boost with skills for Claude and Copilot. Composer scripts: `setup`, `dev`, `lint`, `test`, `update:requirements`. |
| Project files | README, CONTRIBUTING, PR template, FUNDING, and a minimal home page (Tailwind 4 + Vite 8). |
| Dependencies | All npm packages are current. Composer is only slightly behind (see 3.4). |

---

## 3. What's missing or wrong

### 🔴 3.1 Bugs & security (fix these first)

| # | Problem | Where |
|---|---|---|
| B1 | **`destroy` has no authorization.** Any logged-in user can delete anyone's author, category or quote. | `destroy()` in all three resource controllers |
| B2 | **Quote categories are never saved.** `categories` is validated, but `categories()` is never called, so the value is silently dropped on create and update. | `QuoteController`, `QuoteService` |
| B3 | **Deleting an author also deletes other users' quotes** (`cascadeOnDelete`). Deleting a category likewise detaches it from other users' quotes. Both break "never change things from others". | quotes and `category_quote` migrations |
| B4 | **`is_admin` is mass-assignable.** It is safe today only because `AuthRepository` picks fields by hand. A single `User::create($request->validated())` would allow privilege escalation. | `#[Fillable]` on `app/Models/User.php` |
| B5 | **`per_page` has no upper limit.** `?per_page=1000000` returns the whole table. | every `index()` |
| B6 | **There is no rate limiting**, so login and register can be brute-forced. | `bootstrap/app.php`, `AppServiceProvider` |
| B7 | **Errors aren't API-safe.** Without `Accept: application/json`, a validation error becomes a 302 redirect and a guest gets an empty 401. A 404 leaks the class name (`No query results for model [App\Models\Author] 7`). | `bootstrap/app.php` (`withExceptions` is empty) |
| B8 | **Tokens never expire** (`expiration => null`), and old tokens are never pruned. | `config/sanctum.php` |
| B9 | **Includes cause N+1 queries.** `GET /quotes?include=author,categories` runs two queries per quote, because `JsonApiResource` calls `loadMissing()` on each item. | `paginate()` in the repositories |
| B10 | **`validated_at` has no cast.** It is a string, although the PHPDoc says `Carbon`. | `Author`, `Category`, `Quote` |
| B11 | **Seeding is incomplete.** `DatabaseSeeder` never calls the other seeders and creates no admin. It also uses `WithoutModelEvents`, which turns off `HasUniqueSlug`, so calling `AuthorSeeder` from it would fail on `slug NOT NULL`. | `database/seeders/DatabaseSeeder.php` |
| B12 | **Auth endpoints return the raw `User` model** (including `is_admin`) instead of a resource. `/auth/user` is also a closure route. | `AuthController`, `routes/api.php` |
| B13 | **PHP versions and the lock file disagree.** `composer.json` requires `php ^8.5`, but local PHP is 8.4.26. `composer.lock` is stale (`composer validate` warns), and README and CLAUDE.md say 8.4. | `composer.json`, `composer.lock` |

### 🟠 3.2 Missing features

- **Tests.** Only the two example tests exist, and `RefreshDatabase` is commented out in `tests/Pest.php`.
- **Filtering, sorting and search** on lists: by author, category, owner ("mine"), validated status and text, plus `sort=-created_at`.
- **A random quote endpoint** (`GET /api/v1/quotes/random`). It is the README's headline feature.
- **"My content."** A way to list only my own authors, categories or quotes (`filter[mine]=1`).
- **Admin features.** Manage users (list, update, delete, promote/demote) and validate/unvalidate content. The `HasValidator` fields exist but no endpoint uses them.
- **Richer resources.** Timestamps, validated status and a `creator` relationship on all three resources. A `quotes` relationship (with a count) on authors and categories.
- **Profile (optional).** Update name/email, change password (revoking other tokens), delete account, log out of all devices.
- **Scramble setup.** Title and version, the Bearer security scheme, and a decision on production access.
- **CORS configuration**, with the allowed origins read from `.env`.
- **A way to create the first admin.** A seeded admin user and/or an `app:make-admin {email}` command, plus a `UserFactory::admin()` state.

### 🟡 3.3 Code quality & consistency

- Controller methods have **no return types**, which CLAUDE.md requires.
- **Authorization is handled three different ways.** Update checks in the Form Request, store returns `true`, and destroy does nothing.
- Every policy method repeats `$user->isAdmin() ||`. A `before()` method would replace it.
- `final` is used on some classes and not others. In `final` classes the promoted constructor properties are `protected` and should be `private readonly`.
- Services and repositories accept an untyped `array $data`.
- Services **only forward calls**. Business rules such as category sync, transactions, delete rules and eager loading don't exist yet.
- `HasValidator` still uses untyped `scopeValidated($query)`. It should become a `#[Scope]` method with a typed `Builder`.
- Model style is mixed: `User` uses `#[Fillable]` / `#[Hidden]` attributes, the other models use `$fillable` properties.
- `AuthRepository` hashes the password itself, although the `hashed` cast already does that.
- `/api/v1/health` duplicates Laravel's built-in `/up`.
- `CategoryFactory` generates categories with `fake()->name()`, which produces people's names.
- `AppServiceProvider` is empty: no `Model::shouldBeStrict()`, `Password::defaults()`, rate limiters or `DB::prohibitDestructiveCommands()`.
- The auth routes have no names.
- Duplicate author and category names are allowed, e.g. `Albert Einstein` ends up with the slug `albert-einstein-2`.

### ⚪ 3.4 Tooling, CI & docs

- **Outdated packages:**
  - `laravel/framework` 13.35 → 13.38
  - `dedoc/scramble` 0.13.47 → 0.13.49
  - **Pest 4 → 5** (a major upgrade that needs PHPUnit 13)
- **No static analysis** (Larastan).
- **No CI** (there is no `.github/workflows`).
- **No architecture tests** (Pest `arch()` presets).
- **The README is out of date:**
  - It mentions Livewire and Flux UI, which aren't installed.
  - It lists a `composer cache:clear` script that doesn't exist.
  - The Node.js link points to php.net.
  - The PHP version is wrong.
  - There is no API usage section.
- **No `.ai/rules` yet**, so the project's conventions aren't recorded for agents.

---

## 4. Decisions to take first

My recommendation is in **bold**, and the guide below assumes it. Change it here if you disagree.

| Question | Options | Recommendation |
|---|---|---|
| Are authors and categories **shared** or **private**? | Shared catalog / private per user | **Private per user, with names unique per owner (ignoring case).** Each user keeps a clean catalog, and quotes can only use their creator's authors and categories. |
| What happens when an author or category that **still has quotes** is deleted? | Cascade (today) / block / soft delete | **Block it with `409 Conflict` for everyone.** The quotes must be deleted or moved first. |
| What does **"validated"** mean? | Admin approval before others can see it / a "verified" badge / drop it | **A verified badge.** Only admins can set it, everyone still sees everything, and it can be filtered with `filter[validated]=1`. |
| Are **reads public** (no token needed)? | All public / only `random` public / all private | **Everything private except `GET /quotes/random`.** |
| **Request** format | Full JSON:API documents / plain JSON | **Plain JSON in, JSON:API out.** That is what Laravel 13's `JsonApiResource` supports natively. |
| **Error** format | Laravel default `{message, errors}` / JSON:API `errors[]` / RFC 9457 | **JSON:API `errors[]`**, because the README promises JSON:API. |
| How are roles stored? | `is_admin` boolean / `role` enum | **Keep `is_admin`.** There are only two roles. |
| IDs | Auto-increment / UUIDs / ULIDs (source 4) | **UUIDv7 primary keys** (`HasUuids`) on users, authors, categories and quotes. Policies stop access, but sequential ids still leak how many records exist and how fast they grow, and quotes expose their creator's id. Switching was free before the first deploy. |
| Home page | Minimal UI / JSON landing page (sources 1, 2) | **A JSON document at `/` that names the API and links to `/docs/api`.** Quottos is API-only; a UI would be a separate project. |

---

## 5. Step-by-step guide

Before each commit, run `vendor/bin/pint --dirty` and the related tests.

### Phase 0: Environment & dependencies

- [X] Switch Herd to **PHP 8.5** with `herd use 8.5`, or `herd isolate 8.5` for this site only. `composer.json` already requires it.
- [X] Run `composer update -W`. This refreshes the lock file (fixes B13) and bumps Laravel and Scramble.
- [X] Upgrade to **Pest 5** with `composer require --dev pestphp/pest:^5.0 pestphp/pest-plugin-laravel:^5.0 -W`. Then follow Pest's upgrade guide and update the `phpunit.xml` schema.
- [X] Run `php artisan boost:update` so CLAUDE.md and AGENTS.md say PHP 8.5.
- [X] Install Larastan with `composer require --dev larastan/larastan`. Add a `phpstan.neon` (**level 5** on `app/`) and a `composer analyse` script.
- [X] Make `composer test` run Pint `--test`, then `analyse`, then `php artisan test`.
- [X] Fix the README: the stack, PHP 8.5, the Node link, and the missing `cache:clear` script.

### Phase 1: Test foundation

- [X] Enable `RefreshDatabase` for `Feature` in `tests/Pest.php`, and remove the boilerplate (`toBeOne`, `something()`).
- [X] Add a `UserFactory::admin()` state.
- [X] Add `actingAsUser()` / `actingAsAdmin()` helpers that use `Sanctum::actingAs()`.
- [X] Write feature tests for the endpoints that exist today, mirroring the controllers: `tests/Feature/Api/V1/{Auth,Author,Category,Quote}Test.php`. Each endpoint should cover:
  - guest → `401`
  - owner → `200` / `201` / `204`
  - another user → `403` on update and delete
  - admin → allowed everywhere
  - unknown id → `404`
  - invalid input → `422` on the right field
- [X] Leave the tests for B1 and B2 failing. Phase 2 fixes them.

### Phase 2: Bugs & security

- [X] **B1: authorize every action the same way.**
  - Endpoints that take input (index, store, update) authorize in their Form Request's `authorize()`, e.g. `IndexAuthorRequest` → `viewAny`, `StoreAuthorRequest` → `create`.
  - Show and destroy take no input, so they use Laravel 13's `#[Authorize('delete', 'author')]` attribute on the controller method instead.
  - Add `before()` to every policy (`return $user->isAdmin() ? true : null;`) and remove the repeated `isAdmin() ||`.
- [X] **B4:** Remove `is_admin` from `#[Fillable]`. Admin code sets it with `forceFill()`.
- [X] **B2:** Sync categories in `QuoteService::create()` and `update()` inside `DB::transaction()`. Return the quote with `author` and `categories` loaded.
- [X] **B3:** Change the foreign keys `quotes.author_id` and `category_quote.category_id` to `restrictOnDelete()`. The project isn't deployed, so you can edit the original migrations and run `migrate:fresh --seed`. In the service, throw a dedicated exception (e.g. `ResourceInUseException`) that renders as `409` when the author or category still has quotes.
- [X] **B5:** Validate `per_page` in the Index Form Requests (`integer|min:1|max:100`).
- [X] **B6:** In `AppServiceProvider`, add `RateLimiter::for('api')` (60/min per user or IP), `RateLimiter::for('login')` (5/min per email + IP) and `RateLimiter::for('register')` (5/min per IP, so a new email doesn't start a new bucket). Call `$middleware->throttleApi()` in `bootstrap/app.php`, and add `throttle:login` / `throttle:register` to their routes.
- [X] **B7:** In `bootstrap/app.php`:
  - Add `shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson())`.
  - Render JSON:API errors (`{"errors":[{"status","title","detail","source":{"pointer"}}]}`) for 401, 403, 404, 409, 422, 429 and 500.
  - 404 says only "Resource not found". 500 shows details only when `APP_DEBUG` is on.
  - Render `UniqueConstraintViolationException` as `422` on `name`. Two identical creates sent at the same moment both pass `UniqueNameForOwner`, and the second one hits the `(created_by, lower(name))` index, which is a 500 today. Done in the services, which know the field: `name` for authors and categories, and `email` for users (register and update).
- [X] **B8:** ~~Read `expiration` from `SANCTUM_EXPIRATION` (e.g. 30 days) in `config/sanctum.php` and `.env.example`. Schedule `sanctum:prune-expired --hours=24` daily in `routes/console.php`.~~ Decided on 2026-11-10: tokens never expire, and the README and the API docs say so. `app:prune-expired-tokens`, scheduled daily, deletes the expired password reset tokens and any token that was given an expiry.
- [X] **B10:** Add `casts()` to the three models: `validated_at` → `datetime`. `created_by` / `validated_by` were cast to `integer` until the switch to UUIDs. They are plain strings now.
- [X] **B11:** In `DatabaseSeeder`:
  - Remove `WithoutModelEvents`.
  - Seed an admin (`admin@example.com`) and a user (`test@example.com`).
  - Call the Category, Author and Quote seeders.
  - Switch `CategoryFactory` to `fake()->unique()->word()`.
- [X] **B12:**
  - Add a `UserResource` (`JsonApiResource`: `name`, `email`, `is_admin`, timestamps).
  - `AuthController@me` replaces the closure.
  - Register and login return `UserResource` with the token in `meta` (`token`, `token_type: Bearer`).
  - Lowercase the email in `prepareForValidation()`.
  - Name the auth routes.
- [X] Keep only one health check: remove `/api/v1/health` and use `/up`.

### Phase 3: Make every layer earn its place

- [X] Add **DTOs** in `app/Dtos/{Author,Category,Quote}/` (`StoreAuthorDto`, `UpdateQuoteDto`, …), written as immutable `final readonly` classes that implement `Arrayable`, with a `fromArray()` named constructor and `toArray()`. `payload()` returns them, and the services take them instead of arrays. Update DTOs keep "not sent" separate from "empty". For example, `categories` is `null` when the field wasn't sent.
- [X] **Services** own the business rules: transactions, category sync, the 409 delete check, eager loading the models they return, and token creation in `AuthService`.
- [X] **Repositories** only build queries. The Query Builder from Phase 4 lives here.
- [X] **Drop the Repository layer.** The queries move into the services, and `make:repository` and its stub are removed. See the note in [section 1](#1-the-goal).
- [X] Remove the manual `Hash::make()` from `AuthRepository`, since the `hashed` cast already hashes the password.
- [X] Make controllers, requests, services, repositories and policies `final`, with `private readonly` promoted properties. Update `stubs/service.stub` and `stubs/repository.stub` so generated classes follow the same style.
- [X] Give controllers explicit return types (`AnonymousResourceCollection`, `AuthorResource`, `Response`).
- [X] Use one model style everywhere: `protected $fillable` / `$hidden` arrays, so `User` drops its `#[Fillable]` / `#[Hidden]` attributes. Turn the `HasValidator` scopes into `#[Scope]` methods with a typed `Builder`.
- [X] In `AppServiceProvider::boot()`, add `Model::shouldBeStrict(! $this->app->isProduction())`, `Password::defaults(...)` and `DB::prohibitDestructiveCommands($this->app->isProduction())`.

### Phase 4: Features

Each feature ships with its tests.

- [X] **Query Builder** (`composer require spatie/laravel-query-builder`), used in each service's `paginate()`:
  - **Filters:**
    - quotes: `author`, `category`, `mine`, `validated`, `search` (partial on `content`)
    - authors and categories: `name` (partial), `mine`, `validated`
  - **Sorts:** `created_at`, `name` / `content`, with `defaultSort('-created_at')`.
  - **Includes:**
    - quotes: `author`, `categories`, `creator`
    - authors and categories: `quotes`, `creator`
  - The includes are eager-loaded, which **fixes B9**.
- [X] Make author and category names **unique per owner, ignoring case**: the `UniqueNameForOwner` rule on store and update (ignoring the record being renamed), backed by a unique `(created_by, lower(name))` index. `Rule::unique()` can't ignore case. Quotes only accept their creator's authors and categories (`Rule::exists()->where('created_by', …)`).
- [X] **Resources:**
  - All three: add `created_at`, `updated_at`, `is_validated` (from `HasValidator::isValidated()`) and the `creator` relationship (from `HasCreator`).
  - Authors and categories: add the `quotes` relationship.
  - `UserResource` shows `email` and `is_admin` only when `UserPolicy@view` allows it (the account's owner or an admin), because anyone can include the creator of a public quote. The register and login controllers log the user in for that request with `Auth::setUser()`, so they still show them.
- [X] Add a **public, throttled `GET /api/v1/quotes/random`** that returns `QuoteResource` with the author and categories. Optionally support `filter[category]`.
- [X] **Moderation:** add `POST` and `DELETE /api/v1/{authors|categories|quotes}/{id}/validation` behind a `validate` policy ability. It returns `false` for normal users, and `before()` lets admins through.
- [X] **Admin user management:** `GET`, `PATCH` and `DELETE /api/v1/users[/{user}]`, admin only. Toggle `is_admin` with `forceFill()`, and never allow removing the last admin.
  - `UserPolicy` adds `viewAny`, `update` and `delete`. They return `false`, and `before()` lets admins through. `GET /users/{user}` reuses `view`, so a user can also fetch their own account there.
  - `PATCH` takes `name`, `email` (lowercased, unique) and `is_admin`. The list filters by `name`, `email` and `admin`, and sorts by `created_at`, `name` and `email`.
  - Demoting or deleting the last admin returns `409` (`LastAdminException`). The admin rows are locked first, so two admins removing each other at the same time can't both succeed.
  - Deleting a user revokes their tokens. Their authors, categories and quotes stay, with `created_by` set to null.
- [X] **Profile (optional):** `PATCH /auth/user`, `PUT /auth/password` (revokes the other tokens), `DELETE /auth/user` and `POST /auth/logout-all`.
  - `PATCH /auth/user` takes `name` and `email` and reuses `UserService::update()`. `is_admin` isn't among its rules, so users can't promote themselves.
  - `PUT /auth/password` checks `current_password` and keeps only the token of the request. `DELETE /auth/user` checks `password` and reuses `UserService::delete()`, so the last admin gets a `409`.
  - Both password checks share a `throttle:current-password` limiter (5/min per user), so a stolen token can't guess the password at the API rate.
- [X] **CORS:** run `php artisan config:publish cors` and read `allowed_origins` from `CORS_ALLOWED_ORIGINS`.
  - The variable takes a comma-separated list, and spaces around the commas are trimmed. It defaults to `*`: the API uses Bearer tokens instead of cookies (`supports_credentials` stays `false`), so another origin can only send a token it already holds.
- [X] **Password Recovery:** password should be recoverable without UI. `POST /auth/forgot-password` and `POST /auth/reset-password`, through Laravel's password broker.
  - There is no page to link to, so `ResetPassword::toMailUsing()` mails the token itself and the endpoint to send it to. With `MAIL_MAILER=log`, the token lands in `storage/logs/laravel.log`.
  - Neither endpoint reveals which emails have an account. `forgot-password` always returns `204`, and `reset-password` gives the same `422` on `token` for an unknown email and a wrong or expired token.
  - A reset revokes every access token and returns `204`, so every device logs in again with the new password.
  - Both endpoints share a `throttle:password-reset` limiter (5/min per IP), on top of the broker's one token per email a minute.

### Phase 5: Docs, CI & guardrails

- [X] **Scramble:**
  - Publish the config with `--tag=scramble-config`.
  - Set the title, version and description, and document only `api/v1`.
  - Add the Bearer scheme with `SecurityScheme::http('bearer')`.
    - `MiddlewareAuthSecurityStrategy` adds it to every route behind `auth:sanctum` and marks the others public. It is set in `security_strategy` with its default scheme, because a `SecurityScheme` object in the config would break `config:cache`.
  - Decide whether the `viewApiDocs` gate allows production access.
    - **Yes, for everyone, guests included.** The landing page links to `/docs/api`, and the docs only describe endpoints the API already exposes. Run `php artisan scramble:cache` on deploy, so visitors don't regenerate the document on every request.
  - Add short PHPDoc summaries to the controller methods.
    - Scramble shows the first paragraph as the summary and the rest as the description, so each summary is a few words.
- [X] **Architecture tests:**
  - `arch()->preset()->laravel()` and `arch()->preset()->security()`.
  - There are no `*Repository` classes, and services are only used by controllers and commands.
  - No `dd`, `dump` or `ray` calls.
- [X] **GitHub Actions** (`.github/workflows/tests.yml`): PHP 8.5, `composer install`, then Pint `--test`, Larastan and Pest.
- [X] **Dependabot** for composer and github-actions (npm until the frontend tooling was removed). This keeps your "always latest" rule without manual work.
- [ ] Raise Larastan step by step (5 → 6 → … → max), fixing issues as you go.
- [X] Add an **API section to the README**:
  - the auth flow (register → token → `Authorization: Bearer`)
  - the endpoint table
  - `filter`, `sort`, `include` and `page`
  - the error format
  - a link to `/docs/api`
- [X] Run Boost's **`/infer-conventions`** skill to record the final conventions in `.ai/rules`, so Claude and Copilot follow them.

### Phase 6: API root

- [X] Replace the home page with a JSON document at `/` that names the API and links to the docs, and remove the UI claims from the README.

---

## 6. Definition of done

- [X] Every endpoint has feature tests for the happy path, 401, 403, 404 and 422, plus 409 and 429 where they apply.
- [X] Tests prove that a user can't change anything they don't own and that an admin can change everything.
- [X] No endpoint returns HTML or a raw model, and every error uses the same JSON:API shape.
- [ ] `composer test` passes locally and in CI (Pint, Larastan, Pest and the architecture tests).
- [X] `composer outdated --direct` and `npm outdated` print nothing.
- [X] `/docs/api` documents every endpoint, including auth, query parameters and responses.
- [X] The README explains setup and API usage, and `.ai/rules` records the conventions.

---

## Appendix: target endpoints

All endpoints use the `/api/v1` prefix. `{resource}` is `authors`, `categories` or `quotes`.

| Method | URI | Access |
|---|---|---|
| `POST` | `/auth/register` | guest (`throttle:register`) |
| `POST` | `/auth/login` | guest (`throttle:login`) |
| `POST` | `/auth/forgot-password` | guest (`throttle:password-reset`) |
| `POST` | `/auth/reset-password` | guest (`throttle:password-reset`) |
| `POST` | `/auth/logout` | user |
| `POST` | `/auth/logout-all` | user |
| `GET` | `/auth/user` | user |
| `PATCH` | `/auth/user` | user |
| `DELETE` | `/auth/user` | user (`throttle:current-password`, `409` for the last admin) |
| `PUT` | `/auth/password` | user (`throttle:current-password`) |
| `GET` | `/quotes/random` | public |
| `GET` | `/{resource}` | user (`filter`, `sort`, `include`, `page`) |
| `GET` | `/{resource}/{id}` | user |
| `POST` | `/{resource}` | user |
| `PUT/PATCH` | `/{resource}/{id}` | owner or admin |
| `DELETE` | `/{resource}/{id}` | owner or admin (`409` while it still has quotes) |
| `POST/DELETE` | `/{resource}/{id}/validation` | admin |
| `GET/PATCH/DELETE` | `/users[/{id}]` | admin |

Authors and categories are private: `GET /authors` and `GET /categories` list only the caller's own records (admins see all), and `GET /authors/{id}` / `GET /categories/{id}` return `404` to anyone but the owner or an admin.
