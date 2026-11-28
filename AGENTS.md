# Agent instructions

This repository is the `lyrasoft/agents` Windwalker Package (namespace `Lyrasoft\Agents`), not a host application.

- Keep changes scoped to this package. Editing the consuming host app is allowed when the task requires it.
- Before editing any other Composer-installed package, ask the user for confirmation.
- Package structure and `install()` resources: see the Windwalker package development docs.
- Test: `composer test`
- Code style: `composer cs-check` (check) / `composer cs-fix`; run `composer prepare-hooks` once to enable the pre-commit hook
