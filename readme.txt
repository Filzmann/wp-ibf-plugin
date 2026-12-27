=== IBF-Anmeldung ===
Contributors: ambulante-dienste-ev
Tags: training, registration, waitlist, internal, events
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage internal company training courses with public registration, a waitlist and a selection mode — no external services, no Composer.

== Description ==

IBF-Anmeldung manages internal training courses (custom post type `ibf_fortbildung`) with freely configurable registration fields, date/time, location, target audience, registration deadline and capacity.

Participants register without a login via the shortcode `[ibf_anmeldung]` or the Gutenberg block `flz-ibf/anmeldung`; on the single training view the form appears automatically once the course is visible. No seat limit is enforced while registering; the form closes automatically at the registration deadline. Duplicate registrations with the same email address are prevented per course, a confirmation email is sent automatically, and unregistration happens via a token-secured link.

The administration (capability `ibf_verwaltung`) sees a sortable and filterable table of all registrations per course with bulk actions, a capacity display and CSV export. Each registration can carry an internal note with tags (e.g. "attended multiple times"); when the field is focused, the tags are available as badges, and the table can be filtered and sorted by note tags. After the registration deadline (selection mode), registrations can be confirmed until capacity is reached; further confirmations are rejected and the remaining registrations are put on the waitlist. When a confirmed person unregisters, the oldest waitlist registration is suggested and notified.

All data stays on your own server; emails are sent via WordPress' own mail function with a configurable sender.

== Installation ==

1. Install and activate the plugin (creates the role `ibf_verwalter` with the capability `ibf_verwaltung`).
2. Create training courses under "Training courses" and configure the registration fields.
3. Insert the shortcode `[ibf_anmeldung]` or the block `flz-ibf/anmeldung` on a page.
4. Configure the email sender under "IBF Settings".

== Screenshots ==

1. Training courses in the back office (screenshot-1.png)
2. Registrations in the back office (screenshot-2.png)
3. Settings (screenshot-3.png)
4. Public registration form (screenshot-4.png)
