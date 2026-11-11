---
paths:
  - 'app/**'
---

# App

## Start Eloquent queries with Model::query()
Begin every Eloquent query or create on a model class with `Model::query()` (`User::query()->where(…)`, `User::query()->create(…)`), never a static shortcut like `User::where()`, `User::find()`, `User::create()` or `User::all()`, so a database query is always visible as one. From a record, go through its relationship method (`$user->tokens()->delete()`). `tests/Arch/ModelsTest.php` reads every PHP file in `app`, `database`, `routes` and `tests` and fails on a shortcut.

## Keep the docs in step with the code
A change to what the API does also updates the controller PHPDoc (published at `/docs/api`) and `docs/QUOTTOS.md`. A change to how the code is organized also updates `docs/ARCHITECTURE.md`, `docs/AI_PROMPT.md` and the matching `.ai/rules` file.
