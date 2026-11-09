---
paths:
  - 'app/Policies/**'
---

# Policies

## Admins pass in before(); private records 404 for non-owners
Policies are `final` and start with `before()` returning `true` for admins and `null` otherwise. Check ownership with `$model->isOwnedBy($user)`; for private, user-owned records (authors, categories, and quotes that aren't published) deny non-owners with `Response::denyAsNotFound()` so they can't learn the record exists. Lists apply the same rule with a scope, e.g. `Quote::visibleTo($user)`.
