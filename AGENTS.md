# AGENTS.md

How coding agents should work on ShelterKit Events. Read
[CONTRIBUTING.md](CONTRIBUTING.md) before changing anything: it covers setup,
the quality gates, the three test suites, translations, the names that must
never change, and releasing. This file lists what is easy to get wrong despite
it.

## Files this repository only carries

**Every script in `bin/` that starts with the shelterkit-dev notice** is a copy
from [shelterkit-dev](https://github.com/jwincek/shelterkit-dev):
`build-dist.sh`, `check-screenshots.sh`, `install-wp-tests.sh`,
`sync-shelterkit-dev.sh` and `versions.php`. Never edit them here: CI compares
each copy with the release it claims to be, and fails on any difference.
Change shelterkit-dev, release it, then sync, as CONTRIBUTING's "The shared
scripts" explains.

Unlike Pets and Donations, Events carries no copy of
[shelterkit-profile](https://github.com/jwincek/shelterkit-profile). Whether it
should is jwincek/shelterkit-events#6; don't add one as part of another change.

## What fails quietly, or late

- **`README.md` is for staff, not developers.** The Events → Help page renders
  it in the dashboard, and it ships in the package. Developer notes go in
  CONTRIBUTING.
- **Every PHP file starts with `defined( 'ABSPATH' ) || exit;`,** after any
  `namespace` line, and the build fails on a file without it. The unit suite
  loads class files without WordPress, so `tests/bootstrap.php` defines
  `ABSPATH`; without that, the run prints nothing, runs no tests and exits 0.
  Check that a test run reports its test count.
- **Regenerate the translation template** whenever a translatable string is
  added, removed or moved, as CONTRIBUTING's "Translations" says, with
  WP-CLI 3.x, in a folder named `shelterkit-events`. Line references count, so
  a line added above a string moves it.
- **A test that needs The Events Calendar goes in `tests/tec/`.** The
  integration suite boots the plugin against an empty stub of it, so a call
  into the real thing dies there.
- **After changing `composer.json`, refresh only the lock's hash:**
  `composer update --lock --no-install --no-scripts --no-plugins`. Then check
  that `composer.lock` changed only its `content-hash`: a Composer older than
  the one that wrote the lock also rewrites `plugin-api-version`, which should
  be put back.
- **A fix comes with the test that would have caught it,** and that test fails
  once the fix is reverted. Try it.

## Pull requests and releases

A person reviews and merges pull requests, and decides when to release. Agents
prepare both, and don't merge.

- **Work on a branch** and open a pull request. `main` is what releases are
  tagged from.
- **Never push a `v*` tag unless asked.** It starts the release workflow,
  which publishes to GitHub and WordPress.org.
- **Add an entry under `## [Unreleased]` in [CHANGELOG.md](CHANGELOG.md)** for
  anything a site, a developer or a contributor would notice. A change only
  to docs needs none.
- **Put every `@` word in backticks** in commit messages, pull request
  descriptions, issues, comments and release notes, which
  `bin/release-notes.sh` takes from CHANGELOG.md. That includes docblock tags
  such as `@since` and `@param`. GitHub links a bare one to the account of
  that name, and in a pull request, issue or comment notifies that person.

## This repository is public

Nothing about a particular shelter, site, person or machine goes into code,
tests, fixtures, commits, pull requests or issues: no real event, contact or
staff data, no keys, no site URLs, no local paths. Invent example data.

## Markdown

Hard-wrap Markdown at about 79 columns, like the other docs here.
