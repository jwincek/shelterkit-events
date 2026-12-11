# Security policy

## Reporting a vulnerability

Please report security problems privately, through GitHub:
**[Report a vulnerability](https://github.com/jwincek/shelterkit-events/security/advisories/new)**
(the Security tab of this repository). Please do not open a public issue, pull
request or forum post for anything that could put a site at risk before it is
fixed.

A useful report says:

- the plugin version, and the WordPress, The Events Calendar and PHP versions;
- what an attacker can do, and what they need first (logged out, a subscriber
  account, an editor);
- steps to reproduce it, ideally on a fresh install with only this plugin and
  The Events Calendar active.

Reports are handled by the maintainer. You will be credited in the advisory
and the changelog unless you would rather not be. If you hear nothing after a
reasonable time, the WordPress.org Plugins Team can be reached at
plugins@wordpress.org for plugins listed there.

## Supported versions

Only the latest release receives security fixes. Updating is the fix.

## What is public by design

Some things are readable by anyone on purpose, and are not vulnerabilities in
themselves:

- **Published events**, the ones this plugin generates included, on the
  calendar, on their own pages and through `GET /wp-json/shelter-events/v1/upcoming`,
  including whether an event is cancelled and the reason staff gave.
- **The schedule of every active, published program** through
  `GET /wp-json/shelter-events/v1/programs`: its slug, title, description,
  days, times, cost and category, and the details visitors need before they
  come: whether it requires an appointment, its age restriction, its capacity,
  its contact email and its Facebook page. A shelter publishes a program in
  order to advertise it, and these five also appear on every event the
  program generates. The
  `shelter-events/list-programs` ability returns the same fields to any
  logged-in user.

What should **not** be reachable, and is worth reporting if you find a way to
it:

- anything about a draft, pending, private or inactive program, and any program
  field the list above leaves out;
- any write action without the matching capability and nonce: generating
  events (`manage_options`), cancelling or replacing an event
  (`edit_others_posts`), saving a program, importing the sample programs, or
  changing the blackout dates and other settings.

## Out of scope

- Problems in The Events Calendar itself: please report those to its
  developers.
- WordPress core and other plugins: report those to their own projects. For
  WordPress core, that is the
  [WordPress HackerOne program](https://hackerone.com/wordpress).
