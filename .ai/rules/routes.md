---
paths:
  - 'routes/**'
---

# Routes

## Model non-CRUD actions as their own resource controller
Controllers only use resource method names (`index`, `show`, `store`, `update`, `destroy`). Give a non-CRUD action its own noun-named controller instead of a custom method, e.g. moderating an author is `AuthorModerationController@update` on `Route::apiSingleton('authors.moderation', …)`, and login/logout is `AccessTokenController@store`/`destroy`.

## Named rate limiters only
Define rate limits as named `RateLimiter::for()` limiters in `AppServiceProvider::configureRateLimiting()` and apply them with `throttle:<name>`; never inline `throttle:5,1`. Every API route has `api`, every route behind `auth:sanctum` also has `writes` (it skips safe methods), and an endpoint that guesses passwords, sends emails or checks signatures gets a stricter bucket too. `tests/Feature/Bootstrap/AppTest.php` checks the first two.

## Verified email by default
Every route behind `auth:sanctum` also needs `verified` (the app's `EnsureEmailIsVerified`, which always answers a JSON:API 403), except what an unverified account needs to verify its address: `auth.me`, `auth.me.update`, the two `auth.verification.*` routes and the logouts. `tests/Feature/Http/Middleware/EnsureEmailIsVerifiedTest.php` fails on a new route that forgets it.
