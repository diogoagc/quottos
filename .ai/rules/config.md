---
paths:
  - 'config/**'
  - '.env.example'
---

# Config

## App settings get their own config file and a documented env variable
A setting of the app's own goes in its own file under `config/` (like `config/logs.php`), whose comment says what it does, its default and what `null` means. Its env variable goes in `.env.example` with a one-line comment. Code reads it with `config()`, never `env()`. Config values stay scalars and arrays: an object in a config file breaks `config:cache`.

## Explain every change to a framework config file
When a framework config file (`config/database.php`, `config/cors.php`, …) differs from Laravel's default, a comment above the changed key says why, e.g. the SQLite `IMMEDIATE` transaction mode.
