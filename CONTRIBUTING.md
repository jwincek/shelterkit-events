# Contributing to ShelterKit Events

ShelterKit Events is one of the ShelterKit plugins, alongside ShelterKit Pets
and ShelterKit Donations. Bug reports and pull requests are welcome. Support
questions belong on the WordPress.org forum; see
`.github/ISSUE_TEMPLATE/config.yml`. Security problems go through a private
advisory, as `SECURITY.md` explains.

## Requirements

- PHP 8.1 or newer. 8.1 is the floor the plugin header promises, and CI pins
  test jobs to it on purpose: syntax that is only a type error on a newer PHP
  can be a parse error on 8.1, which stops the plugin loading at all.
- WordPress 6.9 or newer, with The Events Calendar (free) active
- Composer, and Node for the JS and CSS lint

## Setup

```sh
composer install
npm ci
npm start   # optional: wp-env with The Events Calendar installed
```

The block is server-rendered and there is no build step, so what is in the
repository is what runs.

## Quality gates

Run these before opening a pull request. CI runs every one of them, most
through the workflow the ShelterKit plugins share from jwincek/shelterkit-dev,
so their CI jobs are named "Shared CI / ...". Branch protection requires the
"CI passed" job, which fails when any of them fails:

```sh
bin/versions.php check  # version metadata agrees, and CI's wp-versions cover the readme's range
composer lint           # WordPress coding standards
npm run lint:js
npm run lint:css
composer test           # unit and integration suites
bin/build-dist.sh       # packaging, with its leak guard
```

### Coding standards

`phpcs.xml.dist` applies the `WordPress` ruleset, every `WordPress.Security.*`
sniff included. Where a sniff is excluded, the file says why.

Reference individual sniffs in `phpcs.xml.dist`, never a whole category. A
`<rule ref>` to a category adds every sniff in it rather than narrowing what is
already there, and `phpcbf` will then rewrite production files to match.

### Tests

```sh
composer test:unit         # pure functions, no WordPress
composer test:integration  # needs the WordPress test library
composer test:tec          # also needs The Events Calendar (see below)
```

Install the test library with an explicit WordPress version.
`latest` is not a tag in the `wordpress-develop` repository and returns a 404:

```sh
bin/install-wp-tests.sh wordpress_test root root 127.0.0.1:3306 7.2
```

The integration suite does **not** load The Events Calendar.
`tests/integration/bootstrap.php` defines an empty `Tribe__Events__Main` so the
plugin boots, and generation is tested through dry runs. The empty stub is
deliberate: a test that strays into a real The Events Calendar call dies
loudly instead of passing against a fake.

Those paths are covered by the third suite, in `tests/tec/`, which loads a
real copy of The Events Calendar: generating events, saving a program,
replacing an event, the event-list block and `GET /upcoming`. Point `TEC_DIR`
at an unpacked `the-events-calendar` plugin, such as a local site's:

```sh
TEC_DIR=/path/to/wp-content/plugins/the-events-calendar composer test:tec
```

CI downloads the version pinned in `.github/workflows/ci.yml`. The Events
Calendar keeps each event in its own tables as well as post meta, and its
queries read the tables, so a test that changes an event's dates should check
both with `assertTecAgrees()`.

A post type, taxonomy or meta the plugin registers stays registered for the
whole test run. `WP_UnitTestCase` resets them only for WordPress core's own
suite. A test that unregisters something must restore it.

### Translations

Every user-facing string uses the `shelterkit-events` text domain. CI
regenerates the template and fails if the committed one differs:

```sh
wp i18n make-pot . languages/shelterkit-events.pot \
  --domain=shelterkit-events \
  --exclude=tests,vendor,node_modules,build,assets-src,screenshots-draft
```

Regenerate and commit whenever you add, move or remove a translatable string;
line references count. Use WP-CLI 3.x, as CI does. WP-CLI 2.x lays the file
out differently, so a template it makes fails the check.

Run it in a folder named `shelterkit-events`. `make-pot` builds the
`Report-Msgid-Bugs-To` header from the folder name, so a checkout or worktree
under any other name produces a template CI rejects.

### Plugin Check

This is the check WordPress.org applies. Run it against the **built** package,
never the repository, and pass the slug:

```sh
bin/build-dist.sh
wp plugin check build/shelterkit-events --slug=shelterkit-events
```

Checking the repository reports errors on development files users never
receive, and misses whatever the packaging actually produced. Without
`--slug`, Plugin Check takes the expected text domain from the folder name.

## The shared scripts

`bin/install-wp-tests.sh`, `bin/check-screenshots.sh`, `bin/versions.php`,
`bin/build-dist.sh` and `bin/sync-shelterkit-dev.sh` are copies of the scripts
in [shelterkit-dev](https://github.com/jwincek/shelterkit-dev), taken from the
release that `release.yml` pins. **Never edit them here**: change
shelterkit-dev, tag a release, then sync it:

```sh
bin/sync-shelterkit-dev.sh vX.Y.Z   # take a release; moves the release.yml pins to it
bin/sync-shelterkit-dev.sh          # after Dependabot moves the pins: copy what they name
bin/sync-shelterkit-dev.sh --check  # what CI runs
```

The "Shared scripts match shelterkit-dev" CI job fails on an edited copy, a
lost executable bit, or copies from a different release than the pins, so a
Dependabot pull request that moves the pins needs the sync run on its branch.
Each shared script starts with a notice saying where it lives; a script in
`bin/` without that notice belongs to this plugin.

`bin/build-dist.sh` reads its settings from `extra.shelterkit-dev` in
`composer.json`: `build-allow` lists the top-level files and folders the
package may contain, and `build-require` the paths it must contain. `README.md`
is in both because the Help page renders it. A new top-level runtime folder
needs adding to `build-allow`, or the build fails. The build also fails on a PHP
file that doesn't start with `defined( 'ABSPATH' ) || exit;`, after any
`namespace` line; `tests/bootstrap.php` defines `ABSPATH` so the unit suite can
load those files.

## What must not change

These names are stored in the database or in post content, so renaming any of
them breaks existing sites:

- The `shelter_program` post type and the `shelter_program_cat` taxonomy
- Every `_shelter_*` meta key, including `_shelter_prog_*` on programs and
  `_shelter_generated_hash`, which generation uses to avoid duplicate events.
  So is how that hash is built (`Event_Generator::make_hash()`): change it and
  every existing event stops matching, unless a migration like
  `Hash_Migration` rewrites them first.
- An event belongs to the program in `_shelter_program_post_id`. Link and
  filter by that, never by `_shelter_program_slug`, which is only for display
- The options `shelter_events_blackout_dates`,
  `shelter_events_delete_data_on_uninstall`,
  `shelter_events_programs_imported` and `shelter_events_hash_version`
- The cron hook `shelter_events_generate_recurring`
- The transients `shelter_events_last_generation` and
  `shelter_events_sync_result_*`
- The block name `shelter-events/event-list` and the values of its `layout`
  attribute (`list`, `card`, `compact`), which are saved in post content
- The `shelter-events/v1` REST namespace and the `shelter-events/*` ability
  names

The `Shelter_Events\` namespace, the `SHELTER_EVENTS_*` constants and the
`shelter_events_*` function prefix are internal. They deliberately do not
follow the plugin's public name, which is why the rename to ShelterKit Events
took one commit.

## Releasing

The release pull request sets the version everywhere it is recorded, the block
and `package.json` included, and turns `CHANGELOG.md`'s `## [Unreleased]` into
the release:

```sh
bin/versions.php set X.Y.Z --dry-run   # what it would change
bin/versions.php set X.Y.Z             # then add readme.txt's "= X.Y.Z =" section
```

Regenerate the `.pot` too if any strings changed.

Pushing a `v*` tag runs `.github/workflows/release.yml`. It repeats the CI
gates, then calls the release steps the ShelterKit plugins share,
`release-plugin.yml` in [jwincek/shelterkit-dev](https://github.com/jwincek/shelterkit-dev),
at the version `release.yml` pins. Those refuse a tag that isn't on `main`,
build the package, create the GitHub release with the zip and this version's
notes, and deploy the same files to WordPress.org last. Tag the commit on
`origin/main` that the release PR merged as, never whatever a local checkout
happens to have; a tag anywhere else is refused. The deploy is skipped until
the `SVN_USERNAME` and `SVN_PASSWORD` repository secrets exist, which is only
possible once the plugin is approved.

If a run fails after the tag is correct, re-run it from the Actions tab with
the tag as input. A pull request that changes the release setup, the version
or `CHANGELOG.md` (the release PR included) runs the checks, the build and the
release notes as a dry run, publishing nothing.
