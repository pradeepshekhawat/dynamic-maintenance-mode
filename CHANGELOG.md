# Changelog

All releases of Dynamic Maintenance Mode, newest first. Dates are the WordPress.org release dates.

The readme files of the versions before 3.0.0 did not list their changes, so those entries were written later from the released code.

## 3.1.0 - 2026-12-12

### Added

- Show the maintenance page on errors only on the page that broke, or lock the whole site as before.
- Optional heading and message for error pages, and a **Preview error page** button.
- The error page also covers fatal errors before plugins load and database connection errors, using optional `php-error.php` and `db-error.php` drop-ins that are removed on deactivation.
- Day buttons for recurring schedules.
- The admin bar shows a status light: green when the site is live, red when maintenance is on, amber when it is scheduled.

### Changed

- Redesigned settings screen in a modern WordPress style: header with icon navigation, status card, settings grouped in cards.
- Toggle switches and option cards replace plain checkboxes and radio buttons.
- The save bar stays visible while scrolling and shows when you have unsaved changes. The browser warns before you leave with unsaved changes.
- The settings screen follows your admin colour scheme.
- Error messages in the log and in emails no longer include the full server path.

### Fixed

- A fatal error halfway through a page now shows the maintenance page instead of a broken half page.
- Settings that only apply to another option no longer flash on screen while the page loads.

## 3.0.0 - 2026-12-11

### Added

- Recurring schedules on any days of the week, including windows past midnight.
- Bypass by user role, IP whitelist (CIDR, wildcards, IPv6) and secret preview link.
- Admin bar status indicator with one-click on/off.
- Page designer with three layouts, logo, background options, colours, fonts and custom CSS.
- Preview of unsaved changes.
- Countdown timer with automatic reload.
- Email signup form with CSV export and privacy tools support.
- Social links.
- SEO settings and `Retry-After` header.
- Email notifications.
- Settings export, import and reset.
- Target several pages at once and several URL keywords.

### Changed

- Scheduling uses the site timezone instead of India Standard Time.
- Error protection reacts only to fatal errors and shows your maintenance page instead of the critical error screen.
- The activity log records changes only, shows newest first, and is no longer loaded on every page.
- Page caches are cleared when maintenance turns on or off.
- All text is translatable.

### Fixed

- A PHP notice or deprecation message could switch the whole site into maintenance mode.
- The log was written on every page view while maintenance was on.
- Administrators could not see the live site during maintenance.

### Removed

- The unused output buffer started on every request.

## 2.0.0 - 2026-03-26

### Added

- Recurring maintenance on selected days at a daily time.
- Custom message and image, or an existing page, as the maintenance page.
- Option to turn maintenance on automatically when an error happens.

## 1.1.1 - 2026-03-18

### Added

- Apply maintenance to the entire website, a specific page, or URLs containing a keyword.
- Activity log, and an advanced mode that also logs PHP errors.

### Changed

- A full-screen maintenance page, sent with HTTP status 503, replaces the notice above the content.
- Timed schedules are available again.

## 1.0.1 - 2025-08-13

### Added

- Support for the WooCommerce shop page.
- Show maintenance only to logged-out visitors.

### Changed

- The maintenance notice appears above the page content instead of replacing the page.

### Removed

- Timed schedules, until 1.1.1.

## 1.0.0 - 2025-07-29

- Initial release.
