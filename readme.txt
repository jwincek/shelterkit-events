=== ShelterKit Events ===
Contributors: jeromewincek
Tags: events, recurring-events, animal-shelter, nonprofit, calendar
Requires at least: 6.9
Tested up to: 7.2
Stable tag: 2.4.0
Requires PHP: 8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Staff-friendly recurring events for The Events Calendar — define shelter programs once and individual events are generated automatically.

== Description ==

ShelterKit Events adds a staff-friendly recurring-event manager on top of the free [The Events Calendar](https://wordpress.org/plugins/the-events-calendar/) plugin. Recurring shelter programs — BINGO nights, spay/neuter clinics, adoption events — are managed as a custom post type from the WordPress admin, and the plugin automatically generates the individual calendar events on a daily WP-Cron schedule.

= Features =

* **Programs as a custom post type** — staff define a program's schedule (days of the week, times, timezone), venue, organizer, pricing, capacity, and contact info in a dedicated metabox. No calendar plumbing required.
* **Automatic event generation** — a daily cron job creates The Events Calendar events for each active program over a configurable lookahead window (8 weeks by default). Duplicate-safe: re-running generation never creates the same event twice.
* **Manual generation with dry run** — generate on demand from Events → Generate Events, previewing what would be created before committing.
* **Event sync** — updating a program automatically updates all of its future events (title, description, times, venue, organizer, cost, links, tags, categories), and moves events on days it no longer runs to the trash. Trashing a program takes its upcoming events off the calendar; restoring it brings them back. Past events are preserved unless you explicitly opt in per save.
* **Cancel and replace** — cancel a single event instance, or replace it with a one-off special event: the original is cancelled and a pre-populated draft replacement opens in the block editor.
* **Blackout dates** — global and per-program date lists on which no events are generated (holidays, closures).
* **Variable pricing** — display "Varies" instead of a fixed cost for programs with multiple price points.
* **Shelter Event List block** — a server-rendered Gutenberg block listing upcoming events, filterable by program, with three layouts and a Bingo style that shows each date as a bingo ball under a B-I-N-G-O header, plus a ready-made "Bingo night" pattern. Each event shows whether it needs an appointment, its age restriction, capacity and contact email, where the program sets them; the same details appear on the event's own page.
* **REST API** — public read endpoints for programs and upcoming events; authenticated endpoints for generate, cancel, and replace.
* **Abilities API** — on WordPress 6.9+, the generate/list/cancel/replace operations are registered as Abilities.

A program links to a venue and organizer from The Events Calendar, so their details are edited in one place and a change reaches every program and event that uses them.

= Disclaimer =

This plugin is an independent extension. It is not affiliated with, endorsed by, or sponsored by The Events Calendar or its developers. "The Events Calendar" is used only to identify the plugin this one extends, and remains the property of its respective owner.

= Requirements =

* The Events Calendar (free) — declared via the plugin dependency header, so WordPress will ask you to install and activate it first.
* PHP 8.1 or newer.
* WordPress 6.9 or newer.

== Installation ==

1. Install and activate **The Events Calendar** (free version).
2. Install **ShelterKit Events** through the WordPress plugins screen, or upload the plugin files to `/wp-content/plugins/shelterkit-events/`.
3. Activate the plugin. Nothing is created automatically — no programs, no events.
4. Go to **Events → All Programs** to add your first program, or to **Events → Generate Events** and use **Import sample programs** to start from a worked example you can edit or delete.
5. **Events → Generate Events** is also where you generate events on demand, set blackout dates, and configure options.

== Frequently Asked Questions ==

= Does this replace The Events Calendar? =

No — it requires it. The Events Calendar provides the calendar, event pages, and views; this plugin adds a recurring-program layer that generates and maintains those events for you.

= Doesn't The Events Calendar already support recurring events? =

Recurring events are a feature of the paid Events Calendar Pro. This plugin provides a recurrence workflow for the free version, designed around how shelter staff actually manage programs.

= What happens if I run generation twice? =

Nothing bad. Each generated event carries a deterministic fingerprint of its program and date, and generation skips any event that already exists.

= Does editing a program change events that already happened? =

No. Past events are historical records and are left untouched by default. A per-save checkbox lets you consciously opt in to updating past events too.

= What data is removed when I delete the plugin? =

By default your programs, generated events, and settings are all preserved. If you want a full cleanup, enable "Delete all data when this plugin is deleted" under Events → Generate Events → Uninstall Options before deleting the plugin.

== Screenshots ==

1. Programs are a custom post type. The Event Schedule Settings panel holds the recurring days, start and end times, time zone, per-program blackout dates, the venue and organizer (chosen from The Events Calendar's own), pricing, program details and links.
2. Events → Generate Events lists every active program at a glance, with its days, times, cost and venue.
3. Generate events on demand for one program or all of them, with a dry run that previews what would be created before anything is committed. The next automatic run is shown above.
4. Upcoming generated events with their status and Replace, Cancel and Edit actions. Cancel calls off one date, with an optional reason that visitors see. Replace cancels the original and opens a pre-filled draft; once published, the replacement takes the original's place.
5. Global blackout dates skip generation on holidays and closures; individual programs can add their own on top.
6. The Shelter Event List block lists upcoming events, filtered by program, in list, card or compact layout and in your theme's colors, with each program's details and the reason for any cancellation.
7. The in-dashboard staff guide at Events → Help documents the whole workflow for non-technical staff.
8. Each event's page shows its program's details, such as an age restriction, contact email and Facebook page, above The Events Calendar's own date, venue and organizer.
9. The Bingo style, placed with the "Bingo night" pattern: a B-I-N-G-O header, and each date as a bingo ball with its call.

== Changelog ==

= 2.4.0 =
* Added: a Cancel action for one event, on the events list and on Events → Generate Events. It asks first, with an optional reason that visitors see, and the next generation run leaves the cancelled date alone. A cancelled event keeps an Edit link, where its Event Status box can undo the cancellation.
* Added: a Bingo style for the Shelter Event List block, with a B-I-N-G-O header and each date shown as a bingo ball with its call (the 22nd is I 22), and a "Bingo night" pattern that uses it.
* Changed: the Shelter Event List block follows your theme's colors. Its text is easier to read on every theme, its cards no longer stay white on a dark style, and a cancelled event is marked with a red edge, a faint red tint and a darker badge instead of being faded. Day names and hovered titles are the theme's text color, so they also read in a section colored like your Brand color.
* Changed: the block editor shows the Shelter Event List as the page will, instead of a placeholder.
* Fixed: changing a program's venue or organizer details never reached its events, a second program's different details for the same venue were dropped, and renaming a venue created a duplicate. A program's venue and organizer are now chosen from The Events Calendar's own, or added from the program screen, so a change or a rename there reaches every program and event that uses it. Existing programs are linked to the venue and organizer they name on the first page load after updating.
* Fixed: the Shelter Event List block ignored its alignment, spacing and Additional CSS class settings.
* Fixed: in a Stack group, the Card Grid layout's rows were stretched apart and left empty space below the list.
* Fixed: a cancellation reason lost its backslashes when saved.
* Fixed: after saving a program in the block editor, its notices, such as how many existing events were updated, never appeared.
* Fixed: a deprecation notice on PHP 8.6.
* Fixed: 16 PHP files that only declare a class didn't refuse to run when requested directly, as WordPress.org's review asks of every file. They do now.
* Developers: `Event_Generator::resolve_venue_public()` and `resolve_organizer_public()` are deprecated in favour of `Linked_Records::resolve()`.

= 2.3.1 =
* Changed: program categories no longer have public pages. Their /shelter-program/ archives repeated The Events Calendar's category pages and were offered to search engines. Program categories stay in the admin and the editor, and the old addresses stop working after you update.
* Changed: a fresh install no longer gets five program categories. Importing the sample programs creates the two they use. Existing categories are kept.
* Fixed: a deleted default program category, or one renamed in both name and slug, came back on the next page load.

= 2.3.0 =
* Renamed to ShelterKit Events, alongside ShelterKit Pets and ShelterKit Donations. Existing programs, events, settings and placed blocks are unaffected — no stored data changes name.
* Changed: activation no longer creates any content. The bundled sample programs are imported only when you ask for them, from Events → Generate Events.
* Changed: the bundled sample programs are now generic examples rather than one specific shelter's real venues and contact details.
* Changed: cancelling an event now sets The Events Calendar's own "Canceled" status and reason, so search engines, the event page, calendar views and subscribed calendars all show it as cancelled, and the Shelter Event List block shows the reason. Titles no longer get "[CANCELLED]" in front, and cancelling twice changes nothing. Events cancelled by an earlier version are converted when you update.
* Changed: trashing a program moves its upcoming events to the trash with it, and restoring the program restores them as they were. Deleting a program permanently also trashes them.
* Added: build, packaging and version-consistency tooling for WordPress.org releases, and a test suite run on every change.
* Added: a translation template (.pot) for translators.
* Fixed: importing the samples a second time could add a duplicate of a sample you had saved as a draft.
* Fixed: a program created with the same name as a trashed one got no events, and editing it did not update the events shown for it.
* Fixed: a program's "Requires appointment", age restriction, capacity and contact email were saved but never shown. They now appear in the Shelter Event List block (Display Options → Show Program Details), on each event's page, and in the REST API and list-programs ability.
* Fixed: a program's Facebook Page URL was saved but never shown. It now appears with the other program details, as a "Facebook page" link.
* Fixed: dates and times were always in English and ignored Settings → General. Event titles, the Shelter Event List block and the admin screens now use the site's language and its date and time formats. Existing event titles change the next time their program is saved.
* Fixed: generation created an event for earlier the same day when a program was saved after it had ended, and Generate Now accepted any number of weeks (now 1 to 52).
* Fixed: on Generate Events, one admin's last results were shown to other admins, and events on a program's own blackout dates weren't flagged.
* Fixed: uninstalling left a program-category setting behind, and on a network of more than 100 sites missed the rest.
* Fixed: events created by the daily generation run had no tags, and no event was given an Events Calendar category. Each program category now becomes an Events Calendar category of the same name, created if needed. Save a program to add them to its existing future events.
* Fixed: a program in a different time zone from the site got event times that The Events Calendar ignored, so its events could drop off upcoming lists early. A program that runs past midnight now ends each event the next day, and the Replace link no longer disappears hours before an event. New programs use the site's time zone by default.
* Fixed: replacing an event made its date disappear from event lists while the replacement was still a draft, and lists filtered to one program never showed the replacement. The original now stays listed, marked cancelled, until the replacement is published, and the replacement's edit screen says what it replaces.
* Fixed: changing a program's days left its events on the old days, so the program appeared on both. Upcoming events on days it no longer runs are now moved to the trash, and restored if the day is added back.
* Fixed: clearing a program's venue, organizer, tags or category left the old ones on its events.
* Fixed: a generated event you deleted permanently came back on the next generation run. Its date is now added to the program's blackout dates, with a notice, so it stays gone until you remove the date.
* Fixed: after updating, the block editor could keep using an older copy of the Shelter Event List block's editor script, without the Show Program Details option.
* Fixed: in the Shelter Event List block's Card Grid layout, the date at the top of each card no longer runs past the card's edge.
* Fixed: blackout dates saved for a program by anything other than the program screen (an importer, WP-CLI, another plugin) could stop event generation. Program fields are now checked on every save, and are available in the REST API to users who can edit programs.


= 2.2.0 =
* New: Replace action on generated events — cancels the original and opens a pre-populated draft replacement in the block editor.
* New: Global and per-program blackout dates skipped during generation, with admin flagging of pre-existing events on blackout days.
* New: Variable-pricing flag displays "Varies" across all cost surfaces.
* New: `POST /shelter-events/v1/replace` REST endpoint and `shelter-events/replace-event` ability.
* New: Uninstall support with preserve-by-default data retention and an opt-in full cleanup.
* Fixed: block editor script now loads correctly in the editor.
* Fixed: seeded programs are imported with their organizer attached.
* Fixed: events with missing or malformed date meta no longer break the admin table or the event list block.
* Security: hardened input unslashing/sanitization and output escaping throughout.

= 2.1.0 =
* New: event sync — future events are updated automatically when their program changes; optional per-save inclusion of past events.
* New: Website/Booking URL and Facebook URL fields on programs.
* New: in-dashboard staff guide at Events → Help.
* Fixed: duplicate venue/organizer creation on repeated generation.

= 2.0.0 =
* Programs are now a custom post type with a full schedule-settings metabox, replacing JSON config editing.
* One-time import of bundled seed programs on activation.

= 1.0.0 =
* Initial release: config-driven programs, daily event generation, REST API, Gutenberg block.

== Upgrade Notice ==

= 2.4.0 =
Venues and organizers are now chosen from The Events Calendar's own, so edits reach your events; existing programs are linked on the first page load. Adds a Cancel action for one event and a Bingo style for the event list.

= 2.3.1 =
Program categories no longer have public /shelter-program/ pages, and a deleted default category no longer comes back. Your programs, events and categories are unchanged.

= 2.3.0 =
Now called ShelterKit Events; your programs, events, settings and blocks carry over. Activation no longer creates sample programs — import them from Events → Generate Events. Save each program once to give its upcoming events their tags and categories.

= 2.2.0 =
First release prepared for the WordPress.org plugin directory. Adds event replacement, blackout dates, variable pricing, and uninstall cleanup options.
