<div align="center">

# Dynamic Maintenance Mode

**A WordPress maintenance and coming soon page with scheduling, access rules, a page designer and fatal error protection.**

[![CI](https://github.com/pradeepshekhawat/dynamic-maintenance-mode/actions/workflows/ci.yml/badge.svg)](https://github.com/pradeepshekhawat/dynamic-maintenance-mode/actions/workflows/ci.yml)
[![Version on WordPress.org](https://img.shields.io/wordpress/plugin/v/dynamic-maintenance-mode?label=version&color=2271b1)](https://wordpress.org/plugins/dynamic-maintenance-mode/)
[![Tested WordPress version](https://img.shields.io/wordpress/plugin/tested/dynamic-maintenance-mode?color=2271b1)](https://wordpress.org/plugins/dynamic-maintenance-mode/)
[![Required PHP version](https://img.shields.io/wordpress/plugin/required-php/dynamic-maintenance-mode?color=2271b1)](https://wordpress.org/plugins/dynamic-maintenance-mode/)

[**Download from WordPress.org**](https://wordpress.org/plugins/dynamic-maintenance-mode/) ·
[Support](https://wordpress.org/support/plugin/dynamic-maintenance-mode/) ·
[Leave a review](https://wordpress.org/support/plugin/dynamic-maintenance-mode/reviews/)

<img src=".github/images/page-centered.png" alt="Maintenance page with a countdown, email signup form and social links" width="800">

</div>

## What it does

Show visitors a clean maintenance page while you work on your site. You decide who sees it, where and when, and administrators keep seeing the live site.

- **Scheduling:** switch it on by hand, set a one-time window, or repeat it on chosen weekdays, including past midnight.
- **Access rules:** let in user roles, IP addresses and ranges, or anyone with a secret preview link.
- **Targeting:** cover the whole site, selected pages, or URLs containing a keyword.
- **Page designer:** three layouts, logo, colours, backgrounds, fonts and custom CSS, or use any WordPress page.
- **Visitor tools:** countdown timer, email signup with CSV export, and social links.
- **Error protection:** show your maintenance page instead of the "critical error" screen when a fatal error breaks a page.
- **Search engines:** sends HTTP 503 with a `Retry-After` header, so the downtime is understood as temporary.
- **Alerts and log:** email notifications, and an activity log showing who changed what.

Signups stay in your own WordPress database. Nothing is sent to third-party services.

## Screenshots

| Split screen layout | Minimal layout |
| :---: | :---: |
| <img src=".github/images/page-split.png" alt="Split screen maintenance page"> | <img src=".github/images/page-minimal.png" alt="Minimal dark maintenance page"> |
| **General settings** | **Page designer** |
| <img src=".github/images/settings-general.png" alt="General settings tab"> | <img src=".github/images/settings-design.png" alt="Design settings tab"> |

<details>
<summary>Error protection settings</summary>

<img src=".github/images/settings-errors.png" alt="Alerts and Errors settings tab" width="800">

</details>

## Installation

**From your dashboard (recommended)**

1. Go to **Plugins > Add New** and search for **Dynamic Maintenance Mode**.
2. Click **Install Now**, then **Activate**.
3. Open **Maintenance Mode** in the admin menu, design your page and turn it on.

**With WP-CLI**

```bash
wp plugin install dynamic-maintenance-mode --activate
```

**From this repository**, for development:

```bash
cd wp-content/plugins
git clone https://github.com/pradeepshekhawat/dynamic-maintenance-mode.git
```

Requires WordPress 6.2 or later and PHP 7.4 or later.

## For developers

| Filter | Purpose |
| --- | --- |
| `dmmrd_can_bypass` | Decide whether a visitor sees the live site |
| `dmmrd_show_maintenance` | Decide whether a request gets the maintenance page |
| `dmmrd_view` | Change the data passed to the template |
| `dmmrd_template` | Use a different template file |
| `dmmrd_buffer_output` | Return `false` to turn off the output buffering used by the error page |

| Action | Purpose |
| --- | --- |
| `dmmrd_state_changed` | Maintenance turned on or off |
| `dmmrd_purge_caches` | Page caches are being cleared |
| `dmmrd_subscriber_added` | Someone signed up by email |

For example, keep the contact page online during maintenance:

```php
add_filter( 'dmmrd_show_maintenance', function ( $show ) {
	return is_page( 'contact' ) ? false : $show;
} );
```

To change the page markup, copy `templates/maintenance.php` to `your-theme/dmmrd/maintenance.php`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for every release.

## Contributing

Bug reports and ideas are welcome in [Issues](https://github.com/pradeepshekhawat/dynamic-maintenance-mode/issues). For help using the plugin, use the [support forum](https://wordpress.org/support/plugin/dynamic-maintenance-mode/). To send a change, read the [contributing guide](.github/CONTRIBUTING.md).

## License

[GPLv2 or later](LICENSE), the same license as WordPress.

## Authors

- **Pradeep Shekhawat**: [WordPress.org profile](https://profiles.wordpress.org/pradeepshekhawat/) · [GitHub](https://github.com/pradeepshekhawat)
- **Robust Decoders**: [WordPress.org profile](https://profiles.wordpress.org/robustdecoders/)

If the plugin helps you, a [review on WordPress.org](https://wordpress.org/support/plugin/dynamic-maintenance-mode/reviews/) helps other people find it.
