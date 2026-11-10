---
paths:
  - 'README.md'
  - 'CONTRIBUTING.md'
  - 'docs/**'
  - 'CLAUDE.md'
  - 'AGENTS.md'
---

# Docs

## Each document has one job
`README.md` presents the project and how to install it. `docs/QUOTTOS.md` explains what Quottos does: business rules, roles and limits. `docs/ARCHITECTURE.md` explains every code organization decision with its trade-offs, without business rules. `docs/AI_PROMPT.md` is a prompt that rebuilds this organization in a clean Laravel install, so it never names quotes, authors or categories. The endpoint reference isn't hand-written: Scramble generates it from the code at `/docs/api`.

## Write for someone who doesn't know the code
Explain why before how, use plain sentences and examples, and link to the file a reader should open. Keep the README short and point to `docs/` for details.

## Agent guidelines are generated: project rules go in .ai/rules
Laravel Boost writes `CLAUDE.md`, `AGENTS.md`, `.claude/skills` and `.github/skills`, and `composer update` rewrites them through `boost:update`, so never edit them by hand. A project convention goes in a `.ai/rules/<area>.md` file with `paths:` frontmatter, then `php artisan boost:index-rules` regenerates `.ai/rules/index.md`.
