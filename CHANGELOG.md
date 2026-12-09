# Changelog

## Unreleased

## 1.0.1 — 2026-12-09

- `partisan:check` and `partisan:about` report a service provider that throws while registering or booting, as a failing `providers` row with the exception, and go on with the other rows (#30)
- Agent mode works next to Laravel Pulse and other packages that call `reportable()`, `renderable()` or another method of Laravel's exception handler

## 1.0.0 — 2026-11-25

Partisan is stable: its commands, the `--fields` syntax, the environment variables and the agent-mode output now follow semantic versioning. Nothing to change when you upgrade from 0.5.

- The README says what 1.0 covers and lists every environment variable, `PARTISAN_WORKING_PATH` included
- A smaller download: the launch copy, docs images and agent notes stay out of the Composer package
- `composer.json` has a homepage and a docs link, both on packstub.dev
- README: the Claude Code benchmark redone on 0.5.0 with `--fields`: $0.33 a task in agent mode against $0.62 by hand

## 0.5.0 — 2026-09-17

- `--fields` on `make:model`, `make:migration` and `make:factory`: describe the columns once and all three files agree (#19)
- Foreign keys and morphs add the column, the relationship method and a related factory
- README: a Claude Code benchmark, a Filament resource in 10 turns / $0.30 with agent mode against 18 / $0.85 by hand

## 0.4.0 — 2026-09-16

- `partisan:install --agents` now writes recipes: the exact `make:` commands for your package and which files to edit
- Agent mode: `make:<name> --help` shows only the generator's own options, and a typo shows that usage right away

## 0.3.0 — 2026-09-16

Partisan learns to work with AI coding agents, and to check your package.

- `partisan:check` boots the package and reports what works, one pass / fail line each (#10)
- Agent mode: no prompts or colours, and a list of the files created and updated at the end (#5)
- `partisan:install --agents` tells agents in `AGENTS.md` to use the `make:` generators (#6)
- Generated files are formatted with your package's own Pint (#9)
- `make:filament-resource --generate` works in a package, with the form and table filled from your columns (#8)

## 0.2.0 — 2026-09-07

- Requires PHP 8.3 or newer (was 8.2), like Testbench 11 and Canvas 11 that Partisan builds on

## 0.1.0 — 2026-08-07

First release of Partisan: run every `make:` generator from your package directory and get files with your package's namespace.

Docs: https://packstub.dev/docs/partisan
