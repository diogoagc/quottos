---
paths:
  - 'app/Console/Commands/**'
  - 'routes/console.php'
---

# Commands

## Thin app: commands that call a Service or an Action
Application commands are named `app:<verb>-<noun>`, declare `#[Signature]` and `#[Description]` attributes, and inject the Service or Action they need into `handle()`. They never use models or the `DB` facade themselves: they validate their input, call one method and report the result with `$this->components`. Generator commands (`make:service`) extend `MakeClassCommand` and read their stub from `stubs/`.

## Schedule in routes/console.php by class
Schedule commands with `Schedule::command(SomeCommand::class)->daily()` in `routes/console.php`, never by signature string or in a provider, and add the command to the dataset in `tests/Feature/Routes/ConsoleTest.php`.
