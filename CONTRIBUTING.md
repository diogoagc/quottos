# Contributing to Quottos

Thank you for your interest in **Quottos**! Contributions and suggestions of every size are welcome: reporting a bug, proposing an idea, asking a question, improving the documentation or writing code.

This guide explains how to take part, so your time is well spent and your change can be merged.

## Start with an issue

**Every contribution starts with a [GitHub issue](https://github.com/diogoagc/quottos/issues)**, before any code is written. Search the existing issues first: someone may have had the same idea.

A good issue says:

- **For a bug**: what you did (the request, with its method, URL and body), what you expected, what you got (the status code and the response), and how to reproduce it. Leave tokens and passwords out.
- **For an improvement or a feature**: the problem it solves, what you propose, and the alternatives you thought of.
- **For a question**: what you're trying to do, and what you've already read.

Then **wait for the issue to be discussed and accepted** before you start coding. Some ideas don't fit the project, or fit better another way, and it's better to find that out before you spend an afternoon on it.

## Working on an accepted issue

1. **Fork** the repository and create a branch from `main`.
2. **Install** the project locally, as explained in the [README](README.md#installation).
3. **Read the conventions** before you write code:
   - [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) explains how the code is organized and why;
   - [docs/QUOTTOS.md](docs/QUOTTOS.md) explains the business rules;
   - [.ai/rules/index.md](.ai/rules/index.md) lists the short rules for each folder. Read the ones for the files you change.
4. **Make the change**, keeping it focused on the issue. Follow the existing structure: when in doubt, look at how a similar file next to yours is written.
5. **Test it.** Every change of behaviour comes with tests that prove it, in the file that mirrors the class you changed (`tests/Feature/...` or `tests/Unit/...`). A new endpoint covers every status it can answer: see [section 14 of the architecture document](docs/ARCHITECTURE.md#14-testing).
6. **Update the documentation** your change affects:
   - the PHPDoc of the controller action, which is the public API documentation;
   - [docs/QUOTTOS.md](docs/QUOTTOS.md) when the API behaves differently;
   - [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md), [docs/AI_PROMPT.md](docs/AI_PROMPT.md) and the matching `.ai/rules` file when the code is organized differently.
7. **Run the checks** and make sure they pass:

   ```bash
   composer lint                                  # fix the code style
   composer test                                  # code style, static analysis and every test
   php artisan scramble:analyze --fail-on-empty   # the API documentation builds without warnings
   ```

8. **Open a pull request** against `main`. Reference the issue it fixes (`fixes #123`, as the template asks), and say what changed and how you tested it. CI runs the same checks, and must be green before the pull request is reviewed.

Please don't add a dependency without discussing it in the issue first.

## Commit messages

Commits follow [Conventional Commits](https://www.conventionalcommits.org/), in lowercase, describing what the change does:

```
feat: let admins filter users by verification date
fix: answer 404 instead of 500 for an unknown category id
docs: explain the moderation history in quottos.md
test: cover the 429 of the verification endpoints
refactor: move the token pruning into an action
chore: update dependencies
```

## Using an AI assistant

You're welcome to use one. The repository ships with guidelines for AI assistants (`CLAUDE.md`, `AGENTS.md` and the rules in `.ai/rules`), so they follow the project's conventions. You stay responsible for what you submit: read and understand every line, and run the checks yourself.

## Reporting a security problem

If you find a vulnerability, **don't post its details in a public issue**. Open an issue saying that you found a security problem, without describing it, and a private way to share the details will be arranged.

## Be kind

Be respectful and constructive in issues, pull requests and reviews. Everyone here is learning, the maintainer included.

## License

By contributing, you agree that your contributions are licensed under the project's [MIT License](LICENSE).
