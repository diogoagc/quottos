---
paths:
  - 'app/Observers/**'
---

# Observers

## Audit through observers, not in services
Important actions are audited by model observers (`ContentAuditObserver` on quotes, authors and categories, `UserAuditObserver` on users, attached with `#[ObservedBy]`) through `AuditLog::record($event, $subject, $properties)`. Controllers and services never write audit entries. Properties hold names and statuses, never attribute values or secrets. `AuditLog` and `ModerationTransition` are append-only.

## Bulk updates skip observers on purpose
A query-builder update (`->toBase()->update()`) fires no model events, so nothing is audited per row. Use it only where one entry covers the whole change, as `UserService::delete()` does for an account's content under one `user.deleted` entry.
