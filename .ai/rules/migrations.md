---
paths:
  - 'database/migrations/**'
---

# Migrations

## UUID keys and explicit on-delete actions
Tables use `$table->uuid('id')->primary()`, and foreign keys use `foreignUuid(…)->constrained()` with an explicit on-delete action (`nullOnDelete()` for `created_by`/`moderated_by`, `restrictOnDelete()` or `cascadeOnDelete()` otherwise).
