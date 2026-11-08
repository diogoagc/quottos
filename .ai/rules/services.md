---
paths:
  - 'app/Services/**'
---

# Services

## One final Service per resource, no repositories
Business rules, transactions and Eloquent queries live in one `final` service per resource at `app/Services/<Resource>/<Resource>Service.php`; create it with `php artisan make:service <Resource>/<Resource>Service`. Services take the acting `User` as an argument (never `auth()`), and there is no repository layer: reusable query pieces go in model scopes.

## List endpoints use an Index request and Spatie QueryBuilder
A list endpoint has an `Index<Resource>Request` that validates `page` (≥ 1), `per_page` (1–100), the `filter.*` values, `sort` and `include`, and exposes `perPage()` (default 15). The service whitelists filters, sorts and includes with Spatie `QueryBuilder`, uses `defaultSort('-created_at', '-id')`, and returns `->paginate($perPage)->withQueryString()`.
