---
paths:
  - 'tests/**'
---

# Tests

## Start Eloquent queries with Model::query()
Begin every Eloquent query or create with `Model::query()` (`User::query()->where(…)`), never the static shortcuts like `User::where()`.

## Pest it() tests mirroring the app path
Write tests with `it()` (never `test()`), in a file whose path mirrors the class under test (`tests/Feature/Http/Controllers/Api/V1/AuthorControllerTest.php`, `tests/Unit/Dtos/…`). Controller tests group cases in one `describe('<action>')` block per action.
