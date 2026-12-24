# ShelterKit Events

A WordPress plugin that adds a staff-friendly recurring-programme layer on top of [The Events Calendar](https://wordpress.org/plugins/the-events-calendar/) — BINGO nights, spay/neuter clinics, adoption events, and more. Programs are a custom post type that shelter staff manage from the WordPress admin; the plugin automatically generates the individual calendar events on a daily cron schedule.

This plugin is an independent extension. It is not affiliated with, endorsed by, or sponsored by The Events Calendar or its developers; the name is used only to identify the plugin this one extends.

## Requirements

- WordPress 6.9+
- PHP 8.1+
- [The Events Calendar](https://wordpress.org/plugins/the-events-calendar/) (free version)

## Installation

1. Download or clone into `wp-content/plugins/shelterkit-events/`.
2. Activate **The Events Calendar** first, then activate **ShelterKit Events**.
3. Activation creates nothing — no programs, no program categories and no events. Go to **Events → All Programs** to add your first program.
4. If you would rather start from a worked example, **Events → Generate Events** offers **Import sample programs**, which creates two illustrative programs, and the two program categories they use (Fundraiser and Clinic), for you to edit or delete.
5. **Events → Generate Events** is also where you generate events on demand, set blackout dates, and configure options.

---

## Staff Guide

This section is written for non-technical shelter staff who manage the event calendar day-to-day.

### Creating a New Program

1. In the WordPress admin, go to **Events → All Programs → Add New Program**.
2. Enter a name (e.g. "Puppy Yoga") and a description in the main editor. The description will appear on each generated calendar event.
3. Scroll down to the **Event Schedule Settings** panel and fill in the sections:

**Schedule**
- Click the day-of-week pills to select which days this program runs (e.g. click **Tuesday** and **Saturday** for BINGO).
- Set the start and end times.
- Choose the timezone. New programs use the site's time zone (Settings → General) unless you pick another.

**Venue**
- Choose a venue from The Events Calendar's list, or **Add a new venue…** and enter its name, street address, city, state, and ZIP. If a venue with that exact name already exists, the program uses it instead, and the screen tells you so.
- A venue's address is kept on the venue itself, under **Events → Venues**; the program links to it with **Edit this venue**. Changing the address or renaming the venue there changes it for every program and event that uses it.

**Organizer**
- The same as the venue: choose an organizer, or **Add a new organizer…** with a name, phone, email, and website. Its details are kept on the organizer, under **Events → Organizers**.

**Event Links**
- **Website / Booking URL** — This is written to each generated event's "Event Website" field in The Events Calendar. Visitors see it as a link on the event detail page. Use it for booking pages like SuperSaaS, Eventbrite, or a registration form.
- **Facebook Page URL** — Shown to visitors as a "Facebook page" link with the program's other details, on each event's page and in the event list block. Use it for the program's Facebook group or event page.

**Pricing & Logistics**
- Set the cost (enter 0 for free events), capacity, age restriction, contact email, and whether appointments are required. These, and the Facebook Page URL, are shown to visitors with each event (the event list block's **Show Program Details** option, and each event's own page).
- Check **Variable pricing** if the program has multiple price points (e.g. admission + per-card fees). This displays "Varies" instead of a fixed amount on the calendar.

**Event Display**
- Enter comma-separated tags (e.g. `bingo, fundraiser, community`) that will be applied to each generated event.
- Check **Featured** to mark generated events as featured in The Events Calendar.

**Active Toggle**
- The green/amber banner at the top controls whether the daily cron generates events for this program. Uncheck **Active** to pause a program without deleting it.

4. Click **Publish** (or **Update** if editing).

### Generating Events

Events are generated automatically once per day by WP-Cron, covering the next 8 weeks by default. An occurrence that is already over is skipped, so a program saved in the evening gets no event for that morning. To generate events immediately:

1. Go to **Events → Generate Events**.
2. Select a specific program or leave it on "All Active Programs."
3. Set how many weeks ahead to generate, from 1 to 52.
4. Optionally check **Dry run** to preview without creating events.
5. Click **Generate Now**.

Events that already exist (based on program + date) are skipped automatically — you can run generation as many times as you like without creating duplicates.

### Updating a Program

When you update a program and click **Update**, all **future** events linked to that program are automatically updated to reflect the changes. This includes the event title, description, times, venue, organizer, cost, website URL, tags, and all other fields. Choosing a different venue or organizer moves the events to it; a venue's or organizer's own details are changed on the venue or organizer, and reach the events straight away.

Clearing a field clears it on the events too: a program with no venue, organizer, tags or category leaves its events with none.

If a program's venue or organizer is moved to the trash, The Events Calendar takes it off the events, new events get none, and the program screen says so. Restore it and update the program to put it back.

**Changing the days** moves the upcoming events on days the program no longer runs to the trash. An event you moved to another day yourself, and one you replaced with a special event, stays where it is. If you later add the day back, those events are restored from the trash and updated, rather than generated again.

**Past events** are left untouched by default (they're historical records). If you need to update past events too — for example, to correct a contact email — check the **"Also update past events when saving changes"** checkbox in the status banner before saving. This checkbox resets each time, so you have to consciously opt in each time you want past events modified. Past events are never moved to the trash.

After saving, a green notice will tell you how many events were updated, moved to the trash or restored (e.g. "12 existing events were updated to match this program.").

### Trashing or Deleting a Program

Moving a program to the trash moves its upcoming events to the trash with it, so they come off the calendar. Restoring the program restores those events, each to the status it had: a draft stays a draft, a cancelled event stays cancelled. WordPress restores the program itself as a draft; publish it again to resume generation and updates. Events you had trashed yourself stay in the trash.

Deleting a program permanently, without trashing it first, also moves its upcoming events to the trash. Past events are left alone in every case, and so is a replacement special event, which is not tied to the program.

### Cancelling a Single Event

If one date of a program needs to be called off (e.g. BINGO is cancelled for one Tuesday due to weather):

1. **From the Events list:** Find the event in **Events → Events**. Hover over it and click **Cancel** in the row actions.
2. **From the Generate page:** Go to **Events → Generate Events**, find the event in the **Upcoming Generated Events** table, and click **Cancel**.

Either way, a confirmation appears at the top of the screen. Type a reason if visitors should see one (e.g. "Cancelled due to snow") and click **Cancel event**; **Keep event** leaves the event as it was. Cancel is offered on events the plugin generated that haven't started and aren't already cancelled or replaced, to users who can edit others' posts (Editors and Administrators). To undo a cancellation, open the event (a cancelled event keeps its **Edit** link on the Generate page) and set its **Event Status** back to Scheduled. The same cancellation is available programmatically, via the `shelter-events/cancel-event` ability or `POST /shelter-events/v1/cancel`.

However it is triggered, cancelling sets The Events Calendar's own event status to "Canceled", with the reason if one was given: the same fields as TEC's **Event Status** box on the event's edit screen, so staff can also cancel or un-cancel an event there. TEC shows the status and reason on the event page and in its calendar views, and tells search engines the event is cancelled; the plugin marks it `STATUS:CANCELLED` in TEC's iCal feed. The event list block shows a Cancelled badge and the reason. The title is left as it is, and cancelling an event twice changes nothing. Cancelling one event does not affect the program or any other instance of it. The next generation run leaves a cancelled date alone: the cancelled event keeps the date's place, so it isn't generated again.

### Replacing an Event with a Special Event

When a regular program event needs to be swapped for a one-off (e.g. regular Saturday BINGO is replaced by Novelty BINGO):

1. **From the Events list:** Find the event in **Events → Events**. Hover over it and click the **Replace** link in the row actions.
2. **From the Generate page:** Go to **Events → Generate Events**, find the event in the **Upcoming Generated Events** table, and click **Replace**.

Either way, the plugin will:
- Cancel the original event, with the reason "Replaced by a special event."
- Create a new **draft** replacement event pre-populated with the original's date, time, venue, and organizer.
- Open the replacement in **The Events Calendar's block editor**, where you can customize the title, description, images, pricing, tickets, and anything else.

Once you're happy with the replacement, click **Publish**. The replacement appears on the calendar in the same time slot. In the event list block and `GET /upcoming` it takes the original's place; until it is published they show the original, marked cancelled. The Events Calendar's own views show the cancelled original alongside the replacement.

The **Upcoming Generated Events** table on the Generate page shows the status of each event: Active, Cancelled, Replaced (with a link to edit the replacement), or Blackout.

### Variable Pricing

For programs with multiple price points (e.g. BINGO with admission + per-card fees, or spay/neuter with different packages):

1. Edit the program and check the **Variable pricing** checkbox in the Pricing & Logistics section.
2. The cost field is kept at 0 — The Events Calendar will display **"Varies"** instead of "Free" on the single event page, calendar views, and the event list block.

This is a display-level flag. When you're ready to add structured pricing (e.g. with Event Tickets), the variable pricing flag can be retired in favor of real ticket types.

### Blackout Dates

Blackout dates prevent events from being generated on specific days (holidays, closures, etc.).

**Global blackout dates** (all programs):

1. Go to **Events → Generate Events** and scroll to the **Global Blackout Dates** section.
2. Enter dates in `YYYY-MM-DD` format, one per line (e.g. `2026-12-25`).
3. Click **Save Blackout Dates**.

**Per-program blackout dates:**

1. Edit the program and scroll to the **Blackout dates** textarea in the Schedule section.
2. Enter dates the same way — one per line, `YYYY-MM-DD` format.
3. Click **Update**.

Per-program dates are checked *in addition to* global dates. Both lists are merged during generation.

**Deleting an event permanently adds its date here.** Generation would otherwise recreate a deleted event on its next run, so when a generated event is deleted permanently — by you, or by WordPress emptying the trash after 30 days — its date is added to the program's blackout dates, and a notice says so. Remove the date from the program to get the event back on the next run. Only upcoming dates on days the program runs are added, and events the plugin moved to the trash itself (when a program was trashed or stopped running on a day) add nothing. To take one date off the calendar while keeping a record of it, cancel or trash the event instead.

**Important:** Blackout dates only prevent future generation. If events were already generated before a blackout date was added, they will remain on the calendar. You can cancel or replace them manually. The Upcoming Generated Events table flags these with a purple **Blackout** badge so you can spot them easily.

### Pausing a Program

To temporarily stop generating events for a program (e.g. during a seasonal break):

1. Go to **Events → All Programs** and edit the program.
2. Uncheck the **Active** checkbox in the status banner.
3. Click **Update**.

No new events will be generated until you re-check Active. Existing future events remain on the calendar; to take them off as well, trash the program instead (see above).

### Showing Events on a Page

1. Edit the page and add the **Shelter Event List** block.
2. In the block settings, choose the **Program** to show, or leave it on all programs, then how many events and which layout: list, card grid or compact.
3. If the list sits under a section heading, set **Event title heading level** one level below it: H3 under an H2, for example. It starts at H2, one level below the page's title.
4. The editor shows the list as visitors will see it.

For bingo nights, choose the **Bingo** style in the block's Styles panel. A B-I-N-G-O header goes over the list, and each date becomes a bingo ball with its call: the 22nd is **I 22**. It looks best in the card grid layout. You can also insert the ready-made **Bingo night** pattern, under Patterns → ShelterKit Events, and choose your bingo program in its list's settings.

### Getting Help

Go to **Events → Help** to view this guide directly in the WordPress dashboard.

---

## Developer Guide

### Architecture

```
config/              → Seed data (programs, venues, organizers) + generation settings
includes/core/       → Config loader, Program CPT, Taxonomy registry, Event generator,
                       Event syncer, Program importer
includes/abilities/  → WP 6.9 Abilities API callbacks
includes/            → Admin page, Help page, Blocks, REST routes
blocks/              → Server-rendered Gutenberg block
templates/           → Block theme templates
assets/              → Editor JS, front-end CSS, admin CSS, metabox CSS
.github/workflows/   → CI linting
```

Business logic lives in **abilities**, the **Event Generator**, and the **Event Syncer** — thin, testable operations. The admin UI, REST endpoints, and blocks are thin consumers that delegate to these. The `Program_CPT` class provides `get_active_programs()` which returns a normalized array that the generator, syncer, abilities, REST, and admin page all consume.

### How Event Generation Works

The generator queries all published, active `shelter_program` posts via `Program_CPT::get_active_programs()`, walks each program's recurrence days over the lookahead period, and calls `tribe_events()->set_args()->create()` for each date. Duplicate prevention uses a deterministic SHA-256 hash of the program's post ID and the date, stored as `_shelter_generated_hash` post meta. It is keyed to the post ID, not the slug, because a slug passes to a new program when the old one is trashed. Dates that appear in either the global blackout list (`shelter_events_blackout_dates` option) or the program's own `blackout_dates` field are skipped silently.

Each generated event receives:
- A title like "BINGO Night — Tuesday, April 15, 2025"
- TEC event meta: start/end times, timezone, cost, currency, Event Website URL (`_EventURL`)
- The program's linked TEC Venue and Organizer (`_shelter_prog_venue_id`, `_shelter_prog_organizer_id`), published if they were drafts
- Custom meta: `_shelter_program_post_id` (the program the event belongs to), `_shelter_program_slug` (for display; the syncer keeps it current), `_shelter_facebook_url`, capacity, contact info
- Taxonomy term from `shelter_program_cat`
- Tags and featured status

### How Event Sync Works

`Event_Syncer` hooks into `save_post_shelter_program` at priority 20 (after `save_meta` at priority 10). It queries all TEC events with a matching `_shelter_program_post_id`, then updates each event's title, description, times, venue, organizer, cost, URLs, tags, featured status, and custom meta. Future events are always updated; past events are updated only if the `shelter_sync_include_past` checkbox was checked. Events that have been replaced (i.e. have `_shelter_replaced_by` meta) are skipped — they are frozen in their cancelled state and the replacement event is managed independently.

Around the sync, `Event_Trash` handles day changes: before it, future events the plugin trashed for being off schedule (`_shelter_trashed_by` = `schedule`) are restored if their day is back; after it, future events still on their generated date whose weekday the program no longer runs are trashed. It also hooks `trashed_post`, `untrashed_post` and `before_delete_post` for programs, marking the events it trashes with `_shelter_trashed_by` = `program` and restoring them with their previous status (`wp_untrash_post_set_previous_status`).

Programs link their venue and organizer by post ID (`Linked_Records`, since 2.4.0). Saving a program copies the linked record's name and details into its `venue_*` and `organizer_*` fields, which the Generate page shows and an earlier version of the plugin would still read. A program with a name but no ID, saved before 2.4.0 or written by another plugin, is linked on its next generation or save: the record with that exact title (matched with a `$wpdb` query, as `get_posts()` cannot match a title), or a new published one from its details. On the first load after upgrading, `Linked_Records::maybe_migrate()` links every saved program to an existing record of that name, making none and publishing none. A linked record that is missing or trashed is not made again.

### Seed Data and Migration

`config/events.json` carries two illustrative programs which `Program_Importer` can turn into CPT posts. **This never runs on activation** — a plugin should not create content the user did not ask for. It runs only when an administrator presses **Import sample programs** on the Generate Events screen.

The import is idempotent: a program whose slug already exists in any queryable status is skipped, so pressing the button twice creates nothing the second time. Each sample's program category is defined under `categories` in the same file. The import reuses a category with the same slug or name, and creates it otherwise; nothing else creates program categories. The option flag `shelter_events_programs_imported` records that an import has happened (installs upgraded from 2.2.0 and earlier have it set from the old activation-time import) but no longer gates it.

Once programs exist the CPT is the live source of truth. The generation settings (lookahead weeks, dedup meta key) still come from JSON since they're infrastructure config.

### REST API

| Endpoint | Method | Auth | Description |
|---|---|---|---|
| `/shelter-events/v1/programs` | GET | Public | List all active programs (from CPT) |
| `/shelter-events/v1/upcoming?program=bingo` | GET | Public | Upcoming events, optionally filtered by program slug |
| `/shelter-events/v1/generate` | POST | Admin | Trigger event generation |
| `/shelter-events/v1/cancel` | POST | Editor | Cancel a specific event instance |
| `/shelter-events/v1/replace` | POST | Editor | Cancel an event and create a draft replacement |

### Gutenberg Block

The **Shelter Event List** block (`shelter-events/event-list`) can be placed on any page or post:
- Filter by program (populated from CPT via REST API)
- Three layouts: list, card grid, compact
- Two styles: Default and Bingo, which adds a B-I-N-G-O header and shows each date as a bingo ball with its call. The header and calls are printed hidden in every list, since the editor's preview doesn't pass the block's style to the server, and the style shows them. They are `aria-hidden`, so screen readers hear the date as usual.
- Toggle cost and venue display
- Heading level for the event titles, H2 to H6 (H2 by default)
- Alignment, spacing and extra CSS classes from the block settings
- A **Bingo night** pattern, in the ShelterKit Events pattern category
- Server-side rendering (no JS on the front end); the editor previews the same markup

### Local Development

```bash
npm install
composer install
npm start          # Starts wp-env with TEC pre-installed
npm run stop
```

### Linting

```bash
composer lint       # PHPCS
composer lint:fix   # PHPCBF auto-fix
npm run lint:js     # JS lint
npm run lint:css    # CSS lint
```

### Hooks & Filters

| Hook | Type | Description |
|---|---|---|
| `shelter_events_event_created` | Action | Fires after each event instance is generated. Receives `$event_id`, `$slug`, `$program`, `$date`. |
| `shelter_events_event_synced` | Action | Fires after an existing event is synced with updated program data. Receives `$event_id`, `$program_post_id`, `$program`. |
| `shelter_events_program_imported` | Action | Fires after a sample program is imported from `config/events.json`. Receives `$post_id`, `$slug`, `$program`. |

### Changelog

#### 2.2.0
- **Event replacement** — "Replace" action on shelter-generated events (TEC list row action + Generate page). Cancels the original and creates a draft replacement that opens in TEC's block editor for full creative control. Cancelled-and-replaced events are hidden from front-end displays.
- **Variable pricing** — "Variable pricing" checkbox on programs. Displays "Varies" across all TEC cost surfaces (single event, calendar views, event list block, REST API) via the `tribe_get_cost` filter.
- **Blackout dates** — Global blackout dates (Events → Generate Events) and per-program blackout dates (program metabox). Dates in either list are skipped during event generation. Pre-existing events on blackout dates are flagged in the admin UI.
- **REST endpoint** — `POST /shelter-events/v1/replace` to cancel + create replacement programmatically.
- **Abilities API** — `shelter-events/replace-event` ability registered for WP 6.9+.
- **Uninstall options** — deleting the plugin preserves all data by default; an opt-in setting on the Generate page enables full cleanup instead.
- **WordPress.org release prep** — public identity renamed to `shelterkit-events`, added `readme.txt`/`LICENSE`/`.distignore`, security and escaping hardening throughout, and the block editor script rewritten to run without a build step.

#### 2.1.0
- **Event sync on program save** — all future events are auto-updated when a program changes. Staff can opt in to updating past events per-save.
- **Event Links** — programs now have Website/Booking URL and Facebook URL fields. The website URL is written to TEC's native `_EventURL` (Event Website) field on each generated event.
- **Help page** — `Events → Help` renders the README as a staff guide directly in the dashboard.
- **Venue/Organizer dedup fix** — resolved duplicate creation caused by `get_posts()` not supporting title queries; now uses `$wpdb` exact title match.
- **Venue/Organizer publish status** — new entries are created as `publish`; existing drafts are auto-promoted.
- Added `shelter_events_event_synced` action hook.

#### 2.0.0
- **Programs are now a custom post type** (`shelter_program`) managed in the WordPress admin.
- Added dedicated "Event Schedule Settings" metabox with day-of-week chip selectors, venue/organizer fields, pricing, and active/paused toggle.
- Added `Program_Importer` for one-time JSON → CPT migration on activation.
- Added custom admin columns (days, time, cost, active status).
- Renamed taxonomy to `shelter_program_cat`.
- Added `shelter_events_program_imported` action hook.

#### 1.0.0
- Initial release with JSON config-driven programs, TEC ORM event generation, WP-Cron scheduling, REST API, Gutenberg block, and WP 6.9 Abilities API support.

## License

GPL-2.0-or-later.
