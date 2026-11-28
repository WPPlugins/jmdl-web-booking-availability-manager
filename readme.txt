=== JMDL Web Booking & Availability Manager ===
Contributors: jmarck
Tags: booking, availability, scheduling, reservations, appointments
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage booking availability, schedules, pricing, add-ons, customers, payments, and notifications directly in WordPress.

== Description ==

JMDL Web Booking & Availability Manager (WBAM) is a standalone booking and scheduling plugin for WordPress.

It provides a complete Core workflow for creating bookable venues and items, defining availability, accepting frontend bookings, managing customers, applying simple price discounts, tracking booking statuses, and sending transactional email notifications.

Core is intentionally designed around straightforward booking rules and one clear source of truth for availability.

= Catalog =

* Venues / Courts.
* Bookable Items assigned to a Venue / Court.
* Shared Resources for conflict control between Bookable Items that use the same physical space.
* Services & Add-ons with per-Bookable-Item available quantities and pricing.
* Weekly availability on Venues / Courts with optional Bookable Item overrides.
* Per-hour booking prices, duration limits, booking windows, buffers, and time-increment rules.

= Frontend Booking =

* Shortcode-based booking form.
* Date -> Duration -> Time booking flow.
* Calendar availability with booking and blocked-time indicators.
* Automatic pruning of durations and time slots that no longer fit.
* First-submit-wins conflict validation before a booking is created.
* Services & Add-ons with available quantity display.
* Live estimated price after a valid time is selected.
* Customer details, address, contact information, notes, and required agreements.
* Default booking confirmation screen or optional redirect to a custom thank-you URL.

= Availability and Pricing Rules =

* Simple Availability Rules for one date/time range and one Bookable Item.
* All-day or selected-hour availability/unavailability.
* Blocked Dates for whole-day or partial-day closures, available from the Rules screen.
* Frontend calendar reason display for unavailable periods such as maintenance.
* Simple Price Discounts by percentage or fixed amount.
* Effective date range, day, all-hours or selected-hours matching.
* One Venue / Court and one Bookable Item assignment per Core rule.
* Optional compact discount badge on matching frontend calendar dates.

= Booking Management =

* All Bookings and Upcoming views.
* Booking status filters, Venue / Court filter, Bookable Item filter, booking-date filter, created-date filter, and search.
* Booking reference numbers.
* Admin create, view, edit, status change, payment recording, and cancellation.
* Pending Payment, Paid, Completed, and Cancelled workflows.
* Optional partial-payment workflow.
* Optional automatic Pending Payment cancellation and Paid booking completion.
* Calendar view with booking status information.
* Customer registry with booking history/counts.

= Dashboard =

* Total bookings.
* Upcoming bookings.
* Current-month booking value.
* Customer count.
* Latest bookings.
* Top customers by booking count.
* Optional browser notifications for new bookings.

= Email and SMTP =

* Customer and administrator booking emails.
* Templates for new booking, partial payment, paid, cancelled, completed, and revised-booking events where applicable.
* Customizable subjects, headings, messages, logo, footer, generated sections, and recipients.
* Optional paid receipt attachment.
* Built-in SMTP configuration and test email.

= Shortcodes =

Use the general booking form:

`[wbam_booking_form]`

Preselect a Bookable Item by slug:

`[wbam_booking_form item="basketball"]`

Preselect a Venue / Court by slug:

`[wbam_booking_form location="mpsc"]`

== External Services ==

When the Default Country / Region is set to Philippines, WBAM uses the public PSGC Cloud API to populate Province, City / Municipality, and Barangay dropdowns in the frontend booking form.

Service: PSGC Cloud (community-provided Philippine Standard Geographic Code API)
API base used by WBAM: https://psgc.cloud/api/v2
Documentation: https://psgc.cloud/api-docs/v2
Terms of Service: https://psgc.cloud/terms
Privacy Policy: https://psgc.cloud/privacy

Data sent: only the geographic code needed for the visitor's current address lookup (for example, a selected province code when loading its cities/municipalities, or a selected city/municipality code when loading its barangays). The browser sends the normal HTTP metadata required to make the request, such as IP address and user-agent information, as described by the service's Privacy Policy.

Data not sent: WBAM does not send the customer's name, email address, phone number, booking details, notes, payment information, or completed street address to PSGC Cloud.

When requests occur: only while a visitor is using the Philippine cascading address selector on the frontend booking form. If the site administrator selects another Default Country / Region, WBAM does not use PSGC Cloud for the address form.

PSGC Cloud is an independent community service and is not an official Philippine Statistics Authority service. Geographic reference data is based on the Philippine Standard Geographic Code.

== Development / Source Code ==

WBAM includes the human-readable source for its JavaScript and CSS directly in the plugin package. No external repository is required to inspect or modify the source.

Canonical readable source files are stored under the `/source/` directory and mirror the distributed asset paths under `/assets/`. Examples:

* `/source/assets/admin/js/bookings.js` corresponds to `/assets/admin/js/bookings.js`.
* `/source/assets/js/frontend-booking-form.js` corresponds to `/assets/js/frontend-booking-form.js`.
* `/source/assets/admin/js/settings.js` corresponds to `/assets/admin/js/settings.js`.
* Readable CSS source is also included under `/source/assets/` using the same relative paths as the distributed CSS files.

The three JavaScript files identified during plugin review are also distributed in human-readable form in `/assets/`; they are not shipped only as minified or compiled output.

No transpiler, bundler, or proprietary build system is required to work with these source files. The `/source/` tree is provided as an explicit developer/reviewer source mirror for the distributed frontend and admin assets.

== Installation ==

1. Upload and activate JMDL Web Booking & Availability Manager.
2. Open WBAM -> Catalog -> Venues / Courts and create a Venue / Court.
3. Create one or more Bookable Items and assign each to a Venue / Court.
4. Configure weekly availability, pricing, duration, booking window, and optional Resources or Services & Add-ons.
5. Open WBAM -> Settings to configure payment, email, SMTP, browser notification, country/region, and thank-you redirect settings as needed.
6. Add `[wbam_booking_form]` to a page.

== Frequently Asked Questions ==

= Does WBAM require WooCommerce? =

No. WBAM Core is a standalone WordPress booking system.

= Can two Bookable Items share the same physical court or room? =

Yes. Assign the Bookable Items to the same Resource. Overlapping bookings will conflict for that shared Resource.

= Are Service & Add-on quantities shared across Bookable Items in Core? =

No. Core keeps available quantities per Bookable Item. Shared stock across multiple Bookable Items is not part of the Core inventory model.

= Can I apply a discount only during certain dates or hours? =

Yes. Core Price Discounts support an effective date range, an optional weekday, and either all hours or one selected time range.

= Does selecting a time reserve it before the customer submits? =

No. Core performs a final availability check when the booking is submitted. If another customer completed the same slot first, the later submission is rejected and the customer is asked to choose another available time.

== Privacy ==

WBAM stores booking and customer data in the site's WordPress database. Site administrators are responsible for their own privacy policy, data-retention practices, and the configuration of email/SMTP services.

When the Philippine cascading address selector is active, geographic lookup requests are sent to the PSGC API described in the External Services section. No WBAM booking or customer data is intentionally included in those lookup requests.

== Changelog ==

= 1.0.0 =

* Initial WordPress.org Core release.
* Added Venue / Court, Bookable Item, Resource, and Services & Add-ons catalog management.
* Added frontend date, duration, and time booking workflow with final conflict validation.
* Added per-item Service & Add-on quantities and pricing.
* Added weekly availability and simplified Availability Rules.
* Added simplified Price Discounts with optional frontend calendar badge.
* Added booking list, calendar, customer registry, dashboard analytics, status/payment workflows, and filters.
* Added customer/admin email templates, SMTP settings, receipts, and browser booking notifications.
* Added customizable frontend address handling and optional thank-you-page redirect.

== Upgrade Notice ==

= 1.0.0 =

Initial public Core release for the WordPress Plugin Directory.
