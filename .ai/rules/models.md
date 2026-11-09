---
paths:
  - 'app/Models/**'
---

# Models

## UUID keys, $fillable arrays, attribute-linked factories
Models use `HasUuids` and declare `protected $fillable` / `$hidden` as arrays, not the `#[Fillable]` / `#[Hidden]` attributes. Link factories with `#[UseFactory(XFactory::class)]` on the model and `#[UseModel(X::class)]` on the factory.

## Ownership and moderation come from model concerns
Records a user owns use the `HasCreator` concern (`created_by` filled from the logged-in user, `creator()`, `isOwnedBy()`, `ownedBy` scope); records admins moderate use `HasModeration` (`status` cast to the `ModerationStatus` enum, new records `pending`, `isPending()`/`isApproved()`/`isRejected()`, `markAsApprovedBy()`/`markAsRejectedBy()`, a `revision` that `markAsEdited()` bumps and a save of any fillable attribute calls, sending the record back to pending, `pending`/`approved`/`rejected` scopes, and an append-only `moderationTransitions()` history written by `ModerationObserver`). Write new scopes as protected `#[Scope]` methods.
