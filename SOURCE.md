# WBAM JavaScript and CSS source

JMDL Web Booking & Availability Manager includes human-readable JavaScript and CSS source directly in this plugin package.

## Source locations

The `source/` directory mirrors the runtime `assets/` directory:

- `source/assets/admin/js/bookings.js` -> `assets/admin/js/bookings.js`
- `source/assets/js/frontend-booking-form.js` -> `assets/js/frontend-booking-form.js`
- `source/assets/admin/js/settings.js` -> `assets/admin/js/settings.js`
- Other JavaScript and CSS files follow the same `source/assets/...` -> `assets/...` mapping.

The three JavaScript files identified during WordPress.org review are also distributed in human-readable form in the runtime `assets/` directory.

## Build requirements

No transpiler, bundler, or proprietary build tool is required to inspect, modify, or use the source. The files under `source/` are provided as the canonical readable source mirror for the distributed assets.

When modifying an asset, edit the corresponding file under `source/` and keep the matching file under `assets/` synchronized for distribution.
