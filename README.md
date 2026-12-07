# What Is an API? A Simple Explanation, with a Real REST API Built in Laravel

**API** stands for **Application Programming Interface**: a set of rules that lets one program ask another program for data, or ask it to do something, and get an answer back. When a weather app shows the forecast, a shop shows a map, or you pay online, an API is doing the talking behind the scenes.

This repository explains what an API is in plain words, then shows a complete, real one you can read, run and copy: **Quottos**, an open-source quotes API built with Laravel.

## What is an API?

An API is a **contract between two programs**. One program, the **client**, sends a **request** written by the rules. The other, the **server**, does the work and sends back a **response**. The client never needs to know how the server works inside: only what it can ask for and what it will get back.

Think of a restaurant. You (the client) don't walk into the kitchen (the server). You read the menu (the API documentation), tell the waiter what you want (the request), and the waiter brings your dish (the response). The kitchen can change its recipes, buy new ovens or hire new cooks: as long as the menu stays the same, you still get what you ordered.

### How does an API work?

Most APIs today are **web APIs**. The client sends an HTTP request to a URL, and the server answers with data, usually in **JSON**, a text format that programs in every language can read. Here's a real example, asking Quottos for a random quote. Paste it into a terminal to try it:

```bash
curl https://api.quottos.com/v1/quotes/random
```

```json
{
    "data": {
        "type": "quotes",
        "id": "01a1bd00-9c3e-7e21-b0a4-2c5f6a7b8c9d",
        "attributes": {
            "content": "The best revenge is not to be like your enemy.",
            "created_at": "2026-11-09T09:00:00.000000Z"
        }
    }
}
```

*(The response is shortened: the real one also includes the quote's author and categories.)*

The client could be a website, a mobile app, a smartwatch or another server: they all ask the same API in the same way, and each shows the quote however it likes.

### What is a REST API?

**REST** is the most common style for web APIs. A REST API:

- organizes its data as **resources**, each with its own URL, like `/quotes` or `/quotes/{id}`;
- uses the standard **HTTP methods** to say what to do with them;
- treats every request on its own: the request carries everything the server needs, such as who is asking.

| Method | Meaning | Example |
| --- | --- | --- |
| `GET` | Read | `GET /quotes` lists quotes |
| `POST` | Create | `POST /quotes` creates a quote |
| `PATCH` or `PUT` | Change | `PATCH /quotes/{id}` updates a quote |
| `DELETE` | Remove | `DELETE /quotes/{id}` deletes a quote |

### The API words you'll meet

| Word | What it means | In Quottos |
| --- | --- | --- |
| **Endpoint** | One URL and method the API answers | `GET /v1/quotes/random` |
| **Request body** | The data a client sends, usually JSON | `{"content": "…", "author_id": "…"}` |
| **Status code** | A number that says how the request went: `2xx` it worked, `4xx` the client made a mistake, `5xx` the server failed | `201` created, `404` not found, `429` too many requests |
| **Authentication** | Proving who is asking, often with a secret **token** sent in a header | `Authorization: Bearer <token>` |
| **Authorization** | Deciding what the caller may do | Only admins can approve quotes |
| **Rate limit** | A cap on how many requests a caller can make, to keep the API fair and safe | 60 requests a minute |
| **Pagination** | Splitting a long list into pages | `GET /quotes?page=2` |
| **Versioning** | Keeping old clients working when the API changes, often with a version in the URL | `/v1` |
| **Documentation** | The "menu": every endpoint, what it takes and what it answers, often as an **OpenAPI** document | `/docs/api` |
| **JSON:API** | A standard shape for JSON responses, so clients know where to find the data | `{"data": {"type", "id", "attributes"}}` |

### API vs. website

A website answers **pages for people** to read. An API answers **data for programs** to use. The same API can feed a website, a mobile app and a partner's system at the same time, which is why so many products are built "API first". Quottos is an API only: even its home URL answers JSON, not a page. Its website, [quottos.com](https://quottos.com), is a separate application that gets its quotes from the API, like any other client.

### Why do APIs matter?

- **One backend, many clients**: write the rules once, use them from every app.
- **Safety**: the API decides what each caller may see and do, so the database is never exposed directly.
- **Freedom to change**: the server can be rewritten without breaking clients, as long as the contract holds.
- **Automation**: programs can talk to each other with no human in between.

## Meet Quottos

[![tests](https://github.com/diogoagc/quottos/actions/workflows/tests.yml/badge.svg)](https://github.com/diogoagc/quottos/actions/workflows/tests.yml)

**Quottos** is a real REST API that puts all of the above into practice. It serves quotes, and it's built with [Laravel 13](https://laravel.com/) and PHP 8.5 to be **read and learned from**: a clean, fully tested and documented codebase you can study, or use as the starting point of your own API.

Quottos is live:

- **The website**: [quottos.com](https://quottos.com).
- **The API**: [api.quottos.com](https://api.quottos.com), with every endpoint under `https://api.quottos.com/v1`.
- **The API documentation**: [api.quottos.com/docs/api](https://api.quottos.com/docs/api).

You can call the API without installing anything, or [run your own copy locally](#installation).

What it does:

- **Random quotes for everyone**: one request, no account needed.
- **Accounts through the API**: register, verify your email, log in with tokens, reset a forgotten password.
- **Personal collections**: each user manages their own authors, categories and quotes.
- **Moderation**: admins approve or reject every quote, author and category before anyone else sees it, and every edit goes back to review.
- **Powerful lists**: filtering, searching, sorting, related data and pagination.
- **Safe by default**: rate limits, private data hidden from everyone else, security headers, an audit log and a usage log.
- **Self-documenting**: an interactive reference generated from the code.

How it's built: versioned endpoints under `/v1`, [JSON:API](https://jsonapi.org/) responses, [Sanctum](https://laravel.com/docs/sanctum) tokens, Policies for every permission, thin controllers over services, more than 750 [Pest](https://pestphp.com/) tests including architecture tests, [Larastan](https://github.com/larastan/larastan) static analysis, and CI on every push.

| Read this | To learn |
| --- | --- |
| [**API documentation**](https://api.quottos.com/docs/api) | Every endpoint, with its fields, responses and errors, and a console to try them. Once installed locally, it's also at [http://localhost:8000/docs/api](http://localhost:8000/docs/api). |
| [**How Quottos works**](docs/QUOTTOS.md) | The business rules: what guests, users and admins can do, moderation, who sees what, limits, and what is recorded. |
| [**Architecture and decisions**](docs/ARCHITECTURE.md) | Every choice about the code: its organization, patterns, Laravel configuration, security, tests and tooling, each with its reasons, advantages and disadvantages. |
| [**Build your own API like this one**](docs/AI_PROMPT.md) | A prompt for an AI assistant that turns a clean Laravel installation into an API organized exactly like Quottos, without its business logic. |

## Contributing

Contributions and suggestions are welcome, from a typo fix to a new idea.

Please **start with a [GitHub issue](https://github.com/diogoagc/quottos/issues)**: describe the bug, the improvement or the feature you have in mind, and wait for it to be discussed before writing code. That way, no one spends time on a change that doesn't fit the project. Questions are welcome as issues too.

How to work on an approved issue, the conventions to follow and the checks to run are explained in [CONTRIBUTING.md](CONTRIBUTING.md).

## Installation

### Requirements

- [PHP 8.5 or newer](https://www.php.net/downloads), with the extensions Laravel needs and `pdo_sqlite`
- [Composer 2](https://getcomposer.org/)
- [Git](https://git-scm.com/)

There's no database server to install (Quottos uses [SQLite](https://www.sqlite.org/), a database in a single file) and no Node.js. On Windows and macOS, [Laravel Herd](https://herd.laravel.com/) installs PHP and Composer in one go.

### Install and run

```bash
git clone https://github.com/diogoagc/quottos.git
cd quottos

composer setup        # installs the dependencies, creates .env, generates the app key, creates and migrates the database
php artisan db:seed   # adds sample authors, categories and quotes, and two accounts
composer dev          # serves the API at http://localhost:8000
```

Then try it:

```bash
curl http://localhost:8000/v1/quotes/random
```

The API is at `http://localhost:8000/v1`, and its documentation at [http://localhost:8000/docs/api](http://localhost:8000/docs/api).

### Accounts to try

The seeder creates two accounts with a verified email, both with the password `password`:

| Email | Role |
| --- | --- |
| `admin@example.com` | Admin |
| `test@example.com` | User |

The seeder refuses to run in production, so these accounts never exist there. If your local database was seeded before passwords switched to Argon2id, run `php artisan migrate:fresh --seed` to start over: the old accounts can't log in.

Log in with `POST /v1/auth/login` to get a token. To make any registered user an admin:

```bash
php artisan app:make-admin jane@example.com
```

### Configuration

Everything is set in the `.env` file, created from [`.env.example`](.env.example). The defaults work locally. The settings you may want to change:

| Setting | Default | What it does |
| --- | --- | --- |
| `APP_URL` | `http://localhost:8000` | The address the API is served at. Links in emails are built from it, so it must match. |
| `MAIL_MAILER` | `log` | How emails are sent. With `log`, they're written to `storage/logs/laravel.log`: copy the verification link or reset token from there. |
| `CORS_ALLOWED_ORIGINS` | `*` | The websites allowed to call the API from a browser, separated by commas, e.g. `https://quottos.com,http://localhost:3000`. `*` allows all of them. |
| `LOGS_RETENTION_DAYS` | `90` | How many days the usage log is kept. `null` keeps it forever. |
| `UNVERIFIED_ACCOUNTS_RETENTION_DAYS` | `7` | How many days an account that never verified its email is kept. `null` keeps them forever. |

To receive emails in a real inbox locally, run a mail catcher such as [Mailpit](https://mailpit.axllent.org/) and set `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1` and `MAIL_PORT=1025`.

The daily cleanups (expired tokens, old logs) run through Laravel's scheduler. Locally, `php artisan schedule:work` runs it in the foreground.

### Tests and code quality

```bash
composer test     # the full quality gate: code style, static analysis and every test, as CI runs it
php artisan test  # only the tests (they use their own database, database/testing.sqlite)
php artisan test --filter="moderation"

composer lint     # fix the code style
composer analyse  # static analysis
```

## License

**Quottos** was created by **[Diogoagc](https://github.com/diogoagc)** and is open-source software licensed under the **[MIT License](LICENSE)**.
