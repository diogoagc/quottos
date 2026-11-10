# Quottos

**Quottos** is a simple Laravel API for getting random quotes. Users register, then keep their own authors, categories and quotes.

Its main goal is to be a clean and practical example of how to build a small API project with Laravel while keeping the codebase easy to understand and learn from.

It is an API only, with no user interface: even `/` answers JSON, with the API's name and version and where it and its documentation live. The API is documented at `/docs/api`.

```json
{
    "meta": { "name": "Quottos API", "version": "v1" },
    "links": {
        "self": "http://localhost:8000",
        "api": "http://localhost:8000/api/v1",
        "docs": "http://localhost:8000/docs/api",
        "openapi": "http://localhost:8000/docs/api.json"
    }
}
```

## Table of Contents

- [Features](#features)
- [Purpose](#purpose)
- [Tech Stack](#tech-stack)
- [Architecture](#architecture)
- [Local Installation](#local-installation)
- [Command Line Goodies](#command-line-goodies)
- [Continuous integration](#continuous-integration)
- [API](#api)
- [Technical specifications](#technical-specifications)
- [Contributing](#contributing)
- [License](#license)

## Features

- Get a random quote at any time, no account needed!
- Manage your own authors, categories and quotes through a versioned JSON:API, once your email is verified
- Admins approve or reject every quote, author and category before anyone else sees it, and manage users
- Interactive API reference generated from the code
- Clean and readable codebase for learning purposes

## Purpose

Quottos was created as a lightweight Laravel API example for developers who want to explore a minimal but well-structured project.

It focuses on simplicity, readability, and a pleasant developer experience instead of unnecessary complexity.

## Tech Stack

- [PHP 8.5](https://www.php.net/) and [Laravel 13](https://laravel.com/), with `JsonApiResource` responses
- [Sanctum](https://laravel.com/docs/sanctum) for access tokens
- [Spatie Laravel Query Builder](https://spatie.be/docs/laravel-query-builder) for filtering, sorting and includes
- [Scramble](https://scramble.dedoc.co/) for the API reference
- [Pest 5](https://pestphp.com/), [Larastan](https://github.com/larastan/larastan) and [Pint](https://laravel.com/docs/pint) for tests, static analysis and code style

- [SQLite](https://www.sqlite.org/) as the database, in development, in the tests and, for now, in production

There is no frontend build: the API needs neither Node.js nor npm.

## Architecture

Quottos is an API-only Laravel application. Every endpoint lives under `/api/v1`, answers JSON:API documents, and is described by the OpenAPI document that [Scramble](https://scramble.dedoc.co/) generates from the code (`/docs/api`, `/docs/api.json`). `/` answers a small JSON:API document that links to them. A client of the API, such as a future website or app, is a separate project.

A request goes through these layers:

| Layer | Where | What it does |
| --- | --- | --- |
| Global middleware | `app/Http/Middleware`, `bootstrap/app.php` | Security headers on every response, and a usage log row for every `/api/v1` request |
| Routes | `routes/api.php` | `auth:sanctum` (a token), `verified` (a verified email) and the named rate limiters |
| Form Requests | `app/Http/Requests/Api/V1` | Validation, and authorization through the Policies, before the controller runs |
| Controllers | `app/Http/Controllers/Api/V1` | Thin: call one service method and return a JSON:API resource or `204` |
| Services | `app/Services` | Business rules, transactions and queries, one service per resource |
| Models and concerns | `app/Models` | Ownership (`HasCreator`), moderation (`HasModeration`), soft deletes for deleted accounts |
| Observers | `app/Observers` | The moderation history and the audit log, written as models change |
| Resources | `app/Http/Resources` | Laravel's `JsonApiResource` documents |
| Errors | `bootstrap/app.php` | Every error as a JSON:API error object |

The main decisions:

- **Authentication**: [Sanctum](https://laravel.com/docs/sanctum) personal access tokens, sent as `Authorization: Bearer <token>`. There are no sessions or cookies for the API. A new account must [verify its email address](#authentication) through the API before using anything but its account.
- **Ownership**: users create and own their authors, categories and quotes (`created_by`). Authors are names of the people quoted, not users. A quote can only use its creator's authors and categories.
- **Moderation**: every quote, author and category is `pending`, `approved` or `rejected`, and every edit sends it back to `pending`. An admin moderates a given revision, so a stale decision is refused. See [Moderation](#moderation).
- **Authorization**: every decision is a Policy (`app/Policies`), where admins pass in `before()`. Only published content (a quote approved with its author and categories) is ever shown to someone other than its owner. See [Who sees what](#who-sees-what).
- **Limits**: a [content quota](#content-quota) of 1000 quotes, authors and categories per account, and [rate limits](#rate-limits) per user or IP.
- **Records kept**: an append-only [moderation history](#moderation) and [audit log](#audit-log), a [usage log](#usage-log) of every API request and a log of [quote serves](#quote-serves). None of them is exposed by the API yet. The usage log and the quote serves grow with traffic, so they are only [kept 90 days](#log-retention) by default.
- **Scheduled cleanups**: every day, the scheduler (`routes/console.php`) deletes the expired password reset tokens and the logs past their retention. In production, a cron entry runs it.
- **Database**: SQLite, including the first production deployments. Transactions start in `IMMEDIATE` mode (`config/database.php`), because SQLite ignores `lockForUpdate()`: the transactions that check and then write (moderation, edits, the content quota, the last admin) run one after the other. Nothing is queued: mails are sent during the request, so no queue worker is needed.

The conventions the code follows (controllers, services, DTOs, policies, tests, …) are recorded in [`.ai/rules`](.ai/rules/index.md).

## Local Installation

> **Requires [PHP 8.5+](https://www.php.net/releases/)**.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed

composer dev
```

or use the setup script, then seed the database:

```bash
composer setup
php artisan db:seed

composer dev
```

The API is then at `http://localhost:8000/api/v1`.

### Seeded accounts

The seeders create authors, categories and quotes, plus two accounts that both use the password `password`:

| Email | Role |
| --- | --- |
| `admin@example.com` | Admin |
| `test@example.com` | User |

Both have a verified email address. Registering through the API always creates a regular user, who must verify their email before using the API. To make an existing user an admin:

```bash
php artisan app:make-admin jane@example.com
```

### Mail

Registering, changing your email and resetting your password send emails with a verification link or a reset token. `.env.example` sets `MAIL_MAILER=log`, so locally they are written to `storage/logs/laravel.log` instead of being sent: copy the link or token from there. To receive them in a real inbox, point the `MAIL_*` settings at an SMTP server, such as a local Mailpit (`MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`). The links point to `APP_URL`, whatever host the request was sent to, so it must be the URL the API is served at for their signature to match: `.env.example` sets `http://localhost:8000`, where `composer dev` serves it.

### Tests

The tests use the SQLite database `database/testing.sqlite` (see `.env.testing`). Create the empty file once:

```bash
touch database/testing.sqlite
```

Then run the whole Pest suite (unit, feature and architecture tests), or a part of it:

```bash
php artisan test
php artisan test tests/Feature/Http/Controllers/Api/V1/QuoteControllerTest.php
php artisan test --filter="moderation"
```

Mails are kept in memory during the tests (`MAIL_MAILER=array`), so nothing is sent.

### Command Line Goodies

Update every dependency to its latest version, then raise the constraints in `composer.json` to match
```bash
composer update -W
composer update:requirements
```

Run the code formatter
```bash
composer lint
```

Check formatting without modifying files
```bash
composer test:lint
```

Run static analysis (Larastan)
```bash
composer analyse
```

Run the whole quality gate: the Pint check, Larastan, then the Pest suite with the architecture tests. CI runs the same steps.
```bash
composer test
```

Check the installed packages against the security advisories. CI runs it too, and fails when Composer reports an advisory.
```bash
composer audit
```

Check that Scramble generates the API documentation without errors, then export the OpenAPI document. CI runs both, checks that the export is an OpenAPI 3.1 document with paths, and the test suite checks that its references all resolve.
```bash
php artisan scramble:analyze --fail-on-empty
php artisan scramble:export --path=storage/app/openapi.json
```

Delete the expired password reset tokens, and any access token that was given an expiry. Access tokens never expire otherwise, so the ones in use are always kept. The scheduler runs it every day.
```bash
php artisan app:prune-expired-tokens
```

Delete the usage log rows and quote serves older than `LOGS_RETENTION_DAYS` (see [Log retention](#log-retention)). The scheduler runs it every day.
```bash
php artisan app:prune-logs
```

Run the scheduler in the foreground, as the production cron entry would every minute
```bash
php artisan schedule:work
```

## Continuous integration

GitHub Actions (`.github/workflows/tests.yml`) runs on every push to `main` and every pull request, with PHP 8.5 and SQLite:

1. `composer install`
2. `composer audit`: fails on a security advisory
3. Pint, in check mode (`composer test:lint`)
4. Larastan (`composer analyse`)
5. `php artisan scramble:analyze --fail-on-empty`, then `scramble:export`: fails when the OpenAPI document can't be generated or has no paths. Scramble reads the models' columns from the database, so CI creates and migrates `database/database.sqlite` first.
6. Pest (`php artisan test`), with the architecture tests

Dependabot (`.github/dependabot.yml`) opens the weekly updates of the Composer packages and the GitHub Actions.

## API

The API lives under `/api/v1` and answers in [JSON:API](https://jsonapi.org/) (`application/vnd.api+json`).

The full reference, with every field and response, is at **`/docs/api`** (with `composer dev`, that's [http://localhost:8000/docs/api](http://localhost:8000/docs/api)). The OpenAPI document is at `/docs/api.json`.

Every response under `/api` is JSON, whatever the `Accept` header says, so an error never comes back as an HTML page or a redirect. Sending `Accept: application/vnd.api+json` is still good practice.

### Authentication

Quottos uses [Sanctum](https://laravel.com/docs/sanctum) access tokens, and every account must verify its email address before it can use the API. There is no web page in the flow: every step is an API request.

1. **Register** to get your first token. It's in `meta.token`.

   ```bash
   curl -X POST http://localhost:8000/api/v1/auth/register \
     -H "Accept: application/vnd.api+json" \
     -H "Content-Type: application/json" \
     -d '{"name": "Jane Doe", "email": "jane@example.com", "password": "secret", "password_confirmation": "secret"}'
   ```

   ```json
   {
       "data": {
           "id": "01a1bd00-8a2b-72d0-a4bb-95272c44182f",
           "type": "users",
           "attributes": {
               "name": "Jane Doe",
               "email": "jane@example.com",
               "email_verified_at": null,
               "is_admin": false,
               "created_at": "2026-11-08T21:11:31.000000Z",
               "updated_at": "2026-11-08T21:11:31.000000Z"
           }
       },
       "meta": {
           "token": "1|your-access-token",
           "token_type": "Bearer"
       }
   }
   ```

   Later, **log in** with `POST /api/v1/auth/login` (`email` and `password`). The response has the same shape, with a new token.

2. **Verify your email address.** Registering emails you a verification link, valid for 60 minutes. It isn't a page: send a `POST` to it, exactly as you got it, with your token.

   ```bash
   curl -X POST "http://localhost:8000/api/v1/auth/email/verify/01a1bd00-…/5e8f…?expires=1794266000&signature=…" \
     -H "Accept: application/vnd.api+json" \
     -H "Authorization: Bearer 1|your-access-token"
   ```

   It answers `204 No Content`, and `GET /auth/user` now shows an `email_verified_at` date. A link that was altered, has expired, or belongs to another account or to a previous email address answers `403`. `POST /auth/email/verification-notification` emails you a new link.

   Until your address is verified, your token only works for what verifying it needs: `GET` and `PATCH /auth/user` (to fix a mistyped email), the two verification endpoints, and logging out. Everything else answers `403` with `Your email address is not verified.` Changing your email address with `PATCH /auth/user` sends a link for the new address, and you must verify it again.

3. **Send the token** as a Bearer token on every other request.

   ```bash
   curl http://localhost:8000/api/v1/auth/user \
     -H "Accept: application/vnd.api+json" \
     -H "Authorization: Bearer 1|your-access-token"
   ```

4. **Tokens never expire**, so there is nothing to refresh: keep using the same token for as long as you need it. It only stops working once it is revoked, so revoke it when you're done:
   - `POST /auth/logout` revokes the token you sent, and answers `204 No Content`.
   - `POST /auth/logout-all` revokes all of your tokens, and answers `204 No Content`.
   - Changing your password (`PUT /auth/password`) revokes all of your tokens, including the one you sent: log in again with the new password. Resetting it revokes them all too.
   - Deleting your account revokes them all.

### Rate limits

Every request counts against the general limit, and some endpoints also count against a stricter one. Going over any of them answers `429`, with a `Retry-After` header that says how many seconds to wait.

| Limit | Applies to | Counted per |
| --- | --- | --- |
| 60 a minute | Every endpoint, the random quote included | User, or IP for guests |
| 30 a minute | Every request that creates, changes or deletes something with a token (`POST`, `PUT`, `PATCH`, `DELETE`). Reads don't count. | User |
| 5 a minute | `POST /auth/login` | Email and IP |
| 5 a minute | `POST /auth/register` | IP |
| 5 a minute, shared | `POST /auth/forgot-password`, `POST /auth/reset-password` | IP |
| 5 a minute, shared | `PUT /auth/password`, `DELETE /auth/user` (they check your password) | User |
| 6 a minute, shared | `POST /auth/email/verify/…`, `POST /auth/email/verification-notification`, `PATCH /auth/user` (they check a signature or send an email) | User |

These limit how fast you can call the API. How much content an account can keep is the separate [content quota](#content-quota).

### Endpoints

Every path starts with `/api/v1`. **Public** needs no token. **Account** needs any user's token, even before the email is verified. **Token** needs the token of a user whose email is verified, and **Admin** the token of a verified admin. Admins can call every endpoint and change anything.

| Method | Path | Access | Description |
| --- | --- | --- | --- |
| `POST` | `/auth/register` | Public | Create an account and get a token |
| `POST` | `/auth/login` | Public | Get a new token |
| `POST` | `/auth/forgot-password` | Public | Email yourself a password reset token |
| `POST` | `/auth/reset-password` | Public | Set a new password with the reset token |
| `POST` | `/auth/email/verify/{id}/{hash}` | Account | Verify your email address with the link from the email |
| `POST` | `/auth/email/verification-notification` | Account | Email yourself a new verification link |
| `POST` | `/auth/logout` | Account | Revoke the token you sent |
| `POST` | `/auth/logout-all` | Account | Revoke all of your tokens |
| `GET` | `/auth/user` | Account | Show your account |
| `PATCH` | `/auth/user` | Account | Change your name or email (a new email must be verified again) |
| `DELETE` | `/auth/user` | Token | Delete your account and its content (needs your password) |
| `PUT` | `/auth/password` | Token | Change your password (needs the current one) |
| `GET` | `/quotes/random` | Public | Get a random published quote, with its author and categories |
| `GET` | `/quotes` | Token | List your quotes and the published ones |
| `POST` | `/quotes` | Token | Create a quote (at most 1000 characters) with one of your authors and categories |
| `GET` | `/quotes/{id}` | Token | Show your quote or a published one |
| `PATCH` | `/quotes/{id}` | Owner | Update your quote |
| `DELETE` | `/quotes/{id}` | Owner | Delete your quote permanently |
| `GET` | `/authors`<br>`/categories` | Token | List your authors or categories |
| `POST` | `/authors`<br>`/categories` | Token | Create one |
| `GET` | `/authors/{id}`<br>`/categories/{id}` | Owner | Show yours |
| `PATCH` | `/authors/{id}`<br>`/categories/{id}` | Owner | Update yours |
| `DELETE` | `/authors/{id}`<br>`/categories/{id}` | Owner | Delete yours permanently, once no quote uses it |
| `PUT` | `/quotes/{id}/moderation`<br>`/authors/{id}/moderation`<br>`/categories/{id}/moderation` | Admin | Approve or reject it |
| `GET` | `/users` | Admin | List users |
| `GET` | `/users/{id}` | Token | Show your own account |
| `PATCH` | `/users/{id}` | Admin | Update a user, including the admin flag |
| `DELETE` | `/users/{id}` | Admin | Delete a user's account and its content |

On quotes, authors, categories and users, `PUT` works wherever `PATCH` does. Only their owner can change their quotes, authors and categories. Admins can see and change everything.

### Content quota

An account can own at most **1000 quotes, authors and categories in total**, for example 600 quotes, 250 authors and 150 categories. Admins too: the quota is about what an account keeps, whoever owns it. Creating a quote, an author or a category past it answers `409`, until the account deletes some of its content. This is a cap on stored content, not a rate limit: the rate limits below apply on top of it.

### Deleting

- Deleting a quote, author or category is **permanent**. An author or category that a quote still uses can't be deleted (`409`).
- Deleting an account, yourself with `DELETE /auth/user` or by an admin with `DELETE /users/{id}`, revokes its tokens and **soft deletes** the user with all of their quotes, authors and categories, in one transaction. They disappear from the API at once, and the email stays taken: it can't log in or register again.
- The content is soft deleted with the account's own deletion date, so restoring the account (there is no endpoint for it: `UserService::restore()`) brings back exactly what was deleted with it. What the user had deleted themselves was deleted permanently, and doesn't come back.

### Who sees what

Only approved content is ever shown to someone other than its owner. A quote is **published** when an admin approved it, its author and every one of its categories, since it is always shown with them.

- **Guests** only get a random published quote.
- **Users** see their own quotes, authors and categories whatever their status, and the published quotes of other users. Someone else's quote that isn't published answers `404`, as if it didn't exist, and so does someone else's author or category, published or not. Changing someone else's published quote answers `403`.
- **Admins** see everything.

### Moderation

Every quote, author and category has a moderation `status`: `pending`, `approved` or `rejected`, and a `revision` that counts the edits of its content.

```
new ──▶ pending ──▶ approved ──(edited)──▶ pending
           │
           └──────▶ rejected ──(edited)──▶ pending
```

- New ones start as `pending`, at revision 1.
- An admin approves or rejects a `pending` one. Only a pending resource can be moderated.
- Editing the content makes a new revision and sends it back to `pending`, whatever its status was: an approved quote stops being public until it is approved again, and a rejected one is resubmitted without its old rejection reason. The content is the name of an author or category, and the text, author or categories of a quote. An update that changes nothing keeps the status.

An admin decides with `PUT /{quotes|authors|categories}/{id}/moderation`, sending the `revision` they reviewed:

```json
{ "status": "rejected", "revision": 3, "rejection_reason": "This quote is misattributed." }
```

`status` is `approved` or `rejected`. `rejection_reason` is optional, and only allowed with `rejected`. The response is the moderated resource, whose attributes show the `status`, the `revision`, the `rejection_reason` and the `moderated_at` date.

The decision is refused with a `409` when the resource was edited after the reviewed revision (the admin would be judging content they haven't seen), or when it isn't pending anymore. Load the resource again, review its current `revision`, and decide again.

Every status a resource takes, from its creation on, is appended to a moderation history (`moderation_transitions`) with the previous and new status, the user who changed it, the rejection reason and the time. The history can't be changed or deleted through the application, and it outlives the resource. The API doesn't expose it.

### Filtering, sorting, including and pagination

The list endpoints take JSON:API-style query parameters:

```
GET /api/v1/quotes?filter[status]=approved&sort=-created_at&include=author,categories&page=2
```

| Parameter | Example | What it does |
| --- | --- | --- |
| `filter[name]` | `filter[mine]=1` | Keep only the matching resources. `0`/`1` filters also take `true`/`false`. |
| `sort` | `sort=-created_at,name` | Sort by one or more fields, comma-separated. A leading `-` sorts in descending order. The default is newest first. |
| `include` | `include=author,categories` | Add related resources to the `included` array. This works on the show endpoints too. Includes are one level deep: a show endpoint ignores a nested path such as `author.quotes`. |
| `fields[type]` | `fields[authors]=name` | Return only these attributes of a resource type. |
| `page`, `per_page` | `page=2&per_page=50` | Pick the page and its size: 15 by default, 100 at most. |

| Endpoint | Filters | Sorts | Includes |
| --- | --- | --- | --- |
| `GET /quotes` | `author`, `category`, `creator` (ids), `search` (text in the quote), `mine`, `status` | `created_at`, `content` | `author`, `categories`, `creator` |
| `GET /authors`<br>`GET /categories` | `name` (partial match), `mine`, `status` | `created_at`, `name` | `quotes`, `creator` |
| `GET /users` | `name`, `email` (partial match), `admin` | `created_at`, `name`, `email` | |
| `GET /quotes/random` | None: any filter answers `400` | | Always has the author and categories |

A filter that isn't in this table answers `400`. So does a sort or include that isn't listed, on the endpoints that list some.

Lists come with `links` (`first`, `last`, `prev`, `next`) and `meta` (`current_page`, `last_page`, `per_page`, `total`, …). The links keep the query parameters you sent.

### Errors

Every error is a [JSON:API error document](https://jsonapi.org/format/#error-objects) (`application/vnd.api+json`) with an `errors` array. Each error has the `status` (as a string), its `title` and a `detail`:

```json
{
    "errors": [
        {
            "status": "409",
            "title": "Conflict",
            "detail": "This author cannot be deleted while it still has quotes."
        }
    ]
}
```

A validation error (`422`) lists one error per failed rule, and its `source` names the field:

- `source.pointer` is a JSON pointer to a body field, such as `/content` or `/categories/0`.
- `source.parameter` is a query parameter of a `GET` request, such as `per_page` or `filter[category]`.

```json
{
    "errors": [
        {
            "status": "422",
            "title": "Unprocessable Content",
            "detail": "The content field is required.",
            "source": { "pointer": "/content" }
        },
        {
            "status": "422",
            "title": "Unprocessable Content",
            "detail": "The author id field is required.",
            "source": { "pointer": "/author_id" }
        }
    ]
}
```

Every `404` says `Resource not found.`, whether the resource doesn't exist or it's another user's author or category. With `APP_DEBUG=true`, each error also has a `meta` with the `exception`, `file`, `line` and `trace`.

| Status | When |
| --- | --- |
| `400` | The query asks for a filter, sort or include that isn't allowed |
| `401` | The token is missing or invalid |
| `403` | You can't do this: your email address isn't verified yet, a verification link is invalid, or you're changing someone else's published quote or calling an admin-only endpoint |
| `404` | It doesn't exist, or you may not see it: another user's author or category, or another user's quote that isn't published |
| `409` | It conflicts with other data: creating content past the 1000-record quota, deleting an author or category a quote still uses, demoting or deleting the last admin, or moderating a resource that was edited since the reviewed revision or isn't pending |
| `422` | The request body or query didn't pass validation |
| `429` | Too many requests. The `Retry-After` header says how many seconds to wait. |

### Audit log

Important actions are appended to the `audit_logs` table, with the user who acted (none from the command line), the record they acted on and the time:

| Event | When |
| --- | --- |
| `quote.created`, `author.created`, `category.created` | Content is created |
| `quote.edited`, … | Its content changes (with the new `revision` and the names of the changed attributes) |
| `quote.approved`, `quote.rejected`, … | An admin moderates it (with the revision, and the rejection reason) |
| `quote.moderation_reset`, … | An edit sends approved or rejected content back to pending |
| `quote.deleted`, … | Content is deleted permanently |
| `user.deleted` | An account is deleted, by its user or an admin (once, not for each piece of its content) |
| `user.promoted`, `user.demoted` | The admin flag changes |

The log keeps names and statuses, never attribute values, request bodies, passwords or tokens. It is written by model observers (`ContentAuditObserver`, `UserAuditObserver`), can't be changed or deleted through the application, and isn't exposed by the API.

### Usage log

Every request to `/api/v1`, unknown routes, `401`s and `429`s included, adds a row to `api_request_logs` for usage statistics:

| Column | Example |
| --- | --- |
| `user_id` | The user of the token, or `null` for a guest (a token sent to the random quote counts) |
| `method` | `GET` |
| `route_name` | `quotes.show`, or `null` for an unknown route |
| `route_pattern` | `/api/v1/quotes/{quote}`: the pattern, never the URL with its ids, so requests to one endpoint add up |
| `status_code` | `200`. Below `400` is a success |
| `duration_ms` | `12` |
| `created_at` | When it was answered |

Nothing else is kept: no body, header, query string, token or IP. The `LogApiRequests` middleware writes the row after the response has been sent, so it doesn't slow the response down, and a row that can't be written is reported without failing the request. There are no statistics endpoints yet. Rows are kept 90 days by default: see [Log retention](#log-retention).

### Quote serves

Each time `GET /quotes/random` serves a quote, a row is added to `quote_serves` with the quote, the user of the token sent (or `null` for a guest) and the time, so how often each quote is served stays queryable over time. A request that serves nothing (`400`, `404`) adds nothing. Deleting a quote permanently keeps its serves with a `null` quote, so totals don't change, and a deleted account keeps its ids, since it is only soft deleted. There are no statistics endpoints yet. Serves are kept 90 days by default: see [Log retention](#log-retention).

### Log retention

The usage log and the quote serves grow with every request, so they are kept for `LOGS_RETENTION_DAYS` days, 90 by default (`config/logs.php`). Every day, the scheduler runs `app:prune-logs`, which deletes the older rows a chunk at a time, so the API's own writes are never held up for long. `LOGS_RETENTION_DAYS=null` keeps them forever. The moderation history and the audit log are append-only, and never deleted.

### Security headers

Every response, errors included, has `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer` and `X-Frame-Options: DENY`. Every response but the HTML docs page also has `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`, so JSON opened in a browser can't load or run anything. Over HTTPS, `Strict-Transport-Security: max-age=31536000` keeps browsers on HTTPS. There is no `Permissions-Policy`: the CSP already stops the scripts that would use those browser features.

## Technical Specifications

This project follows a few important technical conventions:

- Responses follow the **[JSON:API](https://jsonapi.org/)** specification. Requests are plain JSON.
- Every endpoint returns a JSON:API resource, a collection of them, or `204 No Content`.
- Every error uses the same JSON:API error format.
- Every endpoint is versioned under `/api/v1`, rate limited, and documented at `/docs/api`.
- Every endpoint that needs a token also needs a verified email, except what verifying it needs.
- Every authorization decision is a Policy, and anything a user may not see answers `404`.

## Contributing

Contributions are welcome.  
Please read [CONTRIBUTING.md](CONTRIBUTING.md) before submitting a pull request.

## License

**Quottos** was created by **[Diogoagc](https://github.com/diogoagc)** and is open-source software licensed under the **[MIT License](LICENSE)**.
