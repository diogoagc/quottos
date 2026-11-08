---
paths:
  - 'tests/Feature/**'
---

# Feature

## Endpoint tests: route(), actingAs helpers, real services
Call endpoints with `getJson(route('authors.index'))` etc. and authenticate with `actingAsUser()` / `actingAsAdmin()` from `tests/Pest.php`. Assert with named status helpers (`assertNotFound()`, not `assertStatus(404)`), `assertJsonPath()`, and `assertJsonValidationErrors()` with the exact message. Don't mock app classes: tests run through the real services and database.
