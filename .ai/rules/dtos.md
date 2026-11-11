---
paths:
  - 'app/Dtos/**'
---

# Dtos

## DTOs are final readonly Arrayable classes
DTOs live in `app/Dtos/<Resource>/<Store|Update><Resource>Dto.php` as `final readonly` classes implementing `Arrayable`, with a `fromArray()` named constructor and a `toArray()` returning the columns to persist. In Update DTOs `null` means "not sent": properties default to `null` and `toArray()` drops them. Only Form Requests build DTOs and only services and actions read them.
