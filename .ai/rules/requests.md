---
paths:
  - 'app/Http/Requests/**'
---

# Requests

## Form Requests hand services a DTO through payload()
Every endpoint that takes input has a `final` Form Request under `app/Http/Requests/Api/V1/<Resource>/`. When its data goes to a resource service write, add a `payload()` method that returns `<Store|Update><Resource>Dto::fromArray($this->validated())`.

## Authorize in the Form Request, else Gate::authorize() in the action
Authorization goes through Policies. When the action has a Form Request, check the policy in its `authorize()`; otherwise call `Gate::authorize('<ability>', $model)` first thing in the controller action. Never use `can:` middleware. If the ability returns a `Response` (e.g. `denyAsNotFound()`), return `Gate::inspect(…)` from `authorize()` so the 404 isn't flattened to a 403.

## List endpoints use an Index request and Spatie QueryBuilder
A list endpoint has an `Index<Resource>Request` that validates `page` (≥ 1), `per_page` (1–100), the `filter.*` values, `sort` and `include`, and exposes `perPage()` (default 15). Give each of these rules a one-line PHPDoc that states its allowed values (the sort fields, the includes, what a filter matches): Scramble publishes it as the parameter's description. The service whitelists filters, sorts and includes with Spatie `QueryBuilder`, uses `defaultSort('-created_at', '-id')`, and returns `->paginate($perPage)->withQueryString()`.

## Lowercase email input before validation
Form Requests that accept an `email` lowercase it in `prepareForValidation()` with `Str::lower()`, only when the input is a string.
