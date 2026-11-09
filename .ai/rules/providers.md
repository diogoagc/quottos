---
paths:
  - 'app/Providers/**'
---

# Providers

## Named rate limiters only
Define rate limits as named `RateLimiter::for()` limiters in `AppServiceProvider::configureRateLimiting()` and apply them with `throttle:<name>`; never inline `throttle:5,1`. Every API route has `api`, every route behind `auth:sanctum` also has `writes` (it skips safe methods), and an endpoint that guesses passwords, sends emails or checks signatures gets a stricter bucket too. `tests/Feature/Bootstrap/AppTest.php` checks the first two.
