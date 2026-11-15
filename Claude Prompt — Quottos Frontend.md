# Quottos Frontend

You are currently inside the existing **Quottos API** Laravel project.

I want you to create a completely separate frontend application for Quottos.

## Critical rule

The existing API project is **READ-ONLY**.

You may inspect its:

- routes;
- controllers;
- resources;
- authentication flow;
- authorization;
- OpenAPI/API documentation;
- tests;
- configuration;
- existing endpoints and response formats.

But you **must not modify, create, delete, format, or commit any file inside the API project**.

Do not change the API to make the frontend easier to build.

The frontend must adapt to the API exactly as it currently exists.

---

# 1. Create a separate project

Create a sibling project:

```text
quottos-api/
quottos-web/
```

The new project should use:

- Nuxt 4 stable;
- Vue 3;
- TypeScript;
- Tailwind CSS;
- pnpm;
- ESLint;
- Vitest where useful;
- Playwright for important end-to-end flows.

The frontend must have:

- no database;
- no ORM;
- no migrations;
- no duplicated domain/business logic;
- no dependency on Laravel internals.

Laravel remains the single source of truth.

---

# 2. API integration

The frontend must consume the existing Quottos API for everything.

First inspect the API thoroughly and understand:

- authentication;
- registration;
- login/logout;
- current-user endpoint;
- email verification;
- authors;
- categories;
- quotes;
- random quote endpoint;
- admin authorization;
- pagination;
- filtering;
- validation errors;
- API error format;
- API documentation/OpenAPI definition.

Do not invent endpoints.

Do not assume endpoint names or payloads.

Use what actually exists.

Configure the API base URL through runtime configuration and environment variables.

Example:

```env
NUXT_PUBLIC_API_BASE_URL=https://api.quottos.com
```

Add an appropriate `.env.example`.

Never hardcode `api.quottos.com` throughout the application.

Create a small, centralized API client/composable responsible for:

- base URL;
- headers;
- authentication token;
- JSON requests;
- validation errors;
- API errors;
- 401 handling.

Do not scatter raw `$fetch` configuration throughout components.

If the API contains an OpenAPI specification, use it where practical to generate or derive TypeScript API types instead of manually duplicating contracts.

---

# 3. Architecture

Keep the frontend simple.

Suggested responsibility:

```text
Nuxt
├── pages
├── layouts
├── components
├── composables
├── types / generated API types
└── API client

        ↓ HTTPS / JSON

Quottos Laravel API

        ↓

Database
```

Do not introduce a second backend inside Nuxt.

Avoid creating Nuxt server API endpoints unless there is a very strong technical reason.

The browser/Nuxt application should consume the Laravel API directly.

For public pages, use Nuxt SSR where appropriate.

---

# 4. UI direction

The UI should be:

- minimal;
- clean;
- developer-oriented;
- typography-focused;
- responsive;
- accessible;
- light on decoration;
- no unnecessary animations;
- no gradients;
- no excessive cards;
- no generic SaaS dashboard look.

Think more along the lines of a clean developer tool/documentation website.

Use a simple neutral visual system with good spacing and readable typography.

Create reusable components, but do not over-engineer a design system.

---

# 5. Public layout/navigation

The main navigation should contain:

```text
Quottos

Home
API Docs
Repository

Login
Register
```

When authenticated, replace Login/Register with appropriate authenticated navigation.

Use the actual API documentation and repository URLs already available in the API project/documentation where possible. Do not invent URLs.

---

# 6. Home page

Anyone can access the home page.

Create a simple desktop two-column layout that collapses naturally on mobile.

## Left column — Random Quote

Display one random quote fetched from the API.

Show:

- quote text;
- author information if returned by the API;
- category information if appropriate and available.

Include a button:

```text
Another quote
```

When clicked:

1. request another random quote from the API;
2. disable the button for **5 seconds**;
3. prevent repeated clicks during those 5 seconds;
4. provide subtle visual feedback/countdown so the user understands why the button is disabled.

This is a frontend UX throttle only.

Do not modify the API or pretend that this provides server-side rate limiting.

Handle loading and API errors gracefully.

## Right column — About Quottos

Include a concise explanation of Quottos.

Something conceptually similar to:

> Quottos is an API for collecting, organizing and discovering quotes, authors and categories.

Keep the actual copy simple and polished.

Include links to:

- API documentation;
- project repository.

---

# 7. Authentication

Implement authentication entirely using the existing API.

The frontend should support:

```text
/register
/login
/logout
```

Use the authentication mechanism that the API currently implements.

Do not change the API authentication architecture.

Store authentication state appropriately for the existing mechanism and Nuxt environment.

Do not expose sensitive credentials or tokens unnecessarily.

Create route middleware for authenticated pages.

---

# 8. Registration and email verification

Registration must follow the API's **existing email verification flow exactly**.

Important:

The API currently sends a **verification token/code by email**, NOT a clickable frontend verification URL.

Preserve this behavior.

The frontend should therefore provide a verification screen such as:

```text
/verify-email
```

The UI should explain that a verification token/code was sent by email.

Provide a field where the user can enter/paste the token.

Then submit that token through the API's existing email-verification endpoint.

Do NOT:

- change the email;
- create magic verification links;
- modify the API;
- assume the token format;
- implement a different verification mechanism.

Inspect the existing API implementation and integrate with it exactly as designed.

Handle:

- invalid token;
- expired token;
- already verified account;
- successful verification;

according to the responses the API actually returns.

---

# 9. Authenticated user area

A normal authenticated user should only work with **their own resources**, according to the API's existing authorization rules.

Create a simple authenticated area with navigation for:

```text
Overview
Authors
Categories
Quotes
```

Use sensible routes such as:

```text
/dashboard
/authors
/categories
/quotes
```

or another clean structure if there is a good reason.

Do not call this an "Admin Panel" for normal users.

The UI should make it easy to:

- list their authors;
- list their categories;
- list their quotes;
- view relevant information;
- create/edit/delete resources only if the current API already supports those operations.

Do not implement frontend functionality for API operations that do not exist.

Pagination should use the API's existing pagination model.

---

# 10. Admin area

Inspect how the API identifies and authorizes administrators.

Admin users should have access to a moderation-oriented view where they can see **all resources**, not only their own, but only where the existing API permits this.

Admin views should include:

```text
Authors
Categories
Quotes
```

The admin should be able to:

- list all records;
- paginate them;
- search/filter them using filtering capabilities already exposed by the API;
- inspect ownership/user information when the API provides it;
- easily identify content that may require moderation.

Keep the moderation UI practical and dense rather than decorative.

For example:

```text
Quote
Author
Category
Owner
Created
Actions
```

Use the actual fields returned by the API.

Do not invent data.

If the API does not currently support a filter, search operation, admin listing, or moderation action:

**DO NOT modify the API.**

Instead:

1. implement everything that can be implemented with the current API;
2. document the missing API capability clearly in the frontend README under something like:

```text
Known API limitations
```

---

# 11. Authorization

Frontend authorization is for UX only.

Never assume hiding a button provides security.

The Laravel API remains responsible for actual authorization.

If the API returns `403`, handle it correctly.

Normal users must not see admin navigation.

Admin status must be determined from information provided by the existing API, not hardcoded frontend assumptions.

---

# 12. Error handling

Create consistent UI handling for:

- loading;
- empty state;
- validation errors;
- unauthenticated `401`;
- unauthorized `403`;
- not found `404`;
- rate limiting `429`;
- server/API failures.

Display Laravel validation errors next to the relevant frontend fields where possible.

Do not expose raw stack traces or technical server errors to users.

---

# 13. Documentation

Create a useful `README.md` explaining:

- project purpose;
- architecture;
- relationship with `quottos-api`;
- requirements;
- installation;
- development commands;
- environment variables;
- API configuration;
- authentication flow;
- email verification flow;
- testing;
- production build;
- important architectural decisions;
- known API limitations.

Clearly state:

> This project is a frontend client for the Quottos API. It has no database and must not contain Quottos domain/business logic.

---

# 14. Keep it simple

Do not introduce unnecessary dependencies.

In particular, do not add these unless there is a demonstrated need:

- Pinia;
- Axios;
- TanStack Query;
- frontend database/storage systems;
- large component libraries;
- complex state-management abstractions.

Prefer Nuxt's built-in functionality:

- `$fetch`;
- `useFetch`;
- `useAsyncData`;
- `useState`;
- route middleware;
- runtime config.

Add dependencies only when they provide clear value.

---

# 15. Development process

Before writing code:

1. inspect the existing API;
2. map the available endpoints and authentication flow;
3. identify user/admin capabilities;
4. identify the email verification flow;
5. identify pagination/filtering conventions;
6. identify API documentation and repository URLs;
7. then create the separate `quottos-web` project.

Again:

**DO NOT MODIFY THE API PROJECT.**

After implementation:

- run linting;
- run type checking;
- run tests;
- run the production build;
- fix any issues;
- verify the most important user flows.

The final result should be a small, clean, maintainable frontend that demonstrates that Quottos is a genuinely independent API consumed by a separate application.