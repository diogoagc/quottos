---
paths:
  - 'app/**'
---

# App

## Start Eloquent queries with Model::query()
Begin every Eloquent query or create on a model class with `Model::query()` (`User::query()->where(…)`, `User::query()->create(…)`), never a static shortcut like `User::where()`, `User::find()`, `User::create()` or `User::all()`, so a database query is always visible as one. From a record, go through its relationship method (`$user->tokens()->delete()`). `tests/Arch/ModelsTest.php` reads every PHP file in `app`, `database`, `routes` and `tests` and fails on a shortcut.

## Eloquent first, the DB facade only where Eloquent can't
Read and write through Eloquent, never `->toBase()` or a table name: bulk `update()`, `delete()` and `restore()` run on a model query (inside `Model::withoutTimestamps()` when `updated_at` must not change), and validation rules take the model class (`Rule::exists(Author::class, 'id')`, `Rule::unique(User::class, 'email')`). Use the `DB` facade only for what Eloquent has no API for: `DB::transaction()`, a table without a model (`password_reset_tokens`), the health check's `select 1`, and migrations, which never use models because a model describes today's schema. A raw fragment stays on an Eloquent query and only where no builder method fits, like `whereRaw('lower(name) = lower(?)')`, which must match the unique index.

## Keep the docs in step with the code
A change to what the API does also updates the controller PHPDoc and the overview in `config/scramble.php` (both published at `/docs/api`), and `docs/QUOTTOS.md`. A change to how the code is organized also updates `docs/ARCHITECTURE.md`, `docs/AI_PROMPT.md` and the matching `.ai/rules` file.
