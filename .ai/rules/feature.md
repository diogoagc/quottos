---
paths:
  - 'tests/Feature/**'
---

# Feature

## Endpoint tests: route(), actingAs helpers, real services
Call endpoints with `getJson(route('authors.index'))` etc. and authenticate with `actingAsUser()` / `actingAsAdmin()` from `tests/Pest.php`. Assert with named status helpers (`assertNotFound()`, not `assertStatus(404)`) and `assertJsonPath()`. Errors are JSON:API error objects, so assert validation errors with `assertJsonApiValidationErrors([field => exact message])` (the macro in `tests/Pest.php`, dot keys like `categories.0` or `filter.name`) and other errors with `assertJsonPath('errors.0.detail', …)`, never Laravel's `assertJsonValidationErrors()`. Don't mock app classes: tests run through the real services and database.

## Cover every status an endpoint can answer
Each endpoint's `describe()` block covers the happy path (asserting the response and the database), `401` without a token, `403` for a user who may not act (or `404` for another user's private author or category), `404` for an unknown id (`(string) Str::uuid7()`), `422` with the exact message, and `409` / `429` where the endpoint has a conflict or its own rate limiter. Every write endpoint also proves that another user can't change the record and that an admin can. The shared `api` limiter and the error format are tested once in `tests/Feature/Bootstrap/AppTest.php`.
