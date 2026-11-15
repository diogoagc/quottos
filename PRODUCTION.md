# Quottos: Production Readiness

> First audit of commit `a8d895c` on **2026-11-10**. Checked again on **2026-11-15** against commit `a71aac3`: Laravel 13.42, Sanctum 4.4, PHP 8.5, SQLite.
>
> [Part 1](#part-1-checklist) is the checklist of what to fix or improve, most urgent first. [Part 2](#part-2-production-guide) is the complete guide to putting Quottos into production, from the server to the first admin. Tick the boxes as you go.

- [Verdict](#verdict)
- [Part 1: Checklist](#part-1-checklist)
  - [1.1 Blockers: fix before the first deployment](#11-blockers-fix-before-the-first-deployment)
  - [1.2 Important: right after launch, or before if you can](#12-important-right-after-launch-or-before-if-you-can)
  - [1.3 Enhancements](#13-enhancements)
  - [1.4 Already production-grade](#14-already-production-grade)
- [Part 2: Production guide](#part-2-production-guide)
  - [2.1 Where to host it](#21-where-to-host-it)
  - [2.2 What to create first](#22-what-to-create-first)
  - [2.3 Prepare the code](#23-prepare-the-code)
  - [2.4 Provision the server](#24-provision-the-server)
  - [2.5 The production `.env`](#25-the-production-env)
  - [2.6 First deployment](#26-first-deployment)
  - [2.7 nginx and HTTPS](#27-nginx-and-https)
  - [2.8 Create the first admin](#28-create-the-first-admin)
  - [2.9 Scheduler](#29-scheduler)
  - [2.10 Backups and restore](#210-backups-and-restore)
  - [2.11 Deploying updates](#211-deploying-updates)
  - [2.12 Smoke tests after every deployment](#212-smoke-tests-after-every-deployment)
  - [2.13 Monitoring](#213-monitoring)
  - [2.14 Using Laravel Forge instead](#214-using-laravel-forge-instead)
  - [2.15 Operations runbook](#215-operations-runbook)

---

## Verdict

**The code is ready. The server isn't yet.** The second audit found no authorization bypass and no data leak. It found two rate-limit gaps, and both are now fixed: login could be sprayed over many accounts from one IP ([S4](#s4)), and an account registered with someone else's email could flood their inbox ([S5](#s5)). Responses that carry a token are no longer cacheable ([E12](#e12)). What's left is the production setup: the cache store, real email, the database's location and its backups, the scheduler's cron entry, error alerts and log rotation ([1.1](#11-blockers-fix-before-the-first-deployment), [1.2](#12-important-right-after-launch-or-before-if-you-can)). Nothing needs a redesign.

| Check | Result |
| --- | --- |
| `php artisan test` | 790 passed (2050 assertions), on 2026-11-15 |
| `composer analyse` (Larastan, level 6) | No errors |
| `composer test:lint` (Pint) | Passed |
| `composer audit` | No security advisories |
| `php artisan optimize` (config, route, event and view caches) | Builds |
| Dev-only packages in `app`, `config`, `bootstrap`, `routes` | None, so `composer install --no-dev` is safe |
| Throwaway Pest tests, deleted afterwards | Confirmed [S1](#s1) and [S2](#s2), and that the S1 fix works |
| `EXPLAIN QUERY PLAN` on the testing database | Confirmed the full table scans in [I4](#i4) |

---

## Part 1: Checklist

### 1.1 Blockers: fix before the first deployment

#### Security

- [x] <a id="s1"></a>**S1. A nested `include` leaked other users' unpublished quotes.** Fixed.

  `GET /v1/quotes/{id}?include=author.quotes` on another user's **published** quote returns every quote of that author in `included`, pending and rejected ones too, with their `content` and `rejection_reason`. `include=categories.quotes` does the same through the categories, and deeper paths (`author.quotes.categories`) show unapproved categories. Any verified user can do it. A test confirmed it: another user's rejected quote and its rejection reason came back.

  **Why:** the list endpoints check `include` with Spatie Query Builder (`allowedIncludes`), so `author.quotes` answers `400` there. The show endpoints (`show`, and the responses of `store`, `update` and moderation) don't go through Query Builder. Laravel's `JsonApiResource` reads `include` itself and loads every path the resources' `$relationships` allow, up to 5 levels deep (`JsonApiResource::$maxRelationshipDepth`). The policy only checked the top-level quote. The random quote is not affected, because `includePreviouslyLoadedRelationships()` ignores the query string.

  **Fix:** includes are one level deep, which is all the README documents. `AppServiceProvider::configureJsonApiResources()` calls `JsonApiResource::maxRelationshipDepth(1)`, so a show endpoint ignores a nested path, while `include=author,categories,creator` still works. `QuoteControllerTest` proves that `include=author.quotes` and `include=categories.quotes` on another user's published quote leave their rejected quote out.

  Still open, and optional: check show includes against the same allow-list as the lists, so that an unknown include answers `400` everywhere instead of being ignored.

- [x] <a id="s2"></a>**S2. The `Host` header could poison the password reset email.** Fixed in the app; the nginx part is in [2.7](#27-nginx-and-https).

  During a request, Laravel builds every URL from the request's `Host` header, not from `APP_URL`. Anyone can send `POST /v1/auth/forgot-password` for a victim's email with `Host: evil.example`. The victim then gets a genuine email, from your domain, that tells them to send their reset token to `POST http://evil.example/v1/auth/reset-password`. A victim who follows it hands over their account. A test confirmed it: the email said exactly that. The verification link and the links in `/` are built the same way.

  The README already said "The links point to `APP_URL`". Now they do.

  **Fix:** three layers.
  1. `AppServiceProvider::configureUrls()` builds every URL from `APP_URL`, its scheme included (`URL::forceRootUrl()` and `URL::forceScheme()`). `PasswordResetTokenControllerTest` proves that a request sent to `https://evil.example` gets an email that points to the reset endpoint on `APP_URL`. Since links no longer follow the request's host, `APP_URL` must be the address the API is served at, locally too: `.env.example` now sets `http://localhost:8000`, the address of `composer dev`.
  2. `bootstrap/app.php` calls `$middleware->trustHosts()`, which trusts the host of `APP_URL` and its subdomains. Laravel only checks the host when the app reads the request's own URL, as it does for the pagination links and the signature check, and then answers `400` for another host. It's off in `local` and during tests, so no test covers it.
  3. On the server, nginx gets a catch-all `default_server` that drops requests for any other host before they reach PHP ([2.7](#27-nginx-and-https)).

- [x] <a id="s3"></a>**S3. Trust the proxy, if there is one in front of nginx.** Done in the code: set `TRUSTED_PROXIES` in the production `.env` to the proxy's IPs or CIDR ranges (`config/trustedproxy.php`), instead of editing `bootstrap/app.php`.

  No trusted proxies are configured. That is fine when nginx on the server terminates HTTPS itself, as in Part 2. Behind Cloudflare, a load balancer or any proxy that terminates TLS:
  - every client has the proxy's IP, so each per-IP rate limit (guests, register, password reset) becomes one bucket shared by everybody;
  - `$request->isSecure()` is false, so the app never sends `Strict-Transport-Security`;
  - signed verification links fail, because they are signed for `https://…` and checked against `http://…`.

  **Fix:** done. `config/trustedproxy.php` reads `TRUSTED_PROXIES`, which Laravel's `TrustProxies` middleware uses. Leave it empty when nginx on the server answers clients itself.

- [x] <a id="s4"></a>**S4. Login could be sprayed over many accounts.** Fixed.

  The `login` limiter counted per email and IP only. One IP could try 5 passwords on every email it liked, held back only by the general limit of 60 a minute, and each attempt made the server hash a password with Argon2id (64 MB), unknown emails included. Nothing capped the guesses on one account spread over many IPs either.

  **Fix:** `login` now has three limits: 5 a minute per email and IP, 20 a minute per IP, and 50 an hour per email. The last one is loose on purpose, so that someone who knows an email can't easily lock its owner out. `AccessTokenControllerTest` covers the two new limits.

- [x] <a id="s5"></a>**S5. An inbox could be flooded from your domain.** Fixed.

  Register an account with someone else's email, then ask for a new verification link 6 times a minute: about 8,600 emails a day reach that person, sent by your domain, which hurts its sending reputation. Registering could also send one email to any address every 12 seconds per IP, all day.

  **Fix:** `verification` adds 10 an hour per user to its 6 a minute, and `register` adds 20 an hour per IP to its 5 a minute. `EmailVerificationNotificationControllerTest` and `RegisteredUserControllerTest` cover them.

#### Configuration

- [x] <a id="c1"></a>**C1. Tune SQLite for concurrent requests.** Done: `config/database.php` has the three lines below, and `tests/Feature/Config/DatabaseTest.php` checks the pragmas. `migrate:fresh --seed` ran three times in a row on a WAL database, with `PRAGMA integrity_check` answering `ok` each time.

  Without these settings SQLite uses its rollback journal, where a writer blocks every reader, and nearly every request writes:
  - the usage log row (`api_request_logs`);
  - Sanctum's `last_used_at` on the token, on every authenticated request;
  - the rate limiter counters, with the `database` cache store ([C2](#c2));
  - a quote serve, on each random quote.

  What `config/database.php` sets, so the production `.env` needs nothing for it:

  ```php
  'busy_timeout' => env('DB_BUSY_TIMEOUT', 5000),
  'journal_mode' => env('DB_JOURNAL_MODE', 'wal'),
  'synchronous' => env('DB_SYNCHRONOUS', 'normal'),
  ```

  WAL lets reads run while a write is in progress. `busy_timeout` makes a writer wait up to 5 seconds for the lock, instead of PDO's much longer default. `NORMAL` is safe with WAL and much faster than `FULL`. WAL adds `-wal` and `-shm` files next to the database, so PHP must be able to write to its directory.

- [ ] <a id="c2"></a>**C2. Keep the rate limiter out of SQLite.**

  `.env.example` sets `CACHE_STORE=database`, and the rate limiters use the cache. Every request then also writes counters to the `cache` table, which costs one more write lock. Laravel doesn't clean up expired rows in that table on its own: it only removes an expired key when the same key is read again. So the keys for every IP and every email tried at login pile up forever.

  **Fix:** `CACHE_STORE=redis`. Redis is fast and atomic and expires keys by itself, and `phpredis` is already the configured client. On a server without Redis, `file` works as a fallback, but its counters are less exact under concurrent requests.

- [ ] <a id="c3"></a>**C3. Write a production `.env`.**

  [2.5](#25-the-production-env) has the full template. What matters most:
  - `APP_ENV=production`, spelled exactly. The strict password rules and the guard against `migrate:fresh` and `db:wipe` only apply then ([I7](#i7)).
  - `APP_DEBUG=false`. Otherwise every error answers with the exception, file, line and stack trace in `meta`.
  - `APP_URL=https://…`, the real public URL ([S2](#s2)).
  - Real `MAIL_*` settings ([C4](#c4)), `CACHE_STORE=redis` ([C2](#c2)) and an absolute `DB_DATABASE` path ([C5](#c5)).

- [ ] <a id="c4"></a>**C4. Set up a real mailer.**

  Nobody can verify their email or reset their password without email, and every new account must verify. `MAIL_MAILER=log` only writes the emails to the log. Use an SMTP provider: Postmark, Amazon SES, Mailgun, Brevo and Resend all offer SMTP, and `MAIL_MAILER=smtp` needs no new Composer package. Their API transports do, and adding a package needs approval. Verify the sending domain with SPF, DKIM and DMARC DNS records, and use an address on that domain for `MAIL_FROM_ADDRESS`.

- [ ] <a id="c5"></a>**C5. Keep the database outside the code, and back it up.**

  The default path, `database/database.sqlite`, is inside the checkout. Zero-downtime deployments (Forge, Envoyer, Deployer) create a fresh release directory on each deploy, so each release would start with an empty database. Set `DB_DATABASE` to an absolute path outside the code, such as `/var/lib/quottos/database.sqlite`, in a directory PHP can write to.

  Back it up daily with `sqlite3 .backup`, never with `cp` while it's in use, copy the backup off the server, and test a restore ([2.10](#210-backups-and-restore)).

- [ ] <a id="c6"></a>**C6. Never seed production. Create the first admin by hand.**

  `DatabaseSeeder` creates `admin@example.com` and `test@example.com`, both with the password `password`. In production, register through the API, verify the email, then run `php artisan app:make-admin` ([2.8](#28-create-the-first-admin)). Content needs an admin: nothing is published until one approves it.

- [ ] <a id="c7"></a>**C7. Host it on a server with a persistent disk.**

  SQLite means one server with a durable local disk: a VPS, set up by hand or with Laravel Forge. Platforms whose filesystem is ephemeral or replicated, such as Laravel Cloud and most container or serverless hosts, would lose the database on deploy or split it between instances, unless you attach a persistent volume. The other way out is a managed MySQL or PostgreSQL. `config/database.php` has the connections and `lockForUpdate()` then works natively, but that needs its own testing pass: the tests only run on SQLite, and the `lower(name)` unique indexes are raw SQL.

### 1.2 Important: right after launch, or before if you can

- [x] <a id="i1"></a>**I1. Access tokens never expire.** Decided: they are meant to last, and the docs now say so. The README and the API docs at `/docs/api` tell clients that there is nothing to refresh, and that a token works until it's revoked (logging out, logging out everywhere, a password change or reset, or deleting the account). `config/sanctum.php` keeps `'expiration' => null`.

- [x] <a id="i2"></a>**I2. Schedule the cleanups.** Done. `routes/console.php` runs three commands every day at midnight UTC (the app's time zone). Each calls an action in `app/Actions`, which does the database writes:
  - `app:prune-expired-tokens` deletes the expired password reset tokens, and any access token that was given an expiry. Tokens without one, which today is all of them, are always kept.
  - `app:prune-logs` deletes the logs past their retention ([I3](#i3)).
  - `app:prune-unverified-users` deletes the accounts that never verified their email ([I8](#i8)).

  On the server, the cron entry that runs the scheduler is still needed ([2.9](#29-scheduler)).

- [x] <a id="i3"></a>**I3. Keep the logs that grow with traffic for a limited time.** Done. `api_request_logs` gets a row for every API request, `429`s included, and `quote_serves` one for every random quote: one client at the 60-a-minute limit adds 86,400 rows a day. Both are now kept `LOGS_RETENTION_DAYS` days, 90 by default (`config/logs.php`). `app:prune-logs` deletes the older rows a chunk at a time, so a large backlog never holds the write lock for long. `LOGS_RETENTION_DAYS=null` keeps them forever. The audit log and the moderation history are append-only on purpose, and grow with content changes, not with traffic: they are kept.

- [x] <a id="i4"></a>**I4. Add the missing indexes.** Done, in the `add_indexes_to_quotes_category_quote_and_quote_serves_tables` migration. SQLite doesn't index foreign keys by itself, and `EXPLAIN QUERY PLAN` showed full table scans. It now shows index lookups:

  | Query | Before | After |
  | --- | --- | --- |
  | The random published quote, public | `SCAN category_quote` once per approved quote | `SEARCH category_quote USING INDEX category_quote_quote_id_index` |
  | The content quota count, on every create | `SCAN quotes` | `SEARCH quotes USING INDEX quotes_created_by_index` |
  | "This author still has quotes", before deleting | `SCAN quotes` | `SEARCH quotes USING COVERING INDEX quotes_author_id_index` |

  `quote_serves.quote_id` is indexed too, because deleting a quote sets the `quote_id` of its serves to null. The `user_id` and `actor_id` columns of the logs are left out, since nothing reads the logs by user yet. See [I15](#i15) for the one case where that may start to cost.

  The random quote still sorts every published quote by `RANDOM()`. That's fine for thousands of quotes. Far beyond that, pick a random offset from a count instead.

- [x] <a id="i5"></a>**I5. Decide what happens when the mailer fails.** Done without a queue: registering and `POST /auth/forgot-password` now report a failing mailer and answer as usual, so nothing answers `500` after the account was saved. The SMTP round trip still makes forgot-password slower for emails that have an account. Emails are sent during the request: the README chose that, so no queue worker is needed. The consequences:
  - When SMTP fails, `POST /auth/register` still answers `201` with the token, and the failure is reported. The user asks for a new link once mail works again.
  - `POST /auth/forgot-password` still answers `204`, but takes longer for emails that have an account. The impact is low, because registering already tells whether an email is taken.

  If those trade-offs ever matter, send queued versions of the two notifications (override `sendEmailVerificationNotification()` and `sendPasswordResetNotification()` on `User`) and run a queue worker under systemd or Supervisor. Until then, pick a reliable mail provider and get told about errors ([I6](#i6)).

- [ ] <a id="i6"></a>**I6. Get told about errors.** Today errors only land in `storage/logs`. Without a new dependency, set `LOG_STACK=daily,slack` and `LOG_SLACK_WEBHOOK_URL`. The `slack` channel shares `LOG_LEVEL`, so `LOG_LEVEL=error` sends every error to both. With approval for a new dependency, an error tracker such as Sentry, Flare or Laravel Nightwatch does better. Also add an external uptime monitor ([2.13](#213-monitoring)).

- [x] <a id="i7"></a>**I7. The strict password rules only apply in `production`.** Decided: kept as is. `configurePasswordDefaults()` applies the strict rule (12 characters, mixed case, numbers, symbols; the leaked-password check was removed, since it calls an external service) when `APP_ENV` is exactly `production`, and `Password::min(2)` everywhere else. So spell `APP_ENV=production` exactly on the production server ([C3](#c3)), and remember that any other environment, such as a staging server, accepts 2-character passwords.

- [x] <a id="i8"></a>**I8. Clean up accounts that never verify.** Done: `app:prune-unverified-users`, scheduled daily, force deletes the accounts that never verified their email after `UNVERIFIED_ACCOUNTS_RETENTION_DAYS` days (7 by default, `null` never). Admins are never pruned. Since emails can't be changed, an account that verified once stays verified. Registering with someone else's email holds that email for at most those 7 days, or until its real owner resets the password, which revokes every token of the account.

- [ ] <a id="i9"></a>**I9. Decide how long to keep deleted accounts.** Deleting an account soft deletes it, so its name, email and password hash stay forever. That's on purpose: it allows the `RestoreUser` action and keeps the email taken. An unverified account that an admin deletes is soft deleted too, so `app:prune-unverified-users`, which skips deleted accounts, never frees its email. If you have users in the EU, GDPR's right to erasure and storage limitation apply. Decide on a period after which deleted accounts are anonymized or deleted, and publish a privacy policy and terms of use, since users submit content. This is not legal advice: decide it with whoever is responsible for the service.

- [ ] <a id="i10"></a>**I10. Rotate the logs.** `LOG_STACK=single` writes one `laravel.log` that grows forever. Use `LOG_STACK=daily` with `LOG_DAILY_DAYS=14`, and `LOG_LEVEL=warning` (or `error`).

- [ ] <a id="i11"></a>**I11. Rate limit floods at the edge.** `LogApiRequests` writes a row in `terminate()` for every `/v1` request, including the ones the rate limiter refuses with `429`, so a flood still costs one SQLite write per request. Add a per-IP limit in nginx, set well above the app's own limits so it only stops floods ([2.7](#27-nginx-and-https)), or put a CDN or WAF in front ([S3](#s3)).

- [x] <a id="i12"></a>**I12. Make `/up` check the database.** Done: `configureHealthCheck()` listens to `DiagnosingHealth` and runs `select 1`, so `/up` answers `500` when the database can't be read, and the uptime monitor notices.

- [ ] <a id="i13"></a>**I13. Only deploy what CI passed.** CI tests every push but deploys nothing. Either deploy by hand once CI is green, or add a job that runs after the tests on `main` and calls the deployment hook ([2.14](#214-using-laravel-forge-instead)).

- [ ] <a id="i15"></a>**I15. Watch the daily prune of unverified accounts as the logs grow.** `app:prune-unverified-users` force deletes users. SQLite then sets `user_id` to null in `api_request_logs` and `quote_serves`, and `actor_id` in `audit_logs` and `moderation_transitions`. Those columns have no index, so SQLite scans each of those tables once for every deleted account. With a few hundred thousand log rows that's fast. With millions of rows and many unverified accounts a day, the nightly run may hold the write lock for seconds. If `database is locked` shows up in the logs around midnight, add an index on those four columns in a new migration.

- [x] <a id="i14"></a>**I14. Update the docs after these changes.** Done: the README covers token expiry, SQLite and retention, and `docs/QUOTTOS.md` and `docs/ARCHITECTURE.md` describe the rate limits of [S4](#s4) and [S5](#s5).

### 1.3 Enhancements

- [x] <a id="e1"></a>**E1. Make Sanctum token-only.** Done: `config/sanctum.php` has `'guard' => []`, so Sanctum only reads bearer tokens and never tries a session, and `'routes' => false`, so `/sanctum/csrf-cookie` is gone too.
- [ ] <a id="e2"></a>**E2. Prefix the tokens.** `SANCTUM_TOKEN_PREFIX=quottos_` makes a leaked token easy to recognize, and easy to match with a secret-scanning pattern. Existing tokens keep working.
- [x] <a id="e3"></a>**E3. Serve the docs without a session.** Done. `config/scramble.php` uses `[RestrictedDocsAccess::class]` alone, without the `web` group, so a visit to the public docs starts no session and sets no cookie. The `viewApiDocs` gate accepts guests.
- [ ] <a id="e4"></a>**E4. Tighten CORS once the clients are known.** `max_age` is `3600`, so browsers send a preflight at most once an hour. `CORS_ALLOWED_ORIGINS=*` is safe with bearer tokens, but once the frontend's address is known (such as `https://quottos.com`), list it there.
- [x] <a id="e5"></a>**E5. Make the login take the same time either way.** Done: `LogInUser` hashes the password when no account has the email, so a wrong email takes as long as a wrong password.
- [x] <a id="e6"></a>**E6. Mind bcrypt's 72 bytes.** Done: `config/hashing.php` is published with `argon2id` as the default driver, so `HASH_DRIVER` doesn't need setting. bcrypt reads only the first 72 bytes of a password and silently ignores the rest. A local database seeded with bcrypt hashes needs `migrate:fresh --seed`.
- [x] <a id="e7"></a>**E7. Lowercase the email in `app:make-admin`.** Done. Emails are stored in lowercase, and the command now lowercases the email it's given, so `Jane@Example.com` finds the account.
- [x] <a id="e8"></a>**E8. Stop request logging in maintenance mode.** Done. `LogApiRequests::terminate()` writes nothing while `php artisan down` is on, so maintenance mode stops the request log's writes.
- [x] <a id="e9"></a>**E9. Keep the seeder out of production.** Done: `configureCommands()` calls `SeedCommand::prohibit()` in production, so `db:seed` refuses to run there even with `--force`, and so does `migrate --seed`.
- [x] <a id="e10"></a>**E10. Take the pending updates.** Done: `laravel/framework` 13.42.0, `laravel/sanctum` 4.4.0 and `laravel/tinker` 3.1.0 are in `composer.lock`. Keep merging Dependabot's pull requests. After pulling, run `composer install`: an older `vendor/` makes `php artisan` fail in `config/scramble.php`.
- [ ] <a id="e11"></a>**E11. Raise Larastan's level.** The roadmap plans it: level 6 now, one step at a time.
- [x] <a id="e12"></a>**E12. Never cache a response that carries a token.** Done: logging in and registering answer with `Cache-Control: no-store`, so no browser or proxy keeps a copy of the token.
- [ ] <a id="e13"></a>**E13. Answer 400 for an unknown `include` on show endpoints.** The lists answer `400`, while a show endpoint ignores an unknown or nested include ([S1](#s1)). It leaks nothing, but the two disagree.

### 1.4 Already production-grade

You don't need to do anything about these:

- Tests (790, with architecture tests), Larastan, Pint and `composer audit` all run in CI, and Dependabot keeps the Composer packages and Actions up to date.
- Every error is a JSON:API error object, with no HTML and no redirects. Traces are only shown with `APP_DEBUG=true`, and every `404` says the same thing.
- Security headers come on every response (`nosniff`, `no-referrer`, `DENY`, a `default-src 'none'` CSP, and HSTS over HTTPS).
- Named rate limiters per user or IP, with strict buckets for login (per email + IP, per IP and per email), register, password reset, password checks and verification, and hourly caps on what sends emails.
- Every authorization decision is a Policy, private records answer `404`, and admins pass through `before()`.
- `is_admin` and `email_verified_at` aren't mass assignable, so users can't promote themselves.
- Strict passwords in production. A password change or reset revokes every token.
- Email verification with signed, expiring links, checked against the user and their current email.
- `DB::prohibitDestructiveCommands()` in production, and strict models elsewhere.
- `IMMEDIATE` transactions on SQLite, row locks where they matter, and unique-index fallbacks for races.
- UUIDv7 primary keys, so ids don't leak counts.
- The usage log stores no IP, body, header, query string or token, and the audit log stores no values or secrets.

---

## Part 2: Production guide

This guide sets Quottos up on one Ubuntu 24.04 LTS server with nginx, PHP-FPM 8.5, Redis and SQLite, with HTTPS from Let's Encrypt. The API is served at `api.quottos.com` and emails come from `quottos.com`: if yours differ, replace both throughout. [2.14](#214-using-laravel-forge-instead) maps the same steps to Laravel Forge.

**Launch order.** Follow the sections in order; each one assumes the ones before it:

1. [2.2](#22-what-to-create-first): accounts and DNS, which take time to propagate, so start them first.
2. [2.3](#23-prepare-the-code): CI is green on the commit you deploy.
3. [2.4](#24-provision-the-server) to [2.7](#27-nginx-and-https): server, `.env`, code, nginx and HTTPS.
4. [2.8](#28-create-the-first-admin): your admin account, which also proves that email works.
5. [2.9](#29-scheduler) and [2.10](#210-backups-and-restore): the cron entries for the cleanups and the backups.
6. [2.12](#212-smoke-tests-after-every-deployment) and [2.13](#213-monitoring): smoke tests, then monitoring, before telling anyone the API is live.

**Run every `php artisan` command as `quottos`** (`sudo -iu quottos`), never as root. A command run as root can create root-owned files in `storage/` or `bootstrap/cache/`, which PHP-FPM, running as `quottos`, then can't write: every request answers `500`.

### 2.1 Where to host it

| Choice | Fits Quottos? |
| --- | --- |
| A VPS (Hetzner, DigitalOcean, Linode, OVH, …) set up by hand | Yes: this guide |
| A VPS managed by Laravel Forge | Yes: [2.14](#214-using-laravel-forge-instead) |
| Laravel Cloud, containers, serverless | Not with SQLite, unless you attach a persistent volume ([C7](#c7)) |

1 vCPU and 1 to 2 GB of RAM are plenty to start. Turn on the provider's snapshots too: they're cheap insurance on top of [2.10](#210-backups-and-restore).

### 2.2 What to create first

- [ ] **The `api.quottos.com` DNS records**: an `A` record (and `AAAA` for IPv6) pointing to the server.
- [ ] **The server**: Ubuntu 24.04 LTS, reachable with your SSH key.
- [ ] **A mail provider account**, with `quottos.com` verified as a sending domain (its SPF, DKIM and DMARC DNS records) and SMTP credentials ([C4](#c4)).
- [ ] **Off-site storage for backups**: an S3, Backblaze B2 or Cloudflare R2 bucket, with an access key limited to that bucket.
- [ ] **An uptime monitor**, such as UptimeRobot, Better Stack or Oh Dear.
- [ ] **Somewhere to receive error alerts**: a Slack webhook or an error tracker ([I6](#i6)).
- [ ] **A password manager entry** for the production `.env`, which holds `APP_KEY` and the SMTP password.

### 2.3 Prepare the code

1. No code change is needed. If a proxy or CDN (Cloudflare, a load balancer) will sit in front of nginx, note its IP ranges for `TRUSTED_PROXIES` in [2.5](#25-the-production-env) ([S3](#s3)).
2. Run the quality gate, which runs the same steps as CI:

   ```bash
   composer test
   ```

3. Commit, push to `main`, and wait for the GitHub Actions run to pass.

### 2.4 Provision the server

Run these as a sudo user on the new server.

**System updates, automatic security updates, firewall and SSH.**

```bash
sudo apt update && sudo apt full-upgrade -y
sudo apt install -y unattended-upgrades fail2ban ufw
sudo dpkg-reconfigure -plow unattended-upgrades
```

Allow SSH with keys only: in `/etc/ssh/sshd_config`, set `PasswordAuthentication no` and `PermitRootLogin prohibit-password`. Check that your key works in a second terminal, then run:

```bash
sudo systemctl reload ssh
```

**PHP 8.5, nginx, Redis, SQLite and Certbot.** Ubuntu 24.04 doesn't ship PHP 8.5, so use the `ondrej/php` PPA:

```bash
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y nginx git unzip curl sqlite3 redis-server certbot python3-certbot-nginx rclone \
  php8.5-fpm php8.5-cli php8.5-sqlite3 php8.5-mbstring php8.5-xml php8.5-curl php8.5-intl php8.5-zip php8.5-redis

php -v                                          # PHP 8.5.x
php -m | grep -i -E 'opcache|pdo_sqlite|redis'  # OPcache is built into PHP 8.5
redis-cli ping                                  # PONG; Ubuntu's Redis only listens on localhost
```

Open the firewall to SSH and web traffic only:

```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable
```

**Composer.** Check the installer's signature before running it:

```bash
cd /tmp
curl -sS https://getcomposer.org/installer -o composer-setup.php
EXPECTED="$(curl -sS https://composer.github.io/installer.sig)"
ACTUAL="$(php -r "echo hash_file('sha384', 'composer-setup.php');")"
[ "$EXPECTED" = "$ACTUAL" ] && php composer-setup.php --quiet && sudo mv composer.phar /usr/local/bin/composer
rm -f composer-setup.php
composer --version
```

**A user for the app, and its directories.** The app runs as `quottos`. The code, the database and the backups each get their own directory:

```bash
sudo adduser --disabled-password --gecos "" quottos
sudo mkdir -p /var/www/quottos /var/lib/quottos /var/backups/quottos
sudo chown quottos:quottos /var/www/quottos /var/lib/quottos /var/backups/quottos
sudo chmod 750 /var/lib/quottos /var/backups/quottos
```

| Path | What |
| --- | --- |
| `/var/www/quottos` | The code (nginx serves `public/`) |
| `/var/lib/quottos/database.sqlite` | The database, with its `-wal` and `-shm` files |
| `/var/backups/quottos` | Local backups, before they're copied off the server |

**PHP settings for production.** Create `/etc/php/8.5/fpm/conf.d/99-quottos.ini`:

```ini
expose_php = Off
display_errors = Off
log_errors = On
memory_limit = 256M
post_max_size = 2M
upload_max_filesize = 1M

opcache.enable = 1
opcache.memory_consumption = 128
opcache.max_accelerated_files = 20000
; Code changes are picked up when PHP-FPM reloads, which every deployment does.
opcache.validate_timestamps = 0

realpath_cache_size = 4096K
realpath_cache_ttl = 600
```

**A PHP-FPM pool that runs as `quottos`.** Create `/etc/php/8.5/fpm/pool.d/quottos.conf`:

```ini
[quottos]
user = quottos
group = quottos

listen = /run/php/quottos.sock
listen.owner = www-data
listen.group = www-data

pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 4
pm.max_requests = 500
```

Ten workers suit 1 to 2 GB of RAM. More workers don't add SQLite write throughput, since one write runs at a time. Then disable the default pool and reload PHP-FPM:

```bash
sudo mv /etc/php/8.5/fpm/pool.d/www.conf /etc/php/8.5/fpm/pool.d/www.conf.disabled
sudo systemctl reload php8.5-fpm
```

**Let `quottos` reload PHP-FPM**, which deployments need because of `opcache.validate_timestamps = 0`. Run `sudo visudo -f /etc/sudoers.d/quottos` and add:

```
quottos ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.5-fpm
```

### 2.5 The production `.env`

This replaces `.env.example` entirely. Keep a copy in the password manager.

```dotenv
APP_NAME=Quottos
APP_ENV=production
# Generated once by `php artisan key:generate --force`. Never regenerate it casually (see 2.15).
APP_KEY=
APP_DEBUG=false
APP_URL=https://api.quottos.com

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US

APP_MAINTENANCE_DRIVER=file

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning
LOG_DEPRECATIONS_CHANNEL=null
# With I6: LOG_STACK=daily,slack, LOG_LEVEL=error and LOG_SLACK_WEBHOOK_URL=https://hooks.slack.com/…

DB_CONNECTION=sqlite
DB_DATABASE=/var/lib/quottos/database.sqlite
DB_FOREIGN_KEYS=true
# WAL, a 5-second busy timeout and NORMAL sync are config/database.php's defaults (C1).

# No route starts a session (the API uses tokens, and the docs page has no session either). These are safe defaults.
SESSION_DRIVER=file
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true

# * lets any website call the API from a browser, which is safe with bearer tokens. Once the frontend is live, list its
# addresses instead, e.g. https://quottos.com,https://www.quottos.com (E4).
CORS_ALLOWED_ORIGINS=*

# Empty when nginx on the server answers clients itself. Behind Cloudflare or a load balancer, their IPs or ranges (S3).
TRUSTED_PROXIES=

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
# Nothing is queued. `sync` runs anything that ever gets queued right away, instead of leaving it waiting for a
# worker that doesn't exist. Switch to `database` or `redis` when you add a worker (I5).
QUEUE_CONNECTION=sync

CACHE_STORE=redis
CACHE_PREFIX=quottos-cache-

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

MAIL_MAILER=smtp
# null with port 587 upgrades the connection with STARTTLS. For port 465, set MAIL_SCHEME=smtps.
MAIL_SCHEME=null
MAIL_HOST=smtp.your-provider.example
MAIL_PORT=587
MAIL_USERNAME=your-smtp-username
MAIL_PASSWORD=your-smtp-password
MAIL_FROM_ADDRESS="no-reply@quottos.com"
MAIL_FROM_NAME="${APP_NAME}"

# Access tokens never expire (I1). The prefix only marks new tokens (E2).
SANCTUM_TOKEN_PREFIX=quottos_

# Days the usage log and the quote serves are kept (I3). null keeps them forever.
LOGS_RETENTION_DAYS=90

# Days an account that never verified its email is kept before it is deleted (I8). null keeps them forever.
UNVERIFIED_ACCOUNTS_RETENTION_DAYS=7

API_VERSION=1.0.0
```

After any later change to `.env`, run `php artisan optimize` and reload PHP-FPM. The configuration is cached, so changes are ignored until then.

### 2.6 First deployment

As `quottos`:

```bash
sudo -iu quottos

git clone https://github.com/diogoagc/quottos.git /var/www/quottos
cd /var/www/quottos

touch .env
chmod 600 .env
nano .env                       # paste the whole template from 2.5, with your SMTP values

composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

php artisan key:generate --force   # once, ever

touch /var/lib/quottos/database.sqlite
chmod 640 /var/lib/quottos/database.sqlite
php artisan migrate --force        # never --seed (C6)

php artisan optimize               # caches config, routes, events and views
php artisan scramble:cache         # caches the OpenAPI document for /docs/api

php artisan about --only=environment   # check: production, debug OFF, URL https://api.quottos.com
php artisan schedule:list              # the three prune commands, daily
exit

sudo systemctl reload php8.5-fpm
```

If the repository is private, clone over SSH with a read-only deploy key instead. As `quottos`, run `ssh-keygen -t ed25519 -N "" -f ~/.ssh/id_ed25519`, and add `~/.ssh/id_ed25519.pub` to the repository's **Settings → Deploy keys**.

### 2.7 nginx and HTTPS

**1. A temporary HTTP server, so Certbot can prove you own the domain.** Create `/etc/nginx/sites-available/quottos`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name api.quottos.com;
    root /var/www/quottos/public;
}
```

```bash
sudo ln -s /etc/nginx/sites-available/quottos /etc/nginx/sites-enabled/quottos
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
sudo certbot certonly --nginx -d api.quottos.com --deploy-hook "systemctl reload nginx"
```

Certbot installs a timer that renews the certificate. Check renewal with `sudo certbot renew --dry-run`.

**2. The real configuration.** Replace `/etc/nginx/sites-available/quottos` with:

```nginx
# Any request for another host is dropped without an answer (S2).
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    listen 443 ssl default_server;
    listen [::]:443 ssl default_server;
    ssl_reject_handshake on;
    server_name _;
    return 444;
}

# HTTP to HTTPS.
server {
    listen 80;
    listen [::]:80;
    server_name api.quottos.com;
    return 301 https://api.quottos.com$request_uri;
}

server {
    # Ubuntu 24.04 ships nginx 1.24, which takes `http2` on the listen line. From nginx 1.25.1, `http2 on;` replaces it.
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name api.quottos.com;

    ssl_certificate /etc/letsencrypt/live/api.quottos.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/api.quottos.com/privkey.pem;

    root /var/www/quottos/public;
    index index.php;
    charset utf-8;
    server_tokens off;
    client_max_body_size 1m;

    # I11: a coarse flood guard per IP, well above the app's own limits.
    limit_req zone=quottos burst=40 nodelay;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/quottos.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

The app sets the security headers itself, HSTS included, because `fastcgi_params` passes `HTTPS=on`.

`limit_req_zone` must be declared at the `http` level. Create `/etc/nginx/conf.d/quottos-limits.conf`:

```nginx
limit_req_zone $binary_remote_addr zone=quottos:10m rate=10r/s;
limit_req_status 429;
```

Then test and reload:

```bash
sudo nginx -t && sudo systemctl reload nginx
```

### 2.8 Create the first admin

Registering needs working email, which you need anyway.

1. Register with your own email:

   ```bash
   curl -X POST https://api.quottos.com/v1/auth/register \
     -H "Accept: application/vnd.api+json" -H "Content-Type: application/json" \
     -d '{"name": "Your Name", "email": "you@example.com", "password": "<strong password>", "password_confirmation": "<strong password>"}'
   ```

   The production password rule applies: at least 12 characters, mixed case, a number and a symbol. Keep the `meta.token` from the response.
2. Open the verification email and `POST` to its link with the token:

   ```bash
   curl -X POST "<the link from the email, in quotes>" -H "Accept: application/vnd.api+json" -H "Authorization: Bearer <token>"
   ```

3. Make the account an admin:

   ```bash
   sudo -iu quottos php /var/www/quottos/artisan app:make-admin you@example.com
   ```

Add a second admin the same way, so that one lost account doesn't lock you out of moderation. The app never lets the last admin be demoted or deleted.

### 2.9 Scheduler

The scheduler runs `app:prune-expired-tokens`, `app:prune-logs` and `app:prune-unverified-users` every day at midnight ([I2](#i2)), but only if something calls it every minute. Run it as `quottos`: run `sudo -iu quottos crontab -e` and add:

```cron
* * * * * cd /var/www/quottos && php artisan schedule:run >> /dev/null 2>&1
```

Check it with `sudo -iu quottos php /var/www/quottos/artisan schedule:list`.

### 2.10 Backups and restore

**The backup script.** Configure an rclone remote for the off-site bucket first (`sudo -iu quottos rclone config`, named `offsite` here). Then create `/home/quottos/backup.sh`, owned by `quottos` and executable (`chmod 750`):

```bash
#!/usr/bin/env bash
set -euo pipefail

DB=/var/lib/quottos/database.sqlite
DIR=/var/backups/quottos
FILE="$DIR/quottos-$(date -u +%Y%m%dT%H%M%SZ).sqlite"

# A consistent copy, even while the app writes (never cp a live WAL database).
sqlite3 "$DB" ".backup '$FILE'"
[ "$(sqlite3 "$FILE" 'PRAGMA integrity_check;')" = "ok" ]

gzip "$FILE"
rclone copy "$FILE.gz" offsite:quottos-backups/

# Keep two weeks on the server. Set the bucket's own lifecycle rule for the off-site copies.
find "$DIR" -name 'quottos-*.sqlite.gz' -mtime +14 -delete
```

**Run it nightly**, in `quottos`'s crontab:

```cron
15 3 * * * /home/quottos/backup.sh >> /var/backups/quottos/backup.log 2>&1
```

**Restore.** Stop PHP-FPM, so no request reaches the database while its files are swapped: maintenance mode stops the request log ([E8](#e8)), but stopping PHP is the only way to be sure. Make sure no backup or scheduled command is running meanwhile.

```bash
sudo systemctl stop php8.5-fpm

sudo -u quottos sh -c '
  cd /var/lib/quottos
  mkdir -p broken
  for file in database.sqlite database.sqlite-wal database.sqlite-shm; do
    [ -e "$file" ] && mv "$file" broken/
  done
  gunzip -c /var/backups/quottos/quottos-<timestamp>.sqlite.gz > database.sqlite
  chmod 640 database.sqlite
'

sudo systemctl start php8.5-fpm
```

Test a restore once a month on another machine, or into a scratch directory: a backup you've never restored isn't a backup yet.

### 2.11 Deploying updates

**The deploy script.** Create `/home/quottos/deploy.sh`, owned by `quottos` and executable:

```bash
#!/usr/bin/env bash
set -euo pipefail
cd /var/www/quottos

/home/quottos/backup.sh                  # a fresh backup before any migration
php artisan down --retry=30              # the API answers 503 with Retry-After: 30

git pull --ff-only origin main
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
php artisan migrate --force
php artisan optimize
php artisan scramble:cache               # replaces the cached OpenAPI document
sudo systemctl reload php8.5-fpm         # OPcache picks up the new code

php artisan up
```

Run it as `quottos`, once CI is green on the commit:

```bash
sudo -iu quottos /home/quottos/deploy.sh
```

If a step fails, the script stops with the API still in maintenance mode. That's deliberate: fix the problem, and run it again or `php artisan up`.

**Rolling back.** Code is easy: revert the commit on `main` and deploy again. Migrations are not. `DB::prohibitDestructiveCommands()` blocks `migrate:rollback` in production, on purpose. Undo a bad migration with a new forward migration, or by restoring the backup the deploy script just took ([2.10](#210-backups-and-restore)).

**Zero downtime.** The in-place script above takes the API down for a few seconds. For deployments with no downtime, use Forge's zero-downtime deployments, Envoyer or Deployer: they build each release in its own directory and switch a symlink. The database already lives outside the code ([C5](#c5)). `storage/` and `.env` must be shared between releases, which those tools do for you.

### 2.12 Smoke tests after every deployment

```bash
# The root answers JSON:API, and its links use https://api.quottos.com.
curl -si https://api.quottos.com/ | head -20

# The health check answers 200.
curl -si https://api.quottos.com/up | head -1

# A published quote, or a 404 until an admin publishes one.
curl -si https://api.quottos.com/v1/quotes/random -H "Accept: application/vnd.api+json"

# An unknown route answers a JSON:API 404, without a "meta" trace (APP_DEBUG is off).
curl -s https://api.quottos.com/v1/nope

# The security headers are there, HSTS included.
curl -sI https://api.quottos.com/v1/quotes/random | grep -i -E 'strict-transport|content-security|x-content-type|x-frame'

# Another Host gets no answer, a 421 or a 400: never a 200 with evil.example in the links (S2).
curl -si https://api.quottos.com/ -H "Host: evil.example" | head -5

# The docs load.
curl -s -o /dev/null -w "%{http_code}\n" https://api.quottos.com/docs/api
```

After the first deployment, also run the whole flow by hand once: register with a real mailbox, receive and use the verification link, log in, create an author, a category and a quote, approve the three as an admin, and get the quote from `/v1/quotes/random`.

### 2.13 Monitoring

| What | How |
| --- | --- |
| Uptime | An external monitor on `https://api.quottos.com/up` (it checks the database too, [I12](#i12)) and on `/v1/quotes/random`, every minute |
| Errors | Slack alerts or an error tracker ([I6](#i6)) |
| Certificate | Certbot renews it. Most uptime monitors also warn before a certificate expires. |
| Backups | Check that the bucket gets a new file every night, or have the backup cron ping a heartbeat monitor |
| Disk | The database, logs and backups all grow. Alert at 80% full. |
| SQLite contention | `database is locked` in the logs, or a rising `duration_ms` in `api_request_logs`, means it's time to look at [C7](#c7)'s managed database |

### 2.14 Using Laravel Forge instead

Forge automates most of 2.4 to 2.11. The details of its interface change, so check them against Forge's documentation.

| Step | In Forge |
| --- | --- |
| Server (2.4) | Create a server with Ubuntu 24.04 and PHP 8.5. No database server is needed for SQLite. Redis comes with Forge's app servers. |
| Site | Add `api.quottos.com` as a Laravel site with the web directory `/public`, and connect the GitHub repository on the `main` branch |
| `.env` (2.5) | Paste it in the site's environment editor, with `DB_DATABASE=/home/forge/quottos-data/database.sqlite`, a directory you create outside the site |
| HTTPS (2.7) | Request a Let's Encrypt certificate on the site |
| Unknown hosts (S2) | Check that unknown hosts get no answer, with the `Host: evil.example` smoke test in 2.12 |
| Deploy script (2.11) | Keep Forge's Laravel script. Make sure `composer install` has `--no-dev`, then add `php artisan optimize` and `php artisan scramble:cache` after `php artisan migrate --force` |
| Zero downtime | Can be turned on: the database is already outside the releases, and Forge shares `storage/` and `.env` |
| Scheduler (2.9) | Add a scheduled job that runs `php artisan schedule:run` in the site directory every minute |
| Backups (2.10) | Forge's database backups are made for MySQL, MariaDB and PostgreSQL. Use the script from 2.10 as a scheduled job instead. |
| Deploy on green CI (I13) | Copy the site's deployment trigger URL into a GitHub secret, such as `FORGE_DEPLOY_URL`, and call it from a job that runs after the tests |

That last job, added to `.github/workflows/tests.yml`:

```yaml
  deploy:
    needs: tests
    if: github.event_name == 'push' && github.ref == 'refs/heads/main'
    runs-on: ubuntu-latest
    steps:
      - name: Trigger the Forge deployment
        run: curl -fsS -X POST "${{ secrets.FORGE_DEPLOY_URL }}"
```

### 2.15 Operations runbook

| Task | How |
| --- | --- |
| Read the app's logs | `/var/www/quottos/storage/logs/laravel-YYYY-MM-DD.log` |
| Read the web server's logs | `/var/log/nginx/access.log` and `error.log`, and `journalctl -u php8.5-fpm` |
| Change a setting | Edit `.env`, then `php artisan optimize` and `sudo systemctl reload php8.5-fpm` |
| Maintenance mode | `php artisan down --retry=60`, then `php artisan up`. The API answers `503` as JSON. |
| Make a user an admin | `php artisan app:make-admin someone@example.com` |
| Prune now, without waiting for midnight | `php artisan app:prune-expired-tokens`, `php artisan app:prune-logs` and `php artisan app:prune-unverified-users` |
| Change how long the logs are kept | Set `LOGS_RETENTION_DAYS` in `.env` (`null` keeps them forever), then `php artisan optimize` |
| Restore a deleted account | `php artisan tinker`, then `app(\App\Actions\User\RestoreUser::class)->handle(\App\Models\User::query()->withTrashed()->where('email', 'someone@example.com')->firstOrFail());` |
| Revoke every token of a user | `php artisan tinker`, then `\App\Models\User::query()->where('email', 'someone@example.com')->firstOrFail()->tokens()->delete();` |
| Rotate `APP_KEY` | `php artisan key:generate --show` prints a new key. Move the current key to `APP_PREVIOUS_KEYS`, put the new one in `APP_KEY`, then `php artisan optimize` and reload PHP-FPM. Verification links already sent keep working. |
| Update dependencies | Merge Dependabot's pull requests once CI is green, then deploy. Run `composer audit` on the server now and then too. |
| Check the database | `sqlite3 /var/lib/quottos/database.sqlite 'PRAGMA integrity_check;'` once a month. After a large prune, `VACUUM` gives the space back: it locks the database, so run it in maintenance mode. |
| Outgrow SQLite | When writes queue up ([2.13](#213-monitoring)) or you need a second server, move to MySQL or PostgreSQL ([C7](#c7)) |
