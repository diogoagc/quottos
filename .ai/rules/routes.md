---
paths:
  - 'routes/**'
---

# Routes

## Model non-CRUD actions as their own resource controller
Controllers only use resource method names (`index`, `show`, `store`, `update`, `destroy`). Give a non-CRUD action its own noun-named controller instead of a custom method, e.g. validating an author is `AuthorValidationController@store`/`destroy` on `Route::apiSingleton('authors.validation', …)`, and login/logout is `AccessTokenController@store`/`destroy`.

## Named rate limiters only
Define rate limits as named `RateLimiter::for()` limiters in `AppServiceProvider::configureRateLimiting()` and apply them with `throttle:<name>`; never inline `throttle:5,1`.
