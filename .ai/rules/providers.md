---
paths:
  - 'app/Providers/**'
---

# Providers

## Named rate limiters only
Define rate limits as named `RateLimiter::for()` limiters in `AppServiceProvider::configureRateLimiting()` and apply them with `throttle:<name>`; never inline `throttle:5,1`.
