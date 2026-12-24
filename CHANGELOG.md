# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- **The Shelter Event List's event titles skipped a heading level** (#67).
  They were always H3, and the plugin's own events archive puts the list
  straight under the page's H1. The block now has a heading level setting,
  H2 to H6, defaulting to H2, as ShelterKit Pets' and ShelterKit Donations'
  lists do. Existing lists change from H3 to H2; a list placed under an H2
  section heading should be set to H3, as the "Bingo night" pattern now is.

## [2.4.0] - 2026-12-23

### Added

- **Cancel one event from the events list or the Generate page** (#2). Staff
  could cancel a single date only through the `shelter-events/cancel-event`
  ability or the REST route; on screen, the workaround was Replace, which left
  a stray draft. Generated events that haven't started now have a Cancel
  action beside Replace, for Editors and Administrators. It asks first, at the
  top of the screen, with an optional reason that visitors see, and cancels
  through the same ability. A cancelled event keeps an Edit link on the
  Generate page, where its Event Status box can undo the cancellation. The
  next generation run leaves a cancelled date alone, now as a tested rule.
- **A Bingo style for the Shelter Event List, and a "Bingo night" pattern.**
  The style puts a B-I-N-G-O header over the list and shows each date as a
  bingo ball with its call: the 22nd is I 22. The accent is never text on the
  page: the header's letters sit on the accent in the color Shelter Details
  picks for it, or black on this plugin's orange (5.03:1), and the rest is
  the theme's text. The style's lines include the text color, so it still
  reads in a section colored like the accent, where an accent ring alone
  would vanish. The calls are `aria-hidden`, so screen readers still hear the
  date. The pattern, under a new ShelterKit Events category, places the list
  in the style as cards; the letters are translatable, as one five-letter
  string.

### Changed

- **The block editor previews the Shelter Event List** as the page shows it,
  instead of a placeholder, so a layout or style choice shows at once.
- **The WordPress.org screenshots show this release**: the venue and
  organizer choices, the Cancel action, the list in the theme's colors, and a
  ninth screenshot of the Bingo style. `bin/capture-screenshots.js` captures
  it from a page holding the "Bingo night" pattern (`WP_BINGO_PAGE`).
- `bin/check-versions.sh` is replaced by `bin/versions.php`, the version script
  the ShelterKit plugins share from jwincek/shelterkit-dev v1.2.0. CI and the
  release run `bin/versions.php check`, which checks everything the old script
  did and adds `package-lock.json`, composer's PHP constraint and platform, and
  Plugin Check's WordPress version. `bin/versions.php set X.Y.Z` sets the
  version for a release, in the block and `package.json` too.
- The release steps are now shared with the other ShelterKit plugins, in
  `release-plugin.yml` from jwincek/shelterkit-dev, which `release.yml` calls
  at a pinned version after this plugin's own checks. The GitHub release is
  now created before the WordPress.org deploy rather than after, and the
  deploy publishes the built folder, the same files as the zip. A tag must be
  on `main`, a failed release can be re-run from the Actions tab, and a pull
  request that changes the release setup, the version or the changelog gets a
  dry run that publishes nothing.
- `bin/install-wp-tests.sh` and `bin/check-screenshots.sh` are now copies of
  the scripts shared in jwincek/shelterkit-dev 1.1.0, made and checked by the
  new `bin/sync-shelterkit-dev.sh` and a new CI job. The screenshot check now
  also counts `.jpg`, `.jpeg` and `.gif` files, leaves translated screenshots
  alone, and fails on two files for one number or an upper-case name. The
  release workflow's pin moves to v1.1.0, which changes nothing in it.
- `bin/build-dist.sh` is now the build script shared in jwincek/shelterkit-dev
  v1.3.0. It builds the same files as before. Instead of looking for known
  development files, it fails on any top-level file or folder that
  `build-allow` in `composer.json` doesn't list. It also fails on a file git
  doesn't track or a PHP file without a direct-access guard, and lists every
  problem at once. The required files move to `build-require`. The release
  workflow's pin moves to v1.3.0.
- CI now runs the checks the ShelterKit plugins share from `ci-plugin.yml`
  in jwincek/shelterkit-dev, which `ci.yml` calls at the same pinned version
  as the release steps. Those jobs are now named "Shared CI / ...", and a new
  "CI passed" job fails when any job fails, so branch protection needs to
  require only that one. The tests with The Events Calendar and the release
  notes preview stay Events' own. Following jwincek/shelterkit-profile#16,
  PHPUnit runs on PHP 8.1 with WordPress 6.9, 7.1 and 7.2 and on PHP 8.6 with
  7.2, in place of PHP 8.3, and `php -l` runs on every PHP file on each
  version from 8.1 to 8.6. Plugin Check runs on WordPress 7.2, and the release
  checks that every built PHP file parses on PHP 8.1. `bin/versions.php` reads
  the WordPress versions CI tests from `ci.yml`'s `wp-versions`. Both
  workflows' shelterkit-dev pins move to v1.4.0.

### Deprecated

- `Event_Generator::resolve_venue_public()` and `resolve_organizer_public()`,
  which found or made a record by name. They still work; use
  `Linked_Records::resolve()`.

### Fixed

- **The Shelter Event List ignored its alignment, spacing and Additional CSS
  class settings on the page.** The block offers them, but its markup never
  received them. They now apply, to the empty-list message too.
- **In a Stack group, the card layout's rows were stretched apart**, and a
  Stack around that Stack kept empty space below the list: on a 1280px page,
  rows of 455px instead of 300px, and 460px of empty space. WordPress lets a
  vertical Stack wrap, and a wrapping flex container measures its children at
  their narrowest, where the card grid is one column. A vertical Stack that
  holds the list no longer wraps, and in any flex layout the list takes the
  full width.
- **Every PHP file refuses to run when requested directly.** 16 files that
  only declare a class had no `defined( 'ABSPATH' ) || exit;` guard.
  WordPress.org's review asks for it in every file, and the build now fails
  without one. The unit suite's bootstrap defines `ABSPATH`, because without
  it the first guarded file would end the run with no tests and exit code 0.
- **No deprecation notice on PHP 8.6.** PHP 8.6 deprecates a class constant
  named `namespace`, and `Shelter_Events_REST` used one for its REST
  namespace, so any request that loaded the class could log a notice. It's
  now `REST_NAMESPACE`; the routes are unchanged.
- **A cancellation reason keeps its backslashes.** `update_post_meta()`
  removes backslashes from what it saves, so a reason such as `Rain\snow`
  was stored as `Rainsnow`, from the screen, the REST route, the ability and
  the 2.3.0 conversion alike.
- **The Event List block follows the theme's colors** (#59). Its grey text
  read 3.5:1, its orange day names and title hover 4.0-4.2:1 and its Cancelled
  badge 2.8:1 on every theme. On a dark style its cards stayed white, with the
  theme's light text on them, and a cancelled card was faded to 75%, which
  took its details down to 2.3:1. Text and surfaces are now shares of the
  theme's text color; the accent is the shared ShelterKit accent when Shelter
  Details prints one, and never text (#64). Sites often color a section with
  it, as the default themes' dark sections are colored like the accent
  Shelter Details picks for them, and there day names and a hovered title in
  the accent read 1.9-3.8:1. Day names are the text color, a hovered title is
  underlined, and the card's hover edge mixes the text color into the accent
  so it still shows there. Cards take the page's background with a light edge
  instead of white, a cancelled card is marked by a faint red tint, its red
  edge and a darker red badge instead of fading, and the badge reads 6.5:1.
- **A program's venue and organizer are linked by ID, so edits reach the
  calendar** (#47). A program used to name its venue and organizer, and every
  generation and save looked for a record with that exact name in The Events
  Calendar. Its address, phone, email and website reached the calendar only
  when the record was new, a second program's different details were dropped
  without a word, and renaming a venue made a second one. The program screen
  now offers The Events Calendar's venues and organizers to choose from, or
  "Add a new venue…" with today's fields; the details are kept on the venue or
  organizer itself, linked from the program, so a change or a rename there
  reaches every program and event that uses it. On the first load after
  upgrading, saved programs are linked to the existing record of the name they
  hold, making and publishing nothing; one whose record doesn't exist yet is
  linked on its next generation or save, as before. The name and detail fields
  stay on the program, as a copy of the linked record's, so the Generate page
  and an earlier version still have them. A trashed venue or organizer is not
  made again: new events get none, and the program screen says so.
- **The program screen shows its notices after a save in the block editor.**
  The block editor saves the Event Schedule Settings in the background and
  follows WordPress's redirect to the edit screen, unseen; that page used up
  the one-time notices, so "N existing events were updated" never appeared.
  They now wait for the next screen staff see, and after a save that changes
  the venue or organizer the screen reloads, so it shows the record now
  linked.

## [2.3.1] - 2026-12-11

### Changed

- Program categories no longer have public pages. Their archives at
  `/shelter-program/<category>/` listed events, were offered to search engines
  and sitemaps, and repeated The Events Calendar's category pages, where events
  get the matching category. Program categories stay in the admin, the editor
  and the REST API, and the stored rewrite rules are rebuilt once on update, so
  the old addresses stop working (#42).
- A fresh install no longer gets five program categories (Fundraiser, Clinic,
  Adoption, Education, Volunteer). Importing the sample programs creates the
  two they use, with their names and descriptions, and reuses a category with
  the same slug or name. Existing sites keep the categories they have (#43).

### Fixed

- A deleted default program category, or one renamed in both name and slug,
  came back on the next page load, because the defaults were re-created on
  every request (#43).

## [2.3.0] - 2026-12-11

### Changed

- **Renamed to ShelterKit Events.** The plugin joins ShelterKit Pets and
  ShelterKit Donations under a shared name; the slug and text domain are now
  `shelterkit-events`. "Wrapper" described the implementation rather than what
  the plugin does. Stored data is untouched: the `shelter_program` post type,
  its taxonomy and meta, the plugin's options, cron hook and transients, the
  `shelter-events/event-list` block, the `shelter-events/v1` REST namespace and
  the `shelter-events/*` abilities all keep their existing names, so upgrading
  is a no-op for existing content.
- **Sample programs are no longer imported on activation.** Activation now
  creates no content at all. The bundled examples are offered on the Generate
  Events screen and imported only when an administrator clicks "Import sample
  programs". Sites that already imported them are unaffected.
- The bundled sample data is now clearly fictional. Previous releases shipped a
  real organisation's addresses, phone numbers, contact email and booking URL,
  which were written into every install that activated the plugin.
- Tested up to WordPress 7.2.

### Added

- `bin/build-dist.sh` — builds the runtime-only package from `.distignore` and
  fails if a development file leaks into it or a runtime file goes missing.
- `bin/check-versions.sh` — verifies the plugin header, readme, changelog,
  `package.json`, `block.json` and the `.pot` all agree on the version.
- `languages/shelterkit-events.pot` for translators.
- A release workflow that publishes to WordPress.org on a version tag.
- A test suite: 259 tests covering generation dates and blackouts, the sample
  import's idempotency, event tags and categories, replacement events,
  cancelled events, trashing and restoring a program's events, deleted events,
  event times and time zones, dates and times in the site's language and
  formats, the Generate Events page, uninstall, ability registration, REST
  authorisation, program field sanitising and visibility, the program details
  shown to visitors, activation side effects, and a guard that the bundled
  sample data stays fictional. CI runs the unit and integration suites on
  WordPress 6.9, 7.1 and 7.2 under PHP 8.1, and on 7.2 under PHP 8.3. A third
  suite runs generation, program saves, event replacement, event titles, the
  event-list block and `GET /upcoming` against a real copy of The Events
  Calendar, including programs in other time zones, past midnight and across a
  clock change. The release gate runs all three. `bin/check-versions.sh` fails
  if the lowest and highest WordPress versions CI tests stop matching the
  readme's "Requires at least" and "Tested up to".

### Fixed

- The sample import's duplicate check only looked at published programs, so a
  sample the user had drafted was invisible to it and re-importing added a
  duplicate alongside. Harmless while the import ran once on activation; not
  harmless now that it is a button.
- **A program recreated under the same name got no events** (#8). Generated
  events were matched to their program by slug in some places and by post ID
  in others. When a program was trashed and a new one created with the same
  title, the new one inherited the slug: generation found the old program's
  events, created nothing for the whole lookahead window, and saving the new
  program could not sync the events the block showed for it. Events now
  belong to a program by post ID everywhere. The duplicate check hashes the
  program's ID instead of its slug, and the event-list block and
  `GET /upcoming?program=` turn the slug they are given into the program that
  has it now. On the first request after updating, existing events' hashes are
  rewritten to the new form. Each keeps the date it was generated for, even if
  it was later moved to another day, so nothing is generated twice. The
  `_shelter_program` meta, which every event carried and nothing read, is no
  longer written, and the update deletes it.
- **Events made by the daily run got no tags, and no event got an Events
  Calendar category** (#19). Generation passed both to The Events Calendar's
  create API, which hands them to `wp_insert_post()` as `tax_input`.
  WordPress applies that only when the current user may assign terms, and the
  daily cron runs with no user; for the hierarchical `tribe_events_cat` it
  also takes term IDs only, and generation passed names. Tags and categories
  are now set directly after the event is created, by one helper that
  generation and sync share. Each program category is matched to an Events
  Calendar category by slug, then by name, and created if there is none.
  Events also get all of their program's categories rather than only the
  first. Events that already exist get their tags and categories the next
  time their program is saved. The unused `event_cat` entries are gone from
  the sample config.
- **Event times in a program's own time zone, and past midnight** (#17).
  Saving a program converted its events' times to UTC with the site's time
  zone while storing the program's, so a program in another zone got UTC
  times that disagreed with its local ones. The Events Calendar quietly
  ignores such dates, so its own tables, which its lists read, kept the old
  times and the event dropped off upcoming lists early. A program whose end
  time was before its start time got events that ended before they began.
  Both generation and sync now build each occurrence with
  `Event_Generator::occurrence_times()`: local times, UTC and duration in the
  program's zone, with an end at or before the start moved to the next day.
  The Replace row action read an event's local start time as UTC and
  disappeared hours early on sites west of UTC; event start times are now
  read in the event's own zone. A program's time zone now defaults to the
  site's (the form lists it first), where it was America/New_York for every
  site, and the sample programs follow the site too. Programs that already
  have a zone keep it, and only real time zones are accepted.
- **A replaced date disappeared from event lists** (#22). Replace creates the
  special event as a draft, but the event-list block and `GET /upcoming` hid
  the original as soon as it had a replacement, so the date vanished while
  the replacement was unpublished. A list filtered to one program never showed
  the replacement at all, since it isn't linked to the program. Now the
  original stays listed, marked cancelled, until the replacement is published,
  and then the replacement takes its place, in program lists too
  (`Replacements::apply_to_list()`). The replacement's edit screen says what it
  replaces, and the Generate Events overview shows "Replacement not published"
  for a draft. Replace also creates the replacement before cancelling the
  original: if creating it failed, the original was left cancelled and could
  not be replaced again.
- **Cancelling an event now uses The Events Calendar's event status** (#21).
  Cancel and Replace set TEC's own status, "canceled", and its reason, the
  same fields TEC's Event Status box writes. TEC then tells search engines the
  event is cancelled (schema.org `eventStatus`) and shows the status and
  reason on the event page and in its calendar views; the plugin adds
  `STATUS:CANCELLED` to TEC's iCal feed, so subscribed calendars see it too.
  The reason is shown in the event-list block and returned by
  `GET /upcoming` as `cancel_reason`; before, it was stored and read nowhere.
  "[CANCELLED] " is no longer put in front of the title, where it could not be
  translated and could be added twice. Cancelling an event that is already
  cancelled changes nothing. Events cancelled by an earlier version are
  converted once on upgrade: they get TEC's status and reason, lose the title
  prefix, and the old `_shelter_cancelled` and `_shelter_cancel_reason` meta is
  removed.
- **Changing a program's days left its events on the old days** (#18), so
  the program showed on both until each old event passed. On save, upcoming
  events on days the program no longer runs are moved to the trash, and the
  save notice says how many. Events staff moved to another day, and replaced
  events, are left alone; past events always are. Generation skips any date
  that already has an event, trashed ones included, so adding a day back
  would have left those dates empty: the events trashed for being off
  schedule (`_shelter_trashed_by` = `schedule`) are restored instead, then
  updated by the same save.
- **Clearing a program's venue, organizer, tags or category did nothing to
  its events** (#18). Each now clears on the events too. A venue, organizer
  or category that is set but cannot be resolved still leaves the event's
  alone.
- **Trashing a program left its events on the calendar** (#11), with nothing
  left that could update them. Its upcoming events now go to the trash with
  it (`_shelter_trashed_by` = `program`), and restoring the program restores
  them, each to the status it had rather than core's default of draft. A
  program deleted without passing through the trash has its upcoming events
  trashed too. Past events, events staff had already trashed, and
  replacement events are left alone.
- **A permanently deleted generated event came back** (#20). Generation
  skips a date only while an event with that date's hash exists, so deleting
  one, or WordPress emptying the trash after 30 days, let the next run
  recreate it. Its date is now added to the program's blackout dates, where
  staff can see it and remove it to undo, and the person who deleted it gets
  a one-time notice. The date is the one the event was generated for, so a
  moved event is not recreated on its original day. Only upcoming dates on
  days the program runs are added, never for an event the plugin trashed
  itself (#11, #18), and not for a date already blacked out site-wide.
- **The block editor could keep an old copy of its script after an update**
  (#25). WordPress versions a block script's URL from its `.asset.php`, ahead
  of `block.json`, and `editor.asset.php` held the literal `2.2.0` while
  `editor.js` changed. A browser or CDN with the old file cached kept serving
  it, without the "Show Program Details" toggle. The asset file now takes
  `SHELTER_EVENTS_VERSION`, and `bin/check-versions.sh` fails on any
  `.asset.php` that doesn't.
- In the Shelter Event List block's Card Grid layout, the date strip at the
  top of each card was wider than the card and ran past its right edge on
  themes that leave `box-sizing` at the browser default (#15).
- **Appointment, age restriction, capacity and contact email are shown**
  (#9). Staff could set them on a program, generation and sync copied them
  onto every event, and nothing displayed them. They now appear in the Shelter
  Event List block, behind a new "Show Program Details" toggle (`showDetails`,
  on by default), and after the description on the single event page, in both
  The Events Calendar's classic and block templates. `GET /programs`,
  `GET /upcoming` and the `list-programs` ability return them as
  `requires_appointment` (boolean), `age_restriction`, `capacity` and
  `contact_email`. Values are read through one class,
  `Shelter_Events_Details`. An empty value, a cleared one and a "no" all
  count as not set, and a contact address that is not a valid email is left
  out rather than linked.
- **The Facebook page URL is shown** (#24). Like #9's details, it was saved on
  every program and copied onto every event, and nothing read it. It is now
  one of the program details: a "Facebook page" link in the block and on the
  single event page, and `facebook_url` from `GET /programs`, `GET /upcoming`
  and the `list-programs` ability. A value that is not an http(s) address is
  left out rather than linked.
- **Dates and times follow the site's language and settings** (#23). Every
  date went through `DateTime::format()`, which always writes English names
  and ignores Settings → General. Event titles, the block's date badge and
  times, the Generate Events screen and the Programs list now go through
  `wp_date()`, in each event's own time zone, via one class,
  `Shelter_Events\Core\Dates`. Times use the site's time format, so a default
  site now shows "6:00 pm" where the block showed "6:00 PM". The title date
  format ("l, F j, Y") is translatable, so English titles are unchanged.
  Titles are stored, so they are built in the site's language even when the
  admin who saves uses another; existing titles change on the next sync, which
  saving a program runs.
- **Small fixes from the bug sweep** (#26):
  - Generation no longer creates an event that is already over: a program
    saved at 8 pm gets no event for 9 am that day. One still running is kept.
  - Generation looks ahead at most 52 weeks however it is started
    (`Event_Generator::MAX_WEEKS`, which the REST route now shares). Generate
    Now read the weeks with `absint()`, so -5 became 5; it is now one week.
  - The Generate Now result is kept per user, so another admin opening the
    page no longer sees it.
  - The overview flags an event on its program's own blackout dates, not only
    the site-wide ones, through a new `Program_CPT::get_blackout_dates()`.
  - Uninstall deletes the `shelter_program_cat_children` option WordPress
    caches for the program categories, and on multisite reaches every site,
    not only the first 100.
- **Program fields are now registered meta** (#3), so every write is
  sanitised, not only the program form's. Before, an array written to a
  program's blackout dates by anything else (an importer, WP-CLI, another
  plugin) made the next daily generation run die with a `TypeError`. Arrays
  are now joined into the one-date-per-line form, weekdays and yes/no flags
  are checked against their allowed values, and a value already stored in the
  wrong shape is corrected when it is read. The fields are also available
  through `/wp/v2/shelter_program`, but only with `context=edit`, which
  WordPress allows only to users who can edit the program. Anonymous readers
  of published programs still see none of them. Programs now declare
  `custom-fields` support, which the REST API needs before it includes meta.

## [2.2.0] - 2026-07-05

### Added

- Event replacement: a "Replace" action on shelter-generated events (TEC list
  row action and the Generate page) cancels the original and creates a draft
  replacement, pre-populated with the original's date, time, venue, and
  organizer, that opens in the block editor.
- Global blackout dates (Events → Generate Events) and per-program blackout
  dates (program metabox); dates in either list are skipped during generation,
  and pre-existing events on blackout dates are flagged in the admin UI.
- Variable-pricing flag on programs — displays "Varies" across all The Events
  Calendar cost surfaces via the `tribe_get_cost` filter.
- `POST /shelter-events/v1/replace` REST endpoint and `shelter-events/replace-event`
  ability (WP 6.9+).
- `uninstall.php` with preserve-by-default data retention: cron and transients
  are always cleaned up; programs, generated events, and options are removed
  only when the "Delete all data when this plugin is deleted" opt-in is
  enabled.
- WordPress.org packaging: `readme.txt`, `LICENSE`, `.distignore`, and a
  Plugin Check CI job.

### Changed

- Public identity renamed to `shelterkit-events` (plugin folder, main
  file, and text domain now match, as required by WordPress.org). Internal
  identifiers (`Shelter_Events` namespace, `shelter_events_*` prefixes, REST
  namespace, block name) are unchanged.
- The Events Calendar dependency is now declared via the `Requires Plugins`
  header, and activation-time seeding/cron scheduling is guarded on its
  presence.

### Fixed

- Block editor script rewritten without JSX so it actually executes in the
  editor (it previously shipped untranspiled), and registered with its script
  dependencies via an asset manifest.
- Seeded programs are imported with their organizer attached (the seed data
  referenced an organizer key that did not exist).
- Events with missing or malformed date meta are skipped instead of fataling
  in the admin Upcoming table and the event list block.
- Hardened input handling (`wp_unslash` + sanitization on all superglobal
  reads) and output escaping (`wp_die`, admin notices, Help-page link URLs);
  user-facing Abilities messages are now translatable.

## [2.1.0] - 2025-04-02

### Added

- Event sync on program save — all future events are updated automatically
  when a program changes; staff can opt in to updating past events per save.
- Website/Booking URL and Facebook URL fields on programs; the website URL is
  written to TEC's native Event Website field.
- In-dashboard staff guide at Events → Help, rendered from README.md.
- `shelter_events_event_synced` action hook.

### Fixed

- Duplicate venue/organizer creation on repeated generation (exact-title
  lookup now uses a direct query; `get_posts()` silently ignores title args).
- New venues/organizers are created published; existing drafts are promoted.

## [2.0.0] - 2025-03-19

### Changed

- Programs are now a custom post type (`shelter_program`) managed in the
  WordPress admin, replacing JSON config as the source of truth; bundled seed
  programs are imported once on activation.

### Added

- "Event Schedule Settings" metabox with day-of-week selectors, venue and
  organizer fields, pricing, capacity, and an active/paused toggle.
- Custom admin columns and the `shelter_events_program_imported` action hook.

## [1.0.0] - 2025-03-19

### Added

- Initial release: JSON config-driven programs, The Events Calendar ORM event
  generation, WP-Cron scheduling, REST API, server-rendered Gutenberg block,
  and WP 6.9 Abilities API support.
