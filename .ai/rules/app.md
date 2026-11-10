---
paths:
  - 'app/**'
---

# App

## Start Eloquent queries with Model::query()
Begin every Eloquent query or create with `Model::query()` (`User::query()->where(…)`), never the static shortcuts like `User::where()`.

## Keep the docs in step with the code
A change to what the API does also updates the controller PHPDoc (published at `/docs/api`) and `docs/QUOTTOS.md`. A change to how the code is organized also updates `docs/ARCHITECTURE.md`, `docs/AI_PROMPT.md` and the matching `.ai/rules` file.
