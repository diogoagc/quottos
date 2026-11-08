---
paths:
  - 'app/Models/**'
---

# Models

## UUID keys, $fillable arrays, attribute-linked factories
Models use `HasUuids` and declare `protected $fillable` / `$hidden` as arrays, not the `#[Fillable]` / `#[Hidden]` attributes. Link factories with `#[UseFactory(XFactory::class)]` on the model and `#[UseModel(X::class)]` on the factory.

## Ownership and validation come from model concerns
Records a user owns use the `HasCreator` concern (`created_by` filled from the logged-in user, `creator()`, `isOwnedBy()`, `ownedBy` scope); records admins validate use `HasValidator` (`markAsValidatedBy()`, `validated`/`notValidated` scopes). Write new scopes as protected `#[Scope]` methods.
