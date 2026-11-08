---
paths:
  - 'composer.json'
  - 'package.json'
---

# Dependencies

## Every direct dependency stays on its latest version, with caret constraints
`composer outdated --direct` and `npm outdated` must print nothing. Update with `composer update -W`, then `composer update:requirements` (`composer bump` plus `npx npm-check-updates -u`), then `npm install`. Constraints are carets (`^5.3.5`), never exact pins. On this Windows/Herd setup `composer` is a `.bat` file and cmd.exe drops a `^` passed on the command line, so write the constraint in `composer.json` and run `composer update <package>`. Dependabot (`.github/dependabot.yml`) opens the weekly updates for composer, npm and GitHub Actions.
