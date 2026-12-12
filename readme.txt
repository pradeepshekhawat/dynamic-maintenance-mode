=== Dynamic Maintenance Mode ===
Contributors: robustdecoders, pradeepshekhawat
Tags: maintenance mode, coming soon, under construction, maintenance page, countdown
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Maintenance and coming soon mode with scheduling, access rules, a page designer, countdown, email signup and fatal error protection.

== Description ==

Dynamic Maintenance Mode shows visitors a clean maintenance page, coming soon page or under construction page while you work on your site. You decide who sees it, where, and when, and you keep full access yourself.

Turn it on with one click, or schedule it and let it start and end on its own. Add a countdown and an email signup form, match the page to your brand, and let clients in with a secret link. If a fatal error breaks a page, visitors can see your maintenance page instead of the WordPress error screen.

All features are included and there is nothing to sign up for.

**Control when**

* Turn maintenance on and off with one click, from the settings page or the admin bar
* Schedule a one-time window that starts and ends automatically
* Recurring maintenance, for example every Sunday from 02:00 to 04:00, including windows that run past midnight
* All times use your site timezone

**Control who and where**

* Show it to everyone, only logged-out visitors, or only logged-in users
* Apply it to the whole site, selected pages (including the WooCommerce shop page) or URLs containing a keyword
* Let chosen user roles see the live site
* IP whitelist with single addresses, CIDR ranges and wildcards, IPv4 and IPv6
* Secret preview link so clients can see the live site without an account

**Design the page**

* Three layouts: centered card, split screen and minimal
* Logo, image, heading and rich text message
* Solid, gradient or image background with an adjustable dark overlay
* Heading, text, accent and card colours, and a choice of fonts (no external font requests)
* Or use any WordPress page built with the block editor or a page builder
* Custom CSS
* Preview unsaved changes before you save

**Engage visitors**

* Countdown timer to the end of the maintenance period, with an automatic reload when it ends
* Email signup form with spam protection, optional consent checkbox, CSV export and support for WordPress privacy export and erase tools
* Links to Facebook, X, Instagram, LinkedIn, YouTube, Pinterest, WhatsApp, a website and email

**Search engine friendly**

* HTTP 503 status with a Retry-After header based on your schedule, so search engines keep your rankings
* Custom page title and meta description, optional noindex
* robots.txt keeps working during maintenance
* Clears popular page caches (WP Super Cache, WP Rocket, W3 Total Cache, LiteSpeed Cache, SiteGround Optimizer) when maintenance turns on or off

**Stay informed and protected**

* Email notifications when maintenance turns on or off, or a fatal error happens
* Show the maintenance page on errors: when a PHP or WordPress fatal error breaks a page, visitors see your maintenance page instead of the "There has been a critical error" screen, even when the error happens halfway through the page
* Choose to show it only on the broken page, or to lock the whole site in emergency maintenance until you fix it
* Optional separate heading and message for error pages, with a preview
* Also covers errors before plugins load and "Error establishing a database connection", using standard WordPress drop-ins
* Activity log of every change, with the user who made it
* Export and import settings as JSON, or reset to defaults

**For developers**

Filters: `dmmrd_can_bypass`, `dmmrd_show_maintenance`, `dmmrd_view`, `dmmrd_template`, `dmmrd_buffer_output` (return false to stop front-end output buffering used by the error page). Actions: `dmmrd_state_changed`, `dmmrd_purge_caches`, `dmmrd_subscriber_added`. Copy `templates/maintenance.php` to `your-theme/dmmrd/maintenance.php` to override the page markup.

The code is on [GitHub](https://github.com/pradeepshekhawat/dynamic-maintenance-mode). Bug reports and ideas are welcome there or in the support forum.

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the ZIP file.
2. Activate it.
3. Go to **Maintenance Mode** in the admin menu, design your page, then tick **Enable maintenance mode** on the General tab.

== Frequently Asked Questions ==

= Can I still see my site while it is in maintenance? =

Yes. Administrators see the live site by default. You can add other roles and IP addresses on the Access tab, and share a secret preview link with clients.

= How do I see the maintenance page myself? =

Use **View page** on the settings screen, **Preview maintenance page** in the admin bar, or **Preview changes** to see unsaved changes.

= Will maintenance mode hurt my SEO? =

No. The page is sent with HTTP status 503 and a Retry-After header, which tells search engines the site is down temporarily and to come back later.

= Can I show a page I built with the block editor? =

Yes. On the General tab, set Content source to "A WordPress page" and choose the page.

= What happens when there is a fatal error? =

On the Alerts & Errors tab, under **When an error happens**, choose what visitors see:

* **Show the WordPress error**: the standard "critical error" screen (the default).
* **Show the maintenance page**: only on pages that hit the error. The rest of the site stays online, and the page works again as soon as the error is fixed.
* **Show it and lock the site**: the whole site goes into emergency maintenance until you turn it off from the dashboard notice or the admin bar.

Users who can bypass maintenance still see the real error so they can fix it. Only fatal errors are handled; warnings and notices do not break a page, so they never trigger it.

= What about errors before the plugin loads, or database errors? =

Some errors happen before any plugin runs: a crash in a plugin that loads earlier than this one, or "Error establishing a database connection". To cover those, the plugin adds two standard WordPress drop-in files, `wp-content/php-error.php` and `wp-content/db-error.php`, which WordPress loads itself on these errors. They contain a copy of your error page that is refreshed whenever you save.

* In that early stage the plugin's access rules are not loaded yet, so logged-in users see the real error and everyone else sees the page. The admin screens, login page and REST API keep WordPress's normal error.
* If another plugin already uses one of these files, it is left unchanged and the settings screen tells you.
* The files are removed when you turn the option off or deactivate the plugin. You can turn them off with **Early errors** on the Alerts & Errors tab.
* Not available on multisite, where these files would apply to every site in the network.

= Can I see what visitors get on an error? =

Yes. Use **Preview error page** on the Alerts & Errors tab.

= Where are the signup emails stored? =

In your own WordPress database. Nothing is sent to third-party services. You can export them as CSV from the Subscribers tab.

= Does the countdown use my timezone? =

Yes. All dates and times use the timezone in Settings > General.

== Screenshots ==

1. Maintenance page with countdown, email signup and social links (centered card layout)
2. Coming soon page in the split screen layout
3. Minimal layout with a dark gradient background
4. General settings: turn maintenance on and choose who sees it and where
5. Recurring schedule on chosen days of the week
6. Page designer with three layouts
7. Choose what visitors see when a fatal error happens
8. Email signup form settings

== Changelog ==

= 3.1.0 =
* New: show the maintenance page on errors only on the page that broke, or lock the whole site as before
* New: optional heading and message for error pages, and a Preview error page button
* New: the error page also covers fatal errors before plugins load and database connection errors (optional php-error.php and db-error.php drop-ins, removed on deactivation)
* Fix: a fatal error halfway through a page now shows the maintenance page instead of a broken half page
* Redesigned settings screen in a modern WordPress style: header with icon navigation, status card, settings grouped in cards
* Toggle switches and option cards replace plain checkboxes and radio buttons
* Save bar stays visible while scrolling and shows when you have unsaved changes; the browser warns before you leave with unsaved changes
* Day buttons for recurring schedules
* The settings screen follows your admin colour scheme
* Admin bar shows a status light: green when the site is live, red when maintenance is on, amber when it is scheduled
* Settings that only apply to another option no longer flash on screen while the page loads
* Error messages in the log and in emails no longer include the full server path

= 3.0.0 =
* New: recurring schedules on any days of the week, including windows past midnight
* New: bypass by user role, IP whitelist (CIDR, wildcards, IPv6) and secret preview link
* New: admin bar status indicator with one-click on/off
* New: page designer with three layouts, logo, background options, colours, fonts and custom CSS
* New: preview unsaved changes
* New: countdown timer with automatic reload
* New: email signup form with CSV export and privacy tools support
* New: social links
* New: SEO settings and Retry-After header
* New: email notifications
* New: settings export, import and reset
* New: target several pages at once and several URL keywords
* Improved: scheduling uses the site timezone instead of India Standard Time
* Improved: error protection now reacts only to fatal errors and shows your maintenance page instead of the critical error screen
* Improved: the activity log records changes only, shows newest first, and is no longer loaded on every page
* Improved: page caches are cleared when maintenance turns on or off
* Improved: all text is translatable
* Fixed: a PHP notice or deprecation message could switch the whole site into maintenance mode
* Fixed: the log was written on every page view while maintenance was on
* Fixed: administrators could not see the live site during maintenance
* Removed: the unused output buffer started on every request

= 2.0.0 =
* Initial release

== Upgrade Notice ==

= 3.1.0 =
A cleaner, modern settings screen and more control over what visitors see on a fatal error. Your settings carry over.

= 3.0.0 =
Major update. Your settings are moved over automatically. Schedules now use your site timezone; 2.x always used India Standard Time, so check your recurring times if your site uses a different timezone. Administrators can now see the live site during maintenance.
