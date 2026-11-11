---
paths:
  - 'app/Console/Commands/**'
  - 'routes/console.php'
---

# Commands

## Thin app: commands that call an Action
Application commands are named `app:<verb>-<noun>`, declare `#[Signature]` and `#[Description]` attributes, and inject the Action they need into `handle()`. They never use models, the `DB` facade or a Service (Services are for the API endpoints only): they validate their input, call one Action and report the result with `$this->components`. Generator commands (`make:service`) extend `MakeClassCommand` and read their stub from `stubs/`.

## Schedule in routes/console.php by class
Schedule commands with `Schedule::command(SomeCommand::class)->daily()` in `routes/console.php`, never by signature string or in a provider, and add the command to the dataset in `tests/Feature/Routes/ConsoleTest.php`.
