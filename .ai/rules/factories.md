---
paths:
  - 'database/factories/**'
---

# Factories

## UUID keys, $fillable arrays, attribute-linked factories
Models use `HasUuids` and declare `protected $fillable` / `$hidden` as arrays, not the `#[Fillable]` / `#[Hidden]` attributes. Link factories with `#[UseFactory(XFactory::class)]` on the model and `#[UseModel(X::class)]` on the factory.
