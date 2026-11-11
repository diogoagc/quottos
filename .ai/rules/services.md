---
paths:
  - 'app/Services/**'
---

# Services

## One final Service per resource, for its base operations only, no repositories
Each resource has one `final` service at `app/Services/<Resource>/<Resource>Service.php` that lists (`paginate`), creates, updates and deletes it, with the business rules, transactions and Eloquent queries of those operations; create it with `php artisan make:service <Resource>/<Resource>Service`. Any other operation (moderating, logging in, restoring, pruning) is an Action in `app/Actions`, never a new service method. Only controllers call services, and a service never calls an Action. Services take the acting `User` as an argument (never `auth()`), and there is no repository layer: reusable query pieces go in model scopes.

## List endpoints use an Index request and Spatie QueryBuilder
A list endpoint has an `Index<Resource>Request` that validates `page` (≥ 1), `per_page` (1–100), the `filter.*` values, `sort` and `include`, and exposes `perPage()` (default 15). The service whitelists filters, sorts and includes with Spatie `QueryBuilder`, uses `defaultSort('-created_at', '-id')`, and returns `->paginate($perPage)->withQueryString()`.
