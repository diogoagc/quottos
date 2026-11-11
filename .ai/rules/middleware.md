---
paths:
  - 'app/Http/Middleware/**'
  - 'bootstrap/app.php'
---

# Middleware

## Global middleware for what every response needs
Behaviour every request or response needs (security headers, the usage log) is a `final` middleware appended globally in `bootstrap/app.php` with `$middleware->append()`, so unknown routes, `401`s and `429`s get it too. A middleware never touches models or the `DB` facade: it hands a write to an Action, as `LogApiRequests` does with `RecordApiUsage`. Work that can wait until the response is sent goes in `terminate()` and reports its failures with `report()` instead of breaking the request.

## Never redirect: replace framework middleware that would
The API has no pages, so a middleware never redirects. When a framework middleware would (Laravel's `verified` redirects to a notice page), write a JSON-only replacement that aborts with the status and register it under the same alias with `$middleware->alias()`.
