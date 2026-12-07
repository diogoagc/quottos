---
paths:
  - 'database/migrations/**'
---

# Migrations

## UUID keys and explicit on-delete actions
Tables use `$table->uuid('id')->primary()`, and foreign keys use `foreignUuid(…)->constrained()` with an explicit on-delete action (`nullOnDelete()` for `created_by`/`moderated_by`, `restrictOnDelete()` or `cascadeOnDelete()` otherwise).

## Migrations run on SQLite and MySQL
Development and the tests run SQLite while production runs MySQL, so use Blueprint wherever it can express the change (`$table->dropUnique('…')`, never a raw `DROP INDEX`), and write any raw statement so both engines accept it.
