---
paths:
  - 'tests/**'
---

# Tests

## Start Eloquent queries with Model::query()
Begin every Eloquent query or create on a model class with `Model::query()` (`User::query()->where(…)`, `User::query()->create(…)`), never a static shortcut like `User::where()`, `User::find()`, `User::create()` or `User::all()`, so a database query is always visible as one. From a record, go through its relationship method (`$user->tokens()->delete()`). `tests/Arch/ModelsTest.php` reads every PHP file in `app`, `database`, `routes` and `tests` and fails on a shortcut.

## Pest it() tests mirroring the app path
Write tests with `it()` (never `test()`), in a file whose path mirrors the class under test (`tests/Feature/Http/Controllers/Api/V1/AuthorControllerTest.php`, `tests/Unit/Dtos/…`). Controller tests group cases in one `describe('<action>')` block per action.

## Structural rules are arch tests
A convention that can be read from the code's shape (final classes, suffixes, which layer may use which class or facade) is a Pest `arch()` test in `tests/Arch`, in the file of the layer it constrains, so breaking it fails `composer test`.
