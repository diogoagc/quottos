---
paths:
  - 'app/Actions/**'
---

# Actions

## Writes outside an API endpoint go in a final Action with handle()
Database writes that a command, the scheduler or a job needs live in a `final` class at `app/Actions/<Domain>/<Verb><Noun>.php` with one public `handle()` that does the job and returns what the caller reports (e.g. the number of rows deleted). Create it with `php artisan make:class Actions/<Domain>/<Name>` and drop the empty constructor. The API endpoints keep writing through their resource Service. Prefer an Action over a model's `Prunable` and `model:prune` for cleanups, and delete big tables a chunk at a time so SQLite's write lock is never held for long.
