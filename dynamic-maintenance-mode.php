<?php
/**
 * Plugin Name: Dynamic Maintenance Mode
 * Description:  Enable maintenance mode with custom page, user scope and scheduling.
 * Version: 2.0.0
 * License: GPLv2 or later
 * Author: robustdecoders
 * Requires at least: 5.0
 * Tested up to: 6.9
 * Requires PHP: 7.0
 */

defined('ABSPATH') || exit;

require_once plugin_dir_path(__FILE__) . 'includes/functions.php';
require_once plugin_dir_path(__FILE__) . 'includes/settings-page.php';

add_action('template_redirect', 'dmmrd_handle_maintenance_mode');
