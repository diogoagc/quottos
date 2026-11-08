---
paths:
  - 'app/Exceptions/**'
  - 'bootstrap/app.php'
---

# Exceptions

## Domain errors are final HttpException subclasses with named constructors
An error the client must see with a specific status is a `final` class in `app/Exceptions/` that extends the matching Symfony exception (`ConflictHttpException` for `409`) and is built through a named constructor (`ResourceInUseException::stillHas($author, 'quotes')`, `LastAdminException::cannotDelete()`). Services throw them; they have no `render()` method. A race that a unique index catches after validation passed is rethrown by the service as `ValidationException::withMessages()` with the rule's message, so the client gets a `422`.

## One JSON:API error format, rendered only in bootstrap/app.php
`bootstrap/app.php` renders every error under `api/*` as JSON, whatever the `Accept` header, and its `respond()` hook rewrites the body into `{"errors": [{status, title, detail, source, meta}]}` with `application/vnd.api+json`. Every `404` says `Resource not found.`, and `meta` only appears with `APP_DEBUG` on. Controllers and services never build error JSON themselves: they throw, and the hook formats it.
