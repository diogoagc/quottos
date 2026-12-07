---
paths:
  - 'app/Actions/**'
---

# Actions

## One specific operation per final Action with handle()
Everything that isn't listing, creating, updating or deleting a resource is an Action: a `final` class at `app/Actions/<Domain>/<Verb><Noun>.php` with one public `handle()` that does one named operation and returns what the caller reports (`ModerateQuote`, `LogInUser`, `PromoteUserToAdmin`, `PruneLogs`). Create it with `php artisan make:class Actions/<Domain>/<Name>` and drop the empty constructor. The base operations of a resource (`paginate`, `create`, `update`, `delete`) stay in its Service. Don't end the name with `Request`, `Service`, `Resource`, `Policy`, `Dto` or `Command`: those suffixes belong to other folders.

## Called from the edges, never from a Service
Controllers for a specific operation (moderation, login), commands, jobs and middleware call Actions. Services and Actions never call each other: a rule both need goes on the model (a method or a scope).

## Database writes happen in Services and Actions only
Controllers, commands and middleware never write to the database: they call a Service or an Action. The one exception is observers, which write the audit log and the moderation history. Prefer an Action over a model's `Prunable` and `model:prune` for cleanups, and delete big tables a chunk at a time so the database's locks are never held for long.
