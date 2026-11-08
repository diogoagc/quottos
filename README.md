# Quottos

**Quottos** is a simple Laravel-based application/API for getting random quotes.

Its main goal is to be a clean and practical example of how to build a small API project with Laravel while keeping the codebase easy to understand and learn from.

It also includes a minimal user interface to make it easier to manage quotes.

## Table of Contents

- [Features](#features)
- [Purpose](#purpose)
- [Tech Stack](#tech-stack)
- [Local Installation](#local-installation)
- [Command Line Goodies](#command-line-goodies)
- [API](#api)
- [Technical specifications](#technical-specifications)
- [Contributing](#contributing)
- [License](#license)

## Features

- Get random quotes at any time!
- Minimal UI for managing quotes
- Simple Laravel API structure
- Clean and readable codebase for learning purposes

## Purpose

Quottos was created as a lightweight Laravel API example for developers who want to explore a minimal but well-structured project.

It focuses on simplicity, readability, and a pleasant developer experience instead of unnecessary complexity.

## Tech Stack

- Laravel
- Livewire
- Flux UI
- Tailwind CSS

## Local Installation

> **Requires [PHP 8.4+](https://php.net/releases/)**.\
> **Requires [Node.js 22+](https://php.net/releases/)**.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build

composer dev
```

or

Use the setup script
```bash
composer setup

composer dev
```

### Command Line Goodies

Update the project requirements
```bash
composer update:requirements
```

Clear and rebuild application caches
```bash
composer cache:clear
```

Run the code formatter
```bash
composer lint
```

Check formatting without modifying files
```bash
composer test:lint
```

Run the test suite
```bash
composer test
```

## API

The API lives under `/api/v1` and answers in [JSON:API](https://jsonapi.org/) (`application/vnd.api+json`).

The full reference, with every field and response, is at **`/docs/api`** (with `composer dev`, that's [http://localhost:8000/docs/api](http://localhost:8000/docs/api)). The OpenAPI document is at `/docs/api.json`.

Send `Accept: application/vnd.api+json` (or `application/json`) with every request. Without it, some errors come back as a redirect or an empty `401` instead of JSON.

### Authentication

Quottos uses [Sanctum](https://laravel.com/docs/sanctum) access tokens.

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

2. **Send the token** as a Bearer token on every other request.

   ```bash
   curl http://localhost:8000/api/v1/auth/user \
     -H "Accept: application/vnd.api+json" \
     -H "Authorization: Bearer 1|your-access-token"
   ```

3. **Revoke tokens** when you're done. Tokens don't expire on their own.
   - `POST /auth/logout` revokes the token you sent.
   - `POST /auth/logout-all` revokes all of your tokens.
   - Changing your password revokes every token except the one you sent. Resetting it revokes them all.

Login, register, password reset, and the endpoints that check your current password allow 5 requests a minute. Everything else allows 60 a minute.

### Endpoints

Every path starts with `/api/v1`. **Public** needs no token, **Token** needs any user's token, and **Admin** needs an admin's token. Admins can call every endpoint and change anything.

| Method | Path | Access | Description |
| --- | --- | --- | --- |
| `POST` | `/auth/register` | Public | Create an account and get a token |
| `POST` | `/auth/login` | Public | Get a new token |
| `POST` | `/auth/forgot-password` | Public | Email yourself a password reset token |
| `POST` | `/auth/reset-password` | Public | Set a new password with the reset token |
| `POST` | `/auth/logout` | Token | Revoke the token you sent |
| `POST` | `/auth/logout-all` | Token | Revoke all of your tokens |
| `GET` | `/auth/user` | Token | Show your account |
| `PATCH` | `/auth/user` | Token | Change your name or email |
| `DELETE` | `/auth/user` | Token | Delete your account (needs your password) |
| `PUT` | `/auth/password` | Token | Change your password (needs the current one) |
| `GET` | `/quotes/random` | Public | Get a random quote, with its author and categories |
| `GET` | `/quotes` | Token | List everyone's quotes |
| `POST` | `/quotes` | Token | Create a quote with one of your authors and categories |
| `GET` | `/quotes/{id}` | Token | Show a quote |
| `PATCH` | `/quotes/{id}` | Owner | Update your quote |
| `DELETE` | `/quotes/{id}` | Owner | Delete your quote |
| `GET` | `/authors`<br>`/categories` | Token | List your authors or categories |
| `POST` | `/authors`<br>`/categories` | Token | Create one |
| `GET` | `/authors/{id}`<br>`/categories/{id}` | Owner | Show yours |
| `PATCH` | `/authors/{id}`<br>`/categories/{id}` | Owner | Update yours |
| `DELETE` | `/authors/{id}`<br>`/categories/{id}` | Owner | Delete yours, once no quote uses it |
| `POST` | `/quotes/{id}/validation`<br>`/authors/{id}/validation`<br>`/categories/{id}/validation` | Admin | Mark it as validated |
| `DELETE` | `/quotes/{id}/validation`<br>`/authors/{id}/validation`<br>`/categories/{id}/validation` | Admin | Remove the validation |
| `GET` | `/users` | Admin | List users |
| `GET` | `/users/{id}` | Token | Show your own account |
| `PATCH` | `/users/{id}` | Admin | Update a user, including the admin flag |
| `DELETE` | `/users/{id}` | Admin | Delete a user |

`PUT` works wherever `PATCH` does. Quotes are public to read, but only their owner can change them. Authors and categories are private: someone else's answer `404`, as if they didn't exist.

### Filtering, sorting, including and pagination

The list endpoints take JSON:API-style query parameters:

```
GET /api/v1/quotes?filter[validated]=1&sort=-created_at&include=author,categories&page=2
```

| Parameter | Example | What it does |
| --- | --- | --- |
| `filter[name]` | `filter[mine]=1` | Keep only the matching resources. `0`/`1` filters also take `true`/`false`. |
| `sort` | `sort=-created_at,name` | Sort by one or more fields, comma-separated. A leading `-` sorts in descending order. The default is newest first. |
| `include` | `include=author,categories` | Add related resources to the `included` array. This works on the show endpoints too. |
| `fields[type]` | `fields[authors]=name` | Return only these attributes of a resource type. |
| `page`, `per_page` | `page=2&per_page=50` | Pick the page and its size: 15 by default, 100 at most. |

| Endpoint | Filters | Sorts | Includes |
| --- | --- | --- | --- |
| `GET /quotes` | `author`, `category` (ids), `search` (text in the quote), `mine`, `validated` | `created_at`, `content` | `author`, `categories`, `creator` |
| `GET /authors`<br>`GET /categories` | `name` (partial match), `mine`, `validated` | `created_at`, `name` | `quotes`, `creator` |
| `GET /users` | `name`, `email` (partial match), `admin` | `created_at`, `name`, `email` | |
| `GET /quotes/random` | `category` (id) | | Always has the author and categories |

A filter that isn't in this table answers `400`. So does a sort or include that isn't listed, on the endpoints that list some.

Lists come with `links` (`first`, `last`, `prev`, `next`) and `meta` (`current_page`, `last_page`, `per_page`, `total`, …). The links keep the query parameters you sent.

### Errors

Errors are JSON objects with a `message`. Validation errors (`422`) also have `errors`, with a list of messages for each field:

```json
{
    "message": "The content field is required. (and 1 more error)",
    "errors": {
        "content": ["The content field is required."],
        "author_id": ["The author id field is required."]
    }
}
```

These are Laravel's error responses, not JSON:API error objects. With `APP_DEBUG=true`, they also include `exception`, `file`, `line` and `trace`.

| Status | When |
| --- | --- |
| `400` | The query asks for a filter, sort or include that isn't allowed |
| `401` | The token is missing or invalid |
| `403` | You can't do this: changing someone else's quote, or calling an admin-only endpoint |
| `404` | It doesn't exist, or it's another user's author or category |
| `409` | It conflicts with other data: deleting an author or category a quote still uses, or demoting or deleting the last admin |
| `422` | The request body or query didn't pass validation |
| `429` | Too many requests. The `Retry-After` header says how many seconds to wait. |

## Technical Specifications

This project follows a few important technical conventions:

- The API should comply with the **[JSON:API](https://jsonapi.org/)** specification
- Endpoints should return consistent resource structures
- Error responses should use a standardized format

## Contributing

Contributions are welcome.  
Please read [CONTRIBUTING.md](CONTRIBUTING.md) before submitting a pull request.

## License

**Quottos** was created by **[Diogoagc](https://github.com/diogoagc)** under the **[Creative Commons Attribution-NonCommercial 4.0 International License](https://creativecommons.org/licenses/by-nc/4.0/)**.
You are free to use, share, and adapt this project for **non-commercial purposes** as long as proper credit is given.
