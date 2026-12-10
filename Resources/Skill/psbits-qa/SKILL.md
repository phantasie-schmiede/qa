---
name: psbits-qa
description: QA and verification protocol for PSBits TYPO3 extension repositories: the shared lint/fix/test scripts (PHPStan, php-cs-fixer, PHPUnit), the v13.4/v14.3 test matrix (runTests.sh, runLocalTests.sh, runDockerTests.sh), .Build core switching and coverage baselines. Use when running or planning tests, static analysis, code style checks, or any verification round for a PSBits extension.
---

# PSBits QA Protocol

## Mandatory verification block

After any code change, run these steps (skip an individual step only when the repo does not
have it):

1. `composer validate --no-check-publish`
2. `php -l` for every changed PHP file
3. `composer analyze:php` (PHPStan) - **never skip**, even for docblock-only changes
4. `composer lint:php -- <changed files>` (the shared phpTools runner:
   the PHP-CS-Fixer dry-run plus PHP_CodeSniffer with the Slevomat
   control-structure spacing rule; a CLI path replaces the configured
   scope of both tools)
5. `composer lint:yaml` (or `yamllint`) for changed YAML files
6. `composer test:unit` and `composer test:functional` when the repo defines them

A fully green block is the definition of done for a change.

## Shared infrastructure (`psbits/qa`)

The QA tooling lives in the `psbits/qa` package (installed into
`.Build/vendor/psbits/qa/`), not in the repository:

- Linter/fixer configuration: `.Build/vendor/psbits/qa/Resources/Quality/`
  (the cs-fixer config with the shared `PSBits/*` fixers, the `phpTools.php`
  runner behind `lint:php`/`fix:php`, the `phpcs.xml` ruleset, the phpstan
  baseline, prettier, yamllint, typoscript-lint, lint-class-attributes)
- Test matrix scripts and Docker setup:
  `.Build/vendor/psbits/qa/Resources/Testing/`
- PHPUnit XMLs are **generated** into `.Build/phpunit/` (git-ignored) before
  every test run by `renderPhpunitXml.php`; no XML is committed to the repo
- `bin/qa sync` (composer post-install/update hook) installs and syncs the
  package-managed state: the skill symlinks (see "Repo-specific QA files"),
  the git pre-commit hook, the caller CI workflow, the caller
  `composer.json` scripts, the `package.json` htmlxml scripts, the
  `allow-plugins` entries and the runtime `.gitignore` entries; `bin/qa
  check` verifies all of it (CI gate). `qa sync --dry-run` previews without
  writing; conflicts abort before any writes, `qa sync --force` explicitly
  replaces foreign hooks, workflows or skill links; both flags combine.
- Hook paths are resolved by Git (worktrees and `core.hooksPath`
  supported); without repository-local Git metadata the hook is skipped.
  `qa check` checks executable permissions too; `qa sync` repairs missing
  ones.
- The caller CI workflow (`.github/workflows/ci.yml`) is template-managed:
  it invokes the shared test-matrix workflow
  `phantasie-schmiede/qa/.github/workflows/extension-ci.yml` - the single
  source of truth for the whole CI (fix it there, not per repo)
- `bin/qa paths` lists the shared resource locations; upgrade the tooling
  with `composer update psbits/qa`

## Shared QA scripts (synced by `bin/qa sync`)

QA supplies Composer Normalize, PHPStan, TypoScript lint, PHPUnit, the
testing framework and `saschaegerer/phpstan-typo3` as regular dependencies -
no duplicate root declarations are required. Sync and check warn about root
`require-dev` pins for `saschaegerer/phpstan-typo3` that do not intersect
the branch the caller's TYPO3 constraint needs (`^2.1` for v13, `^3.1` for
v14), and about redundant `require-dev` entries for direct dependencies of
`psbits/qa`; entries are never removed automatically. Sync also adds the
missing `allow-plugins` authorizations (Composer Normalize, the
PHP_CodeSniffer Composer installer), preserving explicit disables - check
fails when a required authorization is missing or disabled - and appends
the runtime `.gitignore` entries (listed under "Repo-specific QA files").

The caller `composer.json` `scripts` section is package-managed: sync adds
the shared scripts when missing, each under its own applicability condition:

- `analyze:php` (needs `Build/Quality/phpstan.neon.dist`); `audit:composer`
  and `validate:composer` (always)
- `lint:php` / `fix:php` (the shared phpTools runner: PHP-CS-Fixer and
  PHP_CodeSniffer with the shared Slevomat ruleset; needs
  `Build/Quality/.php-cs-fixer.dist.php` and/or `.phpcs.xml.dist` - a
  missing tool is skipped, CLI paths pass to every tool that runs, and
  `fix:php` runs the PHP_CodeSniffer autofix before the PHP-CS-Fixer run)
- `lint:classes` / `fix:classes`, `lint:json` / `fix:json`, `lint:js`,
  `lint:scss` (npm proxies; the json pair runs Prettier on `package.json`)
- `lint:htmlxml` / `fix:htmlxml` (npm proxies, package-managed - see below)
- `lint:typoscript` (needs a `.typoscript` file below
  `Configuration/TypoScript`), `lint:yaml` (needs `Configuration`),
  `lint:xlf` / `fix:xlf` (check/fix the XLIFF trans-unit and group id
  order; need `*.xlf`)
- `fix:throws` (rewrites the `@throws` docblocks against the full matrix
  of supported core majors; needs the PHPStan configuration and network
  access - mechanics: the psbits-cgl skill's `TOOLING.md`)
- `test:unit` / `test:functional` (detected from `*Test.php` files in
  `Tests/Unit` / `Tests/Functional`; with any suite also `test:local`,
  `test:docker`, `test:coverage`, `test:coverage:update-baseline`,
  `test:all` and `docker:images`; empty test directories do not count)
- `lint:all`, `fix:all` and `qa` are created when missing

Existing scripts remain untouched; obsolete entries are not removed; the
`post-install-cmd` / `post-update-cmd` bootstrap stays repository-managed.

The `lint:htmlxml` / `fix:htmlxml` npm scripts are package-managed: sync
adds them when missing, migrates the legacy prettier command to the shared
Prettier runner (`Resources/Quality/prettier.mjs`) and reports every other
custom command as a conflict that only `qa sync --force` replaces. The
runner formats exactly the Prettier scope of an extension - `Classes`,
`Configuration`, `Resources` and `Tests` - so transient directories below
the repository root (`var`, `.Build`, `node_modules`, ...) are never
scanned; the repository's `Build/Quality/.prettierignore` still applies.
The tooling only applies to repositories with html, xml or xlf files in
that scope and a `package.json` (a missing scripts object is created).
`qa check` fails when the managed commands are missing or deviate; all
other npm scripts and field values are preserved; changed files are
written as JSON with two-space indentation.

The aggregate standards (a deviating aggregate is reported with the
standard printed - align it manually and commit; `qa check` enforces them
in CI):

- `fix:all`: `fix:classes`, `fix:composer`, `fix:htmlxml`, `fix:json`,
  `fix:throws`, `fix:xlf`, `fix:php` (php-cs-fixer last, normalizing what
  the other fixers wrote; additional repository `fix:*` scripts run
  alphabetically before the final `fix:php`)
- `lint:all`: alphabetical, carrying the canonical members
  (`analyze:php`, `audit:composer`, `validate:composer` when present) plus
  every `lint:*` script of the repository
- `qa`: `@fix:all`, `@lint:all` plus `@test:all` when test suites exist
- Check enforces membership for all aggregates and the execution order
  for `fix:all` and `qa` (fixes, lints, then tests); `lint:all` and
  `test:all` are membership-checked without enforcing order. Duplicate
  members fail. Individual script commands remain customizable - check
  verifies presence, not command text.

## The qa package itself (self-lint)

Inside the `psbits/qa` repository the package is linted with its own
tooling; its CI `lint` job (single PHP 8.4, after the test jobs) runs:

- `composer analyze:php` - the root `phpstan.neon.dist` includes the
  shared baseline and analyses `src`, `tests` and `bin/qa`; version-gated
  core code (v13.4/v14.3) is covered by justified `ignoreErrors` entries
  with `reportUnmatched: false`, and the conditionally declared
  `FakeLanguageServiceFactory` fixture is excluded via `excludePaths`
- `composer lint:composer`
- `composer lint:php` - the root `.php-cs-fixer.php` calls
  `CsFixerFactory::create(['src', 'tests', 'Resources'])` (the same shared
  CGL configuration the extension repositories use) and the root
  `.phpcs.xml.dist` references the shared ruleset with the same scope;
  `bin/qa` is PHPStan-analysed but not style-checked (no `.php`
  extension)

## Test matrix (repos with `test:local` / `test:docker`)

The GitHub CI is the shared workflow `extension-ci.yml` (called by the
template-managed `.github/workflows/ci.yml`); locally the same scripts run
directly:

- `sh .Build/vendor/psbits/qa/Resources/Testing/Scripts/runTests.sh <core>` - resolves the
  core via composer and runs the suites that exist (e.g. `13.4`, `14.3`);
  a suite runs when its `Tests/<Suite>` directory exists (same convention
  in `runCoverage.sh`) - unit-only repositories run unchanged, and in the
  CI their MariaDB/PostgreSQL legs are skipped entirely
- `runLocalTests.sh` - local PHP with docker databases; `runDockerTests.sh` - everything in
  containers; `buildTestImages.sh` - builds the test images
  (`psbits/<extension>-test:<php>`)
- Preparation is checked before dependency changes or container starts. Local
  tests require PHP >= 8.3, Composer, required PHP extensions and (only for
  functional suites) the selected PDO driver. SQLite is the default; inspect
  it with `php --ri pdo_sqlite`. MySQL/PostgreSQL connections are checked without
  creating databases; PostgreSQL users also need CREATEDB permission.
- Before Docker tests, run `composer docker:images`. The runner checks Docker,
  Compose, daemon access and the selected image (`PHP_VERSION`, default 8.4),
  and aborts with preparation instructions if a prerequisite is missing.
- The matrix environment is written to `composer-matrix.json` (locked in
  `composer-matrix.lock`; both gitignored); `.Build/` holds the resolved core.
- Always verify on **both** supported majors (v13.4 and v14.3) before declaring a change
  done.

## `.Build` core switching

- Switch `.Build` between v13.4 and v14.3 with `composer update 'typo3/*'` inside the repo,
  using the target major constraint.
- After switching cores, wipe stale TF functional instances:
  `.Build/public/typo3temp/var/tests/functional-*` (per-test-class caches hold stale TCA).
- After a core switch, restart DDEV (`ddev restart`) before smoke tests.

## Vendor surgery (published dependency bugs)

`.Build/` resolves *published* versions of sibling PSBits repos. If a bug lives in a
published version:

1. Patch `.Build/vendor/<vendor>/<repo>/...` locally to prove the diagnosis and unblock
   verification.
2. Fix the actual source in the sibling repo - the fix only propagates after that repo is
   pushed and re-released or re-tagged.
3. Note which published version is affected (e.g. "foundation 4.0.0 ships the broken TCA
   layout until the 4.0.1 re-release").

## Coverage

- `sh .Build/vendor/psbits/qa/Resources/Testing/Scripts/runCoverage.sh` (where present)
  runs phpunit with coverage and compares against `Build/Quality/coverage-baseline.json`.
- The baseline update script (`test:coverage:update-baseline` /
  `runCoverage.sh --update-baseline`) rewrites the baseline - only with explicit user
  approval.

## Repo-specific QA files

Only these QA files remain in the repository (everything else is shared):

- `Build/Quality/phpstan.neon.dist` - thin shim: includes the package baseline and adds
  `paths` / `excludePaths` / `ignoreErrors` / the phpstan-typo3 extension include
- `Build/Quality/.php-cs-fixer.dist.php` - thin shim: calls
  `CsFixerFactory::create([...])` with the repository's analysis scope
- `Build/Quality/.phpcs.xml.dist` - thin shim: references the shared
  ruleset (`.Build/vendor/psbits/qa/Resources/Quality/phpcs.xml`) and
  declares the analysis scope via `<file>` elements
- `Build/Quality/coverage-baseline.json` - per-repo coverage baseline
- `Build/Quality/.prettierignore` - where prettier is used (repo-relative ignore list)
- `composer.json` - the `scripts` section and the `config.allow-plugins`
  entries of the shared tooling are kept in sync by `bin/qa sync`;
  repo-specific scripts (e.g. `test:unit:update-fixtures`) are never touched
- `package.json` - the `lint:htmlxml` / `fix:htmlxml` entries are managed by
  `bin/qa sync` (the shared Prettier runner commands); every other npm script
  and all other field values are preserved
- `.gitignore` - the shared runtime entries are appended by `bin/qa sync`,
  repo-specific entries are never touched: `/.Build/` (the resolved test
  matrix core and tool state), `/.php-cs-fixer.cache` (the PHP CS Fixer
  cache), `/Build/Quality/.phpstan/` (the PHPStan tmp directory of the
  caller shim), `/composer-matrix.json` and `/composer-matrix.lock` (the
  per-leg test matrix environment), `/packages/autoload-tests/` (the unit
  test bootstrap of the oldest supported testing-framework) and `/var/`
  (the TYPO3 v14.3 `asset:publish` kernel boot)
- `.opencode/skills/psbits-qa`, `.opencode/skills/psbits-cgl`,
  `.opencode/skills/psbits-foundation` and
  `.opencode/skills/psbits-v14-compat` - symlinks into the package (created
  by `bin/qa sync`)

## Environment notes

- DDEV with PHP 8.3 as the workspace interpreter.
- `yamllint` CLI is required for `lint:yaml`.
- In restricted environments, `composer install`/`update` can fail on GitHub dist downloads
  without authentication.
- `composer.lock` is gitignored in these repos; `.Build/` is local only.
