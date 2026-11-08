---
paths:
  - 'app/Http/Resources/**'
---

# Resources

## Responses are Laravel JsonApiResource classes
Resources extend `Illuminate\Http\Resources\JsonApi\JsonApiResource` (not `JsonResource`): declare relationships in the `$relationships` property and attributes in `toAttributes()`, listing plain model attributes by name and computed ones as keyed entries. Use `search-docs` for the JSON:API resource API.
