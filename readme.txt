=== FormPulse ===
Contributors: christopherchoma
Tags: gravity forms, analytics, form abandonment, conversion, funnel
Requires at least: 6.8
Tested up to: 7.0
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.txt

Funnel analytics, field-level drop-off, and one-click abandonment recovery emails for Gravity Forms.

== Description ==

FormPulse turns Gravity Forms into a measurable, recoverable conversion channel. It records how visitors move through your forms — views, starts, field-level drop-off, and completions — and automatically emails a recovery link to visitors who begin a form but never submit.

**Analytics**

* Per-form funnel: views → starts → completions with conversion rates.
* Field-level drop-off: see exactly which field visitors abandon at.
* Daily rollups for fast dashboard reads, backed by a REST API.
* Date-range filtering per form under **Forms → Analytics**.

**Abandonment recovery**

* Detects in-progress sessions and auto-saves partial entries every 30 seconds.
* Sends exactly one recovery email per abandoned session (never spams).
* Recovery links repopulate the form so the visitor picks up where they left off.
* Recovered submissions are tracked and reported.

**Privacy first**

* IP addresses are hashed (SHA-256 + salt), never stored raw.
* Sensitive field types (password, credit card, file upload) are excluded from captured data.
* Configurable raw-event retention (default 90 days).

== Installation ==

1. Upload the `formpulse` folder to `/wp-content/plugins/`.
2. Ensure Gravity Forms is installed and active.
3. Activate FormPulse through the **Plugins** menu in WordPress.
4. Visit **Forms → Analytics** to view your data.

== Frequently Asked Questions ==

= Does this require Gravity Forms? =

Yes. FormPulse is an add-on for Gravity Forms 2.5+ and does nothing without it.

= Will it slow down my forms? =

No. Tracking uses a lightweight beacon script and analytics are pre-aggregated into daily rollup tables.

== Changelog ==

= 1.0.0 =
* Initial release: funnel analytics, field-level drop-off, and abandonment recovery.
