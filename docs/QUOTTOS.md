# How Quottos works

This document explains **what Quottos does**: its business rules, who can do what, and what happens behind each action. It's written for anyone who wants to use the API, build a client for it, or change its behaviour.

How the code is organized, and why, is in [ARCHITECTURE.md](ARCHITECTURE.md). The reference of every endpoint, with every field and response, is generated from the code and served at `/docs/api` (see [the README](../README.md#meet-quottos)).

## Table of contents

- [In one minute](#in-one-minute)
- [The building blocks](#the-building-blocks)
- [Who can do what](#who-can-do-what)
- [Accounts](#accounts)
- [Authors, categories and quotes](#authors-categories-and-quotes)
- [Moderation](#moderation)
- [Who sees what](#who-sees-what)
- [The random quote](#the-random-quote)
- [Lists: filtering, sorting, including and pagination](#lists-filtering-sorting-including-and-pagination)
- [Deleting](#deleting)
- [Limits](#limits)
- [Administration](#administration)
- [What Quottos records](#what-quottos-records)
- [Emails](#emails)
- [Errors](#errors)
- [Endpoints at a glance](#endpoints-at-a-glance)

## In one minute

Quottos is an API that serves quotes.

1. Anyone, even without an account, can ask for a **random quote**.
2. People **register**, **verify their email address**, and then build their own collection: the **authors** they quote, the **categories** they sort quotes into, and the **quotes** themselves.
3. Nothing a user writes is public straight away. An **admin** reviews every quote, author and category, and **approves** or **rejects** it.
4. A quote becomes **published**, visible to everyone and eligible as the random quote, once the quote, its author and all of its categories are approved.

## The building blocks

| Thing | What it is | Example |
| --- | --- | --- |
| **User** | An account, identified by its email address. A user is a regular user or an **admin**. | Jane, `jane@example.com` |
| **Guest** | Someone calling the API without a token. | A website showing a quote of the day |
| **Author** | The person a quote is attributed to. An author is a name, not a user of Quottos. | Marcus Aurelius |
| **Category** | A label to group quotes. | Stoicism |
| **Quote** | A text of up to 1000 characters, by one author, in zero or more categories. | "The best revenge is not to be like your enemy." |
| **Owner** | The user who created a quote, author or category. Only they (and admins) can change it. | Jane owns "Marcus Aurelius" in her collection |
| **Status** | Where a quote, author or category stands in moderation: `pending`, `approved` or `rejected`. | A new quote is `pending` |
| **Revision** | A counter of the edits of a quote, author or category's content. It starts at 1. | A quote edited twice is at revision 3 |

Every user has their **own** authors and categories. If Jane and John both quote Seneca, each of them creates their own "Seneca" author. A quote can only use authors and categories that belong to the quote's owner.

## Who can do what

Four kinds of callers use the API:

- A **guest** sends no token.
- An **unverified user** has an account and a token, but hasn't verified their email address yet.
- A **user** has verified their email address.
- An **admin** is a verified user with the admin flag.

| Action | Guest | Unverified user | User | Admin |
| --- | :---: | :---: | :---: | :---: |
| Get a random published quote | ✅ | ✅ | ✅ | ✅ |
| Register, log in, reset a forgotten password | ✅ | ✅ | ✅ | ✅ |
| See their own account, change their name | | ✅ | ✅ | ✅ |
| Verify their email, ask for a new verification link | | ✅ | ✅ | ✅ |
| Log out, or log out of every device | | ✅ | ✅ | ✅ |
| Change their password, delete their account | | | ✅ | ✅ |
| Create quotes, authors and categories | | | ✅ | ✅ |
| See, edit and delete their own quotes, authors and categories | | | ✅ | ✅ |
| See other users' published quotes | | | ✅ | ✅ |
| See other users' unpublished quotes, and their authors and categories | | | | ✅ |
| Edit and delete anyone's quotes, authors and categories | | | | ✅ |
| Approve or reject quotes, authors and categories | | | | ✅ |
| List, see, edit and delete users, and make them admins | | | | ✅ |

Admins follow the same [content quota](#content-quota) and [rate limits](#rate-limits) as everyone else.

## Accounts

### Registering

`POST /auth/register` with a `name`, an `email`, a `password` and its `password_confirmation` creates a **regular user** (registering never creates an admin) and answers with the account and its first access token, in `meta.token`:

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

- The email address is stored in lowercase, and must not belong to another account, a deleted one included.
- In production, a password needs at least 12 characters, with upper and lower case letters, numbers and symbols. Outside production, any password of 2 characters or more is accepted, to make local testing easy.

### Verifying the email address

Registering emails a **verification link**, valid for 60 minutes. It isn't a page to open: the client sends a `POST` to it, exactly as received, with the account's token. The answer is `204 No Content`, and the account's `email_verified_at` is set.

Until the address is verified, the token only works for what verifying it needs: seeing the account (`GET /auth/user`), changing its name (`PATCH /auth/user`), the two verification endpoints, and logging out. Everything else answers `403` with `Your email address is not verified.`

A link that was altered, has expired, belongs to another account or was sent for a previous email address answers `403`. `POST /auth/email/verification-notification` sends a new link. Verifying an address twice changes nothing.

If the verification email can't be sent, registering still answers with the account and its token, and `POST /auth/email/verification-notification` sends the link again.

### Logging in and access tokens

`POST /auth/login` with the `email` and `password` answers like registering, with a **new token**. Each login creates another token, so a user can have one per device.

The client sends the token on every request:

```
Authorization: Bearer 1|your-access-token
```

**Tokens never expire.** There is nothing to refresh: a token works until it is revoked. A token is revoked when:

| What happens | Tokens revoked |
| --- | --- |
| `POST /auth/logout` | The token sent with the request |
| `POST /auth/logout-all` | Every token of the account |
| The password is changed (`PUT /auth/password`) | Every token, the one sent included: the user logs in again with the new password |
| The password is reset | Every token |
| The account is deleted | Every token |

### Changing the name

`PATCH /auth/user` changes the user's `name`.

**The email of an account never changes**, for the user or for an admin: a request that sends an `email` answers `422` with `The email of an account can't be changed.` Someone who holds a token can therefore never move the account to another address and reset its password from there.

### Accounts that never verify their email

An account that hasn't verified its email address **7 days** after it was created is deleted for good, with its tokens, and its email can be registered again. That is how a mistyped address, or an address registered by somebody else, is freed. The number of days is `UNVERIFIED_ACCOUNTS_RETENTION_DAYS`; `null` never deletes them. A daily job does it (`php artisan app:prune-unverified-users` runs it by hand, with the same number of days, so an account that was just created is kept). Admins and accounts that were deleted are never removed by it.

### Changing or resetting the password

- **Changing**: `PUT /auth/password` with the `current_password`, the new `password` and its confirmation.
- **Resetting a forgotten password** takes two steps, with no page involved:
  1. `POST /auth/forgot-password` with the `email`. If an account has that address, Quottos emails it a **reset token**, valid for 60 minutes. The answer is the same whether the address has an account or not, so the endpoint can't be used to find out who is registered. One token per address is sent a minute at most.
  2. `POST /auth/reset-password` with the `token`, the `email`, the new `password` and its confirmation. An unknown email and a wrong or expired token get the same error.

### Deleting the account

`DELETE /auth/user`, with the account's `password` in the body, deletes the account:

- every token is revoked;
- the account and all of its quotes, authors and categories disappear from the API at once;
- the email address stays taken: nobody can register with it again, and the deleted account can't log in.

The account and its content are kept indefinitely in the database as **deleted** (soft deleted), with the same deletion date. That makes it possible for a developer to restore an account with exactly the content deleted with it (the `RestoreUser` action; there is no endpoint for it). Quotes, authors and categories the user had deleted themselves are gone for good and don't come back.

The **last admin** can't delete their account: there must always be at least one admin.

## Authors, categories and quotes

### Authors and categories

An author and a category each have a `name` (up to 255 characters) and a `slug` made from it, for example `marcus-aurelius`.

- They are **private**: only their owner and admins can see them. Anyone else gets `404`, as if they didn't exist.
- Names are **unique per owner, ignoring case**: Jane can't have both "Seneca" and "seneca", but Jane and John can each have a "Seneca".
- An author or category that a quote still uses **can't be deleted** (`409`): delete or change those quotes first.

### Quotes

A quote has a `content` (up to 1000 characters), one `author` (required) and any number of `categories`.

- The author and the categories must belong to the **quote's owner**. That's true even when an admin edits someone else's quote: the quote keeps using its owner's collection.
- When updating a quote, sending `categories` replaces them all, sending `[]` removes them all, and leaving the field out keeps them.

### What every quote, author and category shows

Besides their own fields (`content`, or `name` and `slug`), they all show their moderation state and dates:

| Attribute | Meaning |
| --- | --- |
| `status` | `pending`, `approved` or `rejected` |
| `revision` | The number of the current version of the content, from 1 |
| `rejection_reason` | Why an admin rejected it, if they said so |
| `moderated_at` | When an admin approved or rejected it |
| `created_at`, `updated_at` | When it was created and last changed |

Their relationships can be added to the response with `include`: a quote's `author`, `categories` and `creator`, and an author's or category's `quotes` and `creator`.

The `creator` of a quote is a user. Anyone who may see the quote sees the creator's name, but only the creator themselves and admins see their email address, verification date and admin flag.

## Moderation

Every quote, author and category goes through moderation before anyone but its owner can see it.

```
new ──▶ pending ──▶ approved ──(edited)──▶ pending
           │
           └──────▶ rejected ──(edited)──▶ pending
```

1. A new quote, author or category starts as **`pending`**, at revision 1.
2. An admin **approves** or **rejects** it, optionally with a reason for its owner.
3. **Editing the content** creates a new revision and sends it back to `pending`, whatever its status was:
   - an approved quote stops being public until an admin approves it again;
   - a rejected one is resubmitted, and its old rejection reason is cleared.

   "The content" is the name of an author or category, and the text, author or categories of a quote. An update that changes nothing keeps the status and the revision.

### Deciding

An admin decides with `PUT /quotes/{id}/moderation` (or `/authors/{id}/moderation`, `/categories/{id}/moderation`), sending the **revision they reviewed**:

```json
{ "status": "rejected", "revision": 3, "rejection_reason": "This quote is misattributed." }
```

- `status` is `approved` or `rejected`.
- `rejection_reason` is optional, up to 1000 characters, and only allowed with `rejected`.
- The answer is the moderated resource, with its new `status`, `moderated_at` and `rejection_reason`.

The decision is refused with `409 Conflict` when:

- the content was **edited after the reviewed revision**: the admin would be judging content they haven't seen. They load it again, review the current revision, and decide again;
- it **isn't pending** anymore: another admin already decided.

Two admins deciding at the same time, or an owner editing while an admin decides, can't both win: the second request sees the first one's result.

Admins can moderate their own content too. The owner of a quote, author or category who isn't an admin gets `403` when trying to moderate it.

### Moderation history

Every status a quote, author or category takes, from its creation on, is recorded: the previous and the new status, who made the change, the rejection reason and the time. The history can't be changed or deleted, and it outlives the record it describes. The API doesn't expose it yet.

## Who sees what

A quote is **published** when an admin approved the quote, its author and every one of its categories. A quote is always shown with its author and categories, so it's only public when everything it shows is approved.

| Caller | Sees |
| --- | --- |
| Guest | Only random published quotes |
| User | Their own quotes, authors and categories, whatever their status, plus the published quotes of other users |
| Admin | Everything |

What a user may not see answers `404`, exactly as if it didn't exist, so nobody can find out that someone else's pending quote, or someone else's author, exists. Trying to change another user's published quote, which they can see, answers `403`.

## The random quote

`GET /quotes/random` needs no token. It answers one published quote, picked at random, always with its author and categories in `included`:

```bash
curl http://localhost:8000/v1/quotes/random -H "Accept: application/vnd.api+json"
```

```json
{
    "data": {
        "id": "01a1bd00-9c3e-7e21-b0a4-2c5f6a7b8c9d",
        "type": "quotes",
        "attributes": {
            "content": "The best revenge is not to be like your enemy.",
            "status": "approved",
            "revision": 1,
            "rejection_reason": null,
            "moderated_at": "2026-11-09T10:00:00.000000Z",
            "created_at": "2026-11-09T09:00:00.000000Z",
            "updated_at": "2026-11-09T10:00:00.000000Z"
        },
        "relationships": {
            "author": { "data": { "type": "authors", "id": "01a1bd00-…" } },
            "categories": { "data": [{ "type": "categories", "id": "01a1bd00-…" }] }
        }
    },
    "included": [
        { "type": "authors", "id": "01a1bd00-…", "attributes": { "name": "Marcus Aurelius", "…": "…" } },
        { "type": "categories", "id": "01a1bd00-…", "attributes": { "name": "Stoicism", "…": "…" } }
    ]
}
```

- It takes no filters: any `filter[…]` parameter answers `400`.
- When no quote is published yet, it answers `404`.
- Every quote served is counted (see [quote serves](#quote-serves)). When a token is sent, the serve is counted for its user.

## Lists: filtering, sorting, including and pagination

The list endpoints take query parameters in the [JSON:API](https://jsonapi.org/format/#fetching) style:

```
GET /v1/quotes?filter[status]=approved&sort=-created_at&include=author,categories&page=2&per_page=50
```

| Parameter | Example | What it does |
| --- | --- | --- |
| `filter[name]` | `filter[mine]=1` | Keeps only the matching resources. Yes/no filters take `0`/`1` or `true`/`false`. |
| `sort` | `sort=-created_at,name` | Sorts by one or more comma-separated fields. A leading `-` sorts in descending order. The default is newest first. |
| `include` | `include=author,categories` | Adds the related resources to `included`. Works on the show endpoints too. Includes are one level deep: a nested path like `author.quotes` is ignored. |
| `fields[type]` | `fields[authors]=name` | Returns only these attributes of a resource type. |
| `page`, `per_page` | `page=2&per_page=50` | Picks the page and its size: 15 by default, 100 at most. |

| Endpoint | Filters | Sorts | Includes |
| --- | --- | --- | --- |
| `GET /quotes` | `author`, `category`, `creator` (ids), `search` (text in the quote, ignoring case), `mine`, `status` | `created_at`, `content` | `author`, `categories`, `creator` |
| `GET /authors`, `GET /categories` | `name` (partial match), `creator` (user ID), `mine`, `status` | `created_at`, `name` | `quotes`, `creator` |
| `GET /users` | `name`, `email` (partial match), `admin` | `created_at`, `name`, `email` | |

A filter, sort or include a list doesn't allow answers `400`. Lists come with `links` (`first`, `last`, `prev`, `next`), which keep the parameters sent, and `meta` (`current_page`, `last_page`, `per_page`, `total`, …).

What a list holds depends on [who sees what](#who-sees-what): a user's `GET /quotes` holds their own quotes and the published ones, and their `GET /authors` only their own authors. Admins get everything, and use `filter[mine]=1` to see only their own.

## Deleting

| What | How it's deleted |
| --- | --- |
| A quote | Permanently, with its links to its categories. Its [serves](#quote-serves) are kept, without the quote. |
| An author or a category | Permanently, and only when no quote uses it (`409` otherwise). |
| An account | Soft deleted, with all of its content, as explained in [Deleting the account](#deleting-the-account). An admin deletes another user's account with `DELETE /users/{id}`, with the same effect. |

## Limits

### Content quota

An account can own at most **1000 quotes, authors and categories in total**, for example 600 quotes, 250 authors and 150 categories. Creating one more answers `409`, until the account deletes some of its content. Admins have the same quota: it's about what an account keeps, not about its rights.

### Rate limits

Rate limits cap how fast the API can be called. Going over one answers `429`, with a `Retry-After` header saying how many seconds to wait. Browser clients on allowed origins can read this header.

| Limit | Applies to | Counted per |
| --- | --- | --- |
| 60 a minute | Every endpoint, the random quote included | User, or IP address for guests |
| 30 a minute | Every request that creates, changes or deletes something with a token (`POST`, `PUT`, `PATCH`, `DELETE`). Reads don't count. | User |
| 5 a minute | Logging in | Email and IP address |
| 20 a minute | Logging in, whatever the email, so one IP can't try a few passwords on every account | IP address |
| 50 an hour | Logging in, whatever the IP, so guesses spread over many IPs still stop. It's loose, so nobody can easily lock an account's owner out | Email |
| 5 a minute, and 20 an hour | Registering, which emails a verification link to any address | IP address |
| 5 a minute, shared | Asking for a password reset token and using it | IP address |
| 5 a minute, shared | Changing the password and deleting the account (they check the password) | User |
| 6 a minute, and 10 an hour, shared | Verifying the email and asking for a new link (they check a signature or send an email). The hourly cap stops an account registered with someone else's email from flooding their inbox | User |

A request counts against the general limit and against every stricter one that applies to it.

## Administration

### Creating the first admin

Registering always creates a regular user. An admin is made from the command line:

```bash
php artisan app:make-admin jane@example.com
```

After that, admins can promote and demote other users through the API.

### Managing users

| Endpoint | What it does |
| --- | --- |
| `GET /users` | Lists every user, with the [filters and sorts](#lists-filtering-sorting-including-and-pagination) above. |
| `GET /users/{id}` | Shows a user. A regular user can only fetch their own account here. |
| `PATCH /users/{id}` | Changes a user's `name` or `is_admin`. The email can't be changed. |
| `DELETE /users/{id}` | Deletes a user's account and its content. |

The **last admin** can't be demoted or deleted (`409`), so Quottos always has someone to moderate content.

## What Quottos records

Quottos keeps four records. None of them is exposed by the API yet: they're there for future statistics and for investigating what happened.

### Moderation history

Every status change of every quote, author and category, as described in [Moderation history](#moderation-history). Never deleted.

### Audit log

Important actions, with the user who acted (none when it came from the command line), the record they acted on and the time:

| Event | When |
| --- | --- |
| `quote.created`, `author.created`, `category.created` | Content is created |
| `quote.edited`, … | Its content changes, with the new revision and the names of the changed fields |
| `quote.approved`, `quote.rejected`, … | An admin moderates it, with the revision and the rejection reason |
| `quote.moderation_reset`, … | An edit sends approved or rejected content back to pending |
| `quote.deleted`, … | Content is deleted permanently |
| `user.deleted` | An account is deleted, by its user or by an admin (once, not for each piece of its content) |
| `user.promoted`, `user.demoted` | The admin flag changes |

The log keeps names and statuses, never the content itself, request bodies, passwords or tokens. It can't be changed or deleted, and it's never pruned.

### Usage log

Every request to `/v1`, unknown routes, `401`s and `429`s included, records who made it (the user, or nobody for a guest), the method, the endpoint (its route name and pattern, like `/v1/quotes/{quote}`, never the real URL with its ids), the status code and how long it took. Nothing else is kept: no body, header, query string, token or IP address.

### Quote serves

Each time the random quote endpoint serves a quote, it records the quote, the user of the token sent (or nobody for a guest) and the time, so how often each quote is served can be measured over time. A request that serves nothing (`400`, `404`) records nothing. When a quote is deleted, its serves are kept without it, so totals don't change.

### Retention

The usage log and the quote serves grow with every request, so they're kept for **90 days** by default (`LOGS_RETENTION_DAYS`). A daily job deletes older rows; `LOGS_RETENTION_DAYS=null` keeps them forever. The same daily jobs delete the expired password reset tokens. The moderation history and the audit log are never deleted.

## Emails

Quottos sends two emails, both as plain text with what to send to the API, because there are no web pages to click through:

| Email | Sent when | Contains |
| --- | --- | --- |
| Verify your email address | An account registers, or asks for a new link | A link to `POST`, with the account's token, valid for 60 minutes |
| Reset your password | Someone asks for a password reset for an address that has an account | A token to send to `POST /auth/reset-password`, valid for 60 minutes |

The links always point to the API's configured address (`APP_URL`, `https://api.quottos.com` in production), never to the address a request was sent to, so a forged request can't make Quottos email a link to another site.

## Errors

Every error is a [JSON:API error document](https://jsonapi.org/format/#error-objects):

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

A validation error (`422`) lists one error per failed rule, and its `source` names the field: `pointer` for a body field (`/content`, `/categories/0`) and `parameter` for a query parameter (`per_page`, `filter[category]`).

| Status | When |
| --- | --- |
| `400` | A list is asked for a filter, sort or include it doesn't allow, or the random quote is given a filter |
| `401` | The token is missing or invalid |
| `403` | The email address isn't verified yet, a verification link is invalid, the caller may not do this (changing someone else's published quote, an admin-only endpoint) |
| `404` | It doesn't exist, or the caller may not see it. Every `404` says `Resource not found.` |
| `409` | It conflicts with the data: the content quota is reached, an author or category is still used, the last admin would be demoted or deleted, or a moderation decision is stale or late |
| `422` | The request didn't pass validation |
| `429` | Too many requests: wait the number of seconds in `Retry-After` |

## Endpoints at a glance

Every path starts with `/v1`. **Public** needs no token, **Account** any user's token (verified or not), **User** a verified user's token, **Owner** the token of the record's owner, and **Admin** a verified admin's token. Admins can call every endpoint.

| Method | Path | Access | What it does |
| --- | --- | --- | --- |
| `POST` | `/auth/register` | Public | Create an account and get a token |
| `POST` | `/auth/login` | Public | Get a new token |
| `POST` | `/auth/forgot-password` | Public | Email a password reset token |
| `POST` | `/auth/reset-password` | Public | Set a new password with the reset token |
| `POST` | `/auth/email/verify/{id}/{hash}` | Account | Verify the email address with the link from the email |
| `POST` | `/auth/email/verification-notification` | Account | Email a new verification link |
| `POST` | `/auth/logout` | Account | Revoke the token sent |
| `POST` | `/auth/logout-all` | Account | Revoke every token of the account |
| `GET` | `/auth/user` | Account | Show the account |
| `PATCH` | `/auth/user` | Account | Change the name |
| `DELETE` | `/auth/user` | User | Delete the account and its content (needs the password) |
| `PUT` | `/auth/password` | User | Change the password (needs the current one) |
| `GET` | `/quotes/random` | Public | Get a random published quote |
| `GET` | `/quotes` | User | List the user's quotes and the published ones |
| `POST` | `/quotes` | User | Create a quote |
| `GET` | `/quotes/{id}` | User | Show the user's quote or a published one |
| `PATCH` | `/quotes/{id}` | Owner | Update a quote |
| `DELETE` | `/quotes/{id}` | Owner | Delete a quote permanently |
| `GET` | `/authors`, `/categories` | User | List the user's authors or categories |
| `POST` | `/authors`, `/categories` | User | Create one |
| `GET` | `/authors/{id}`, `/categories/{id}` | Owner | Show one |
| `PATCH` | `/authors/{id}`, `/categories/{id}` | Owner | Update one |
| `DELETE` | `/authors/{id}`, `/categories/{id}` | Owner | Delete one permanently, once no quote uses it |
| `PUT` | `/quotes/{id}/moderation`, `/authors/{id}/moderation`, `/categories/{id}/moderation` | Admin | Approve or reject it |
| `GET` | `/users` | Admin | List users |
| `GET` | `/users/{id}` | User | Show the user's own account (admins: any account) |
| `PATCH` | `/users/{id}` | Admin | Update a user, including the admin flag |
| `DELETE` | `/users/{id}` | Admin | Delete a user's account and its content |

`PUT` works wherever `PATCH` does on quotes, authors, categories and users.
