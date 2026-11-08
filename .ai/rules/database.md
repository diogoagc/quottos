---
paths:
  - 'database/**'
---

# Database

## Start Eloquent queries with Model::query()
Begin every Eloquent query or create with `Model::query()` (`User::query()->where(…)`), never the static shortcuts like `User::where()`.
