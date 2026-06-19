<?php
defined('ABSPATH') || exit;
ob_start();

function dmmrd_is_frontend_request() {
    if (is_admin()) {
        return false;
    }

    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
        return false;
    }

    if (defined('REST_REQUEST') && REST_REQUEST) {
        return false;
    }

    if (defined('DOING_CRON') && DOING_CRON) {
        return false;
    }

    if (defined('WP_CLI') && WP_CLI) {
        return false;
    }

    return true;
}

function dmmrd_clear_all_output_buffers() {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
}

function dmmrd_error_type_label($errno) {
    switch ((int) $errno) {
        case E_ERROR:
        case E_USER_ERROR:
            return 'Error';
        case E_WARNING:
        case E_USER_WARNING:
            return 'Warning';
        case E_NOTICE:
        case E_USER_NOTICE:
            return 'Notice';
        case E_DEPRECATED:
        case E_USER_DEPRECATED:
            return 'Deprecated';
        case E_PARSE:
            return 'Parse Error';
        case E_CORE_ERROR:
            return 'Core Error';
        case E_COMPILE_ERROR:
            return 'Compile Error';
        case E_RECOVERABLE_ERROR:
            return 'Recoverable Error';
        default:
            return 'PHP Error';
    }
}

function dmmrd_render_emergency_maintenance_page() {
    $message = get_option('dmmrd_custom_message');
    $image = get_option('dmmrd_custom_image');
    $custom_enabled = (bool) get_option('dmmrd_enable_custom_msg');

    if (!$custom_enabled || !$message) {
        $message = '<h1>Site Under Maintenance</h1><p>We are temporarily unavailable. Please check back shortly.</p>';
    }

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Maintenance</title>';
    echo '<style>body{font-family:"Segoe UI",Arial,sans-serif;text-align:center;padding-top:120px;background:#f9f9f9;color:#333;margin:0}.container{max-width:680px;margin:0 auto;padding:20px}.dmmrd-content{font-size:18px;color:#555;line-height:1.7}.dmmrd-content h1,.dmmrd-content h2,.dmmrd-content h3{color:#2c3e50;margin-bottom:15px}.dmmrd-content p{margin-bottom:15px}.dmmrd-content img{max-width:100%;height:auto;border-radius:8px;margin:15px 0}</style>';
    echo '</head><body><div class="container">';

    if ($image) {
        echo '<img src="' . esc_url($image) . '" alt="Maintenance">';
    } else {
        echo '<div style="font-size:60px;">&#128736;&#65039;</div>';
    }

    echo '<div class="dmmrd-content">' . wp_kses_post(wpautop($message)) . '</div>';
    echo '</div></body></html>';
}

function dmmrd_trigger_emergency_maintenance($source, $details) {
    static $rendering = false;

    if ($rendering) {
        return;
    }

    if (!dmmrd_is_frontend_request()) {
        return;
    }

    if (!get_option('dmmrd_auto_maintenance_on_error')) {
        return;
    }

    $rendering = true;

    dmmrd_add_log(sprintf('%s: %s', $source, $details), 'Runtime', 'N/A');
    update_option('dmmrd_enable_mode', 1);

    dmmrd_clear_all_output_buffers();

    if (!headers_sent()) {
        status_header(503);
        nocache_headers();
        header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
    }

    if (function_exists('dmmrd_show_maintenance_notice')) {
        dmmrd_show_maintenance_notice();
    }

    dmmrd_render_emergency_maintenance_page();
    exit;
}
function dmmrd_handle_maintenance_mode()
{
    if (!dmmrd_is_frontend_request()) {
        return;
    }

    $repeat_enabled = (bool) get_option('dmmrd_repeat_enable');
    $repeat_active  = false;

    if ($repeat_enabled) {
        $repeat_active = dmmrd_is_recurring_active();
        dmmrd_maybe_log_recurring_state($repeat_active);
    }

    $manual_enabled = (bool) get_option('dmmrd_enable_mode');
    if (!$manual_enabled && !$repeat_active) {
        return;
    }

    $scope = get_option('dmmrd_mode_scope', 'all');
    if ($scope === 'loggedin' && !is_user_logged_in()) return;
    if ($scope === 'loggedout' && is_user_logged_in()) return;

    $target_type = get_option('dmmrd_target_type', 'site');
    $is_target = false;

    if ($target_type === 'site') {
        $is_target = !is_admin();
    } 
    elseif ($target_type === 'page') {
        $custom_page_id = get_option('dmmrd_custom_page_id');
        if (!$custom_page_id) return;

        $shop_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('shop') : 0;
        if ($custom_page_id == $shop_page_id && function_exists('is_shop')) {
            $is_target = is_shop();
        } else {
            $is_target = is_page($custom_page_id);
        }
    } 
    elseif ($target_type === 'url') {
        $keyword = get_option('dmmrd_url_keyword'); 
        if (!$keyword) return;


            $current_url = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';

            if ($current_url && strpos($current_url, $keyword) !== false) {
                $is_target = true;
            }
    }

    if (!$is_target) return;

    $type = get_option('dmmrd_maintenance_type');
    $now_ts = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->getTimestamp();

   if ($type === 'alltime') {
    if ($repeat_enabled && !$repeat_active) {
        return;
    }

    if (!$repeat_enabled) {
        dmmrd_add_log(
            'Always ON Maintenance activated',
            'N/A',
            'Until Disabled'
        );
    }

    dmmrd_show_maintenance_notice();

} elseif ($type === 'schedule') {

    $start_time_str = get_option('dmmrd_start_time');
    $end_time_str   = get_option('dmmrd_end_time');

if ($repeat_enabled) {
    if (!$repeat_active) {
        return;
    }

    dmmrd_show_maintenance_notice();
    return;
}

    if (!$start_time_str || !$end_time_str) return;

    $start = dmmrd_get_timestamp_from_indian_datetime($start_time_str);
    $end   = dmmrd_get_timestamp_from_indian_datetime($end_time_str);

    if ($start && $end && $now_ts >= $start && $now_ts <= $end) {
        dmmrd_add_log(
            'Scheduled Maintenance activated',
            $start_time_str,
            $end_time_str
        );
        dmmrd_show_maintenance_notice();
    }
    }
}


function dmmrd_get_timestamp_from_indian_datetime($datetime_str)
{
    try {
        $dt = DateTime::createFromFormat('Y-m-d\TH:i', $datetime_str, new DateTimeZone('Asia/Kolkata'));
        return $dt ? $dt->getTimestamp() : false;
    } catch (Exception $e) {
        return false;
    }
}


function dmmrd_show_maintenance_notice() {

    if (!dmmrd_is_frontend_request()) {
        return;
    }

    if (!headers_sent()) {
        status_header(503);
        nocache_headers();
        header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
    }

    $custom_page_enabled = (bool) get_option('dmmrd_enable_custom_page');
    $page_id = absint(get_option('dmmrd_custom_display_page'));

    if ($custom_page_enabled && $page_id && (!function_exists('is_page') || !is_page($page_id))) {
        $page = get_post($page_id);
        if ($page instanceof WP_Post) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            $page_content = apply_filters('the_content', (string) $page->post_content);
            dmmrd_output_maintenance_markup((string) $page_content, '');
            exit;
        }
    }

    $custom_enabled = (bool) get_option('dmmrd_enable_custom_msg');
    $image = esc_url(get_option('dmmrd_custom_image'));

    $default_message = '<h1>Site Under Maintenance</h1><p>We are currently performing scheduled maintenance.<br>Please check back shortly.</p>';

    $raw_message = (string) get_option('dmmrd_custom_message', '');
    $safe_message = wp_kses_post($raw_message);

    $content_html = $custom_enabled
        ? wp_kses_post(wpautop($safe_message ?: $default_message))
        : wp_kses_post(wpautop($default_message));


    dmmrd_output_maintenance_markup($content_html, $image);
    exit;
}

function dmmrd_output_maintenance_markup($content_html, $image_url = '') {
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Maintenance</title>';
    echo '<style>body{font-family:"Segoe UI",Arial,sans-serif;text-align:center;padding-top:120px;background:#f9f9f9;color:#333;margin:0}.container{max-width:680px;margin:0 auto;padding:20px}.dmmrd-content{font-size:18px;color:#555;line-height:1.7}.dmmrd-content h1,.dmmrd-content h2,.dmmrd-content h3{color:#2c3e50;margin-bottom:15px}.dmmrd-content p{margin-bottom:15px}.dmmrd-image{max-width:100%;height:auto;border-radius:8px;margin:15px 0}.icon{font-size:60px;display:inline-block;margin:10px 0 20px}</style>';
    echo '</head><body><div class="container">';

    if (!empty($image_url)) {
        echo '<img class="dmmrd-image" src="' . esc_url($image_url) . '" alt="Maintenance">';
    } else {
        echo '<span class="icon">&#128736;&#65039;</span>';
    }

    echo '<div class="dmmrd-content">' . wp_kses_post((string) $content_html) . '</div>';
    echo '</div></body></html>';
}
add_action('wp', 'dmmrd_show_shop_page_notice');
function dmmrd_show_shop_page_notice()
{
    if (!get_option('dmmrd_enable_mode')) {
        return;
    }
    
    $scope = get_option('dmmrd_mode_scope', 'all');
    if ($scope === 'loggedin' && !is_user_logged_in()) return;
    if ($scope === 'loggedout' && is_user_logged_in()) return;

    $selected_page_id = get_option('dmmrd_custom_page_id');

    if (function_exists('is_shop') && is_shop()) {
        $shop_page_id = wc_get_page_id('shop');
        if ($selected_page_id == $shop_page_id) {
            add_action('woocommerce_before_main_content', function () {
                echo '<div style="font-weight:bold; text-align:center;">
                    This page is currently under maintenance. Please check back later.
                </div>';
            });
        }
    }
}

add_action('wp', 'dmmrd_hide_shop_products_css');
function dmmrd_hide_shop_products_css()
{
    if (!get_option('dmmrd_enable_mode')) {
        return;
    }
    
    $scope = get_option('dmmrd_mode_scope', 'all');
    if ($scope === 'loggedin' && !is_user_logged_in()) return;
    if ($scope === 'loggedout' && is_user_logged_in()) return;

    $selected_page_id = get_option('dmmrd_custom_page_id');

    if (function_exists('is_shop') && is_shop()) {
        $shop_page_id = wc_get_page_id('shop');
        if ($selected_page_id == $shop_page_id) {
            add_action('wp_head', function () {
                echo '<style>
                    .woocommerce ul.products,
                    .woocommerce ul.products li {
                        display: none !important;
                    }
                    .woocommerce-js .woocommerce-result-count { 
                        display: none !important;
                    }
                    .woocommerce .woocommerce-ordering {
                        display: none !important;
                    }
                </style>';
            });
        }
    }
}

add_action('init', 'dmmrd_enable_error_logging');

function dmmrd_enable_error_logging() {
    if (!dmmrd_is_frontend_request()) {
        return;
    }

    $logging_enabled = (bool) get_option('dmmrd_advanced_mode');
    $auto_maintenance_enabled = (bool) get_option('dmmrd_auto_maintenance_on_error');

    if (!$logging_enabled && !$auto_maintenance_enabled) {
        return;
    }
// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
    set_error_handler(function ($errno, $errstr, $errfile, $errline) use ($logging_enabled, $auto_maintenance_enabled) {
        static $handling_error = false;

        if ($handling_error) {
            return false;
        }
// phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting
        $current_reporting = error_reporting();
        if (0 === $current_reporting || !($current_reporting & $errno)) {
            return false;
        }

        $handling_error = true;

        $type = dmmrd_error_type_label($errno);
        $message = sprintf('%s: %s in %s line %d', $type, (string) $errstr, basename((string) $errfile), (int) $errline);

        if ($logging_enabled) {
            dmmrd_add_log($message, 'Runtime', 'N/A');
        }

        if ($auto_maintenance_enabled) {
            dmmrd_trigger_emergency_maintenance('Runtime Error', $message);
            return true;
        }

        $handling_error = false;
        return false;
    });

    set_exception_handler(function ($exception) use ($logging_enabled, $auto_maintenance_enabled) {
        static $handling_exception = false;

        if ($handling_exception) {
            return;
        }

        $handling_exception = true;

        if ($exception instanceof Throwable) {
            $message = sprintf(
                'Exception: %s in %s line %d',
                $exception->getMessage(),
                basename($exception->getFile()),
                (int) $exception->getLine()
            );
        } else {
            $message = 'Exception: Unknown exception object received';
        }

        dmmrd_add_log($message, 'Exception', 'N/A');

        if ($auto_maintenance_enabled) {
            dmmrd_trigger_emergency_maintenance('Uncaught Exception', $message);
        }
    });

    register_shutdown_function(function () use ($logging_enabled, $auto_maintenance_enabled) {
        $error = error_get_last();

        if (!$error || !isset($error['type'])) {
            return;
        }

        $fatal_types = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];
        if (!in_array((int) $error['type'], $fatal_types, true)) {
            return;
        }

        $type = dmmrd_error_type_label((int) $error['type']);
        $message = sprintf(
            '%s: %s in %s line %d',
            $type,
            isset($error['message']) ? (string) $error['message'] : 'Unknown fatal error',
            isset($error['file']) ? basename((string) $error['file']) : 'unknown file',
            isset($error['line']) ? (int) $error['line'] : 0
        );

        if ($logging_enabled) {
            dmmrd_add_log($message, 'Critical', 'N/A');
        }

        if ($auto_maintenance_enabled) {
            dmmrd_trigger_emergency_maintenance('Fatal Error', $message);
        }
    });
}

function dmmrd_add_log($message, $start = 'N/A', $end = 'N/A', $schedule_type = '', $schedule_days = []) {
    $logs = get_option('dmmrd_logs', []);

    $message = sanitize_text_field((string) $message);
    $start   = sanitize_text_field((string) $start);
    $end     = sanitize_text_field((string) $end);

    list($schedule_type, $schedule_days) = dmmrd_normalize_log_schedule_meta($schedule_type, $schedule_days);

    $entry = [
        'time'    => current_time('mysql'),
        'message' => $message,
        'start'   => $start,
        'end'     => $end,
    ];

    // Keep backward-compatibility by only storing schedule keys when we know them.
    if ('' !== $schedule_type) {
        $entry['schedule_type'] = $schedule_type;
        if ('custom' === $schedule_type && !empty($schedule_days)) {
            $entry['schedule_days'] = $schedule_days;
        }
    }

    array_unshift($logs, $entry);

    if (count($logs) > 50) {
        $logs = array_slice($logs, 0, 50);
    }

    update_option('dmmrd_logs', $logs);
}


function dmmrd_normalize_log_schedule_meta($schedule_type, $schedule_days) {
    $type = strtolower(sanitize_text_field((string) $schedule_type));

    $map = [
        'daily'    => 'everyday',
        'everyday' => 'everyday',
        'weekend'  => 'weekend',
        'custom'   => 'custom',
    ];

    $type = isset($map[$type]) ? $map[$type] : '';

    $days = [];
    if ('custom' === $type) {
        $code_to_label = [
            'sun' => 'Sunday',
            'mon' => 'Monday',
            'tue' => 'Tuesday',
            'wed' => 'Wednesday',
            'thu' => 'Thursday',
            'fri' => 'Friday',
            'sat' => 'Saturday',
        ];

        $label_lookup = [];
        foreach ($code_to_label as $code => $label) {
            $label_lookup[strtolower($label)] = $label;
        }

        foreach ((array) $schedule_days as $day) {
            $raw = sanitize_text_field((string) $day);
            if ('' === $raw) {
                continue;
            }

            $lower = strtolower($raw);
            if (isset($code_to_label[$lower])) {
                $days[] = $code_to_label[$lower];
                continue;
            }

            if (isset($label_lookup[$lower])) {
                $days[] = $label_lookup[$lower];
            }
        }

        $days = array_values(array_unique($days));
    }

    return [$type, $days];
}

/**
 * Format a log entry schedule for the admin UI table.
 *
 * Backward compatible with older logs that don't have schedule_type/schedule_days.
 *
 * @param array $log
 * @return string
 */
function dmmrd_format_log_schedule_for_display($log) {
    $start = isset($log['start']) ? (string) $log['start'] : 'N/A';
    $end   = isset($log['end']) ? (string) $log['end'] : 'N/A';
    $range = trim($start) . ' - ' . trim($end);

    $schedule_type = isset($log['schedule_type']) ? (string) $log['schedule_type'] : '';
    $schedule_days = isset($log['schedule_days']) ? (array) $log['schedule_days'] : [];

    list($schedule_type, $schedule_days) = dmmrd_normalize_log_schedule_meta($schedule_type, $schedule_days);

    if ('' === $schedule_type) {
        return $range;
    }

    $label_map = [
        'everyday' => 'Everyday',
        'weekend'  => 'Weekend',
        'custom'   => 'Custom',
    ];
    $label = isset($label_map[$schedule_type]) ? $label_map[$schedule_type] : ucfirst($schedule_type);

    if ('custom' === $schedule_type && !empty($schedule_days)) {
        $code_to_short = [
            'sun' => 'Sun',
            'mon' => 'Mon',
            'tue' => 'Tue',
            'wed' => 'Wed',
            'thu' => 'Thu',
            'fri' => 'Fri',
            'sat' => 'Sat',
        ];

        $full_to_short = [
            'Sunday' => 'Sun',
            'Monday' => 'Mon',
            'Tuesday' => 'Tue',
            'Wednesday' => 'Wed',
            'Thursday' => 'Thu',
            'Friday' => 'Fri',
            'Saturday' => 'Sat',
        ];

        $days_out = [];
        foreach ($schedule_days as $d) {
            $raw = sanitize_text_field((string) $d);
            if ('' === $raw) {
                continue;
            }

            $lower = strtolower($raw);
            if (isset($code_to_short[$lower])) {
                $days_out[] = $code_to_short[$lower];
                continue;
            }

            if (isset($full_to_short[ucfirst(strtolower($raw))])) {
                $days_out[] = $full_to_short[ucfirst(strtolower($raw))];
            }
        }

        $days_out = array_values(array_unique($days_out));
        if (!empty($days_out)) {
            $label .= ' (' . implode(', ', $days_out) . ')';
        }
    }

    return $label . ' (' . $range . ')';
}




add_action('admin_init', function() {
  
    if (isset($_POST['dmmrd_clear_logs']) && check_admin_referer('dmmrd_clear_logs_action')) {
        update_option('dmmrd_logs', []); 
       wp_safe_redirect(admin_url('admin.php?page=dmmrd-settings&tab=logs&settings-updated=true'));
        exit;
    }
});

function dmmrd_is_recurring_active() {
    $type  = get_option('dmmrd_repeat_type');
    $start = get_option('dmmrd_daily_start');
    $end   = get_option('dmmrd_daily_end');

    if (!$type || !$start || !$end) {
        return false;
    }

    $timezone = new DateTimeZone('Asia/Kolkata');
    $now_dt = new DateTime('now', $timezone);
    $now_minutes = ((int) $now_dt->format('H')) * 60 + (int) $now_dt->format('i');

    $start_dt = DateTime::createFromFormat('H:i', (string) $start, $timezone);
    $end_dt = DateTime::createFromFormat('H:i', (string) $end, $timezone);
    if (!$start_dt || !$end_dt) {
        return false;
    }

    $start_minutes = ((int) $start_dt->format('H')) * 60 + (int) $start_dt->format('i');
    $end_minutes   = ((int) $end_dt->format('H')) * 60 + (int) $end_dt->format('i');
    $crosses_midnight = ($start_minutes > $end_minutes);

    $today = strtolower($now_dt->format('D'));
    $yesterday_dt = clone $now_dt;
    $yesterday_dt->modify('-1 day');
    $yesterday = strtolower($yesterday_dt->format('D'));

    $is_allowed_day = dmmrd_is_repeat_day_allowed($type, $today);
    $is_allowed_yesterday = dmmrd_is_repeat_day_allowed($type, $yesterday);

    if (!$crosses_midnight) {
        if (!$is_allowed_day) {
            return false;
        }
        return ($now_minutes >= $start_minutes && $now_minutes <= $end_minutes);
    }

    $in_late_window = ($now_minutes >= $start_minutes);
    $in_early_window = ($now_minutes <= $end_minutes);

    if ($in_late_window) {
        return $is_allowed_day;
    }

    if ($in_early_window) {
        return $is_allowed_yesterday;
    }

    return false;
}

function dmmrd_is_repeat_day_allowed($type, $day) {
    $day = strtolower((string) $day);

    if ($type === 'daily') {
        return true;
    }

    if ($type === 'weekend') {
        return in_array($day, ['sat', 'sun'], true);
    }

    if ($type === 'custom') {
        $saved_days = array_map('strtolower', (array) get_option('dmmrd_repeat_days', []));
        return in_array($day, $saved_days, true);
    }

    return false;
}

function dmmrd_maybe_log_recurring_state($is_active) {
    $state_key = 'dmmrd_recurring_last_state';
    $new_state = $is_active ? 'on' : 'off';
    $last_state = get_option($state_key, '');

    if ($last_state === $new_state) {
        return;
    }

    $start = get_option('dmmrd_daily_start', 'N/A');
    $end = get_option('dmmrd_daily_end', 'N/A');

    $repeat_type = (string) get_option('dmmrd_repeat_type', '');
    $repeat_days = (array) get_option('dmmrd_repeat_days', []);

    if ($is_active) {
        dmmrd_add_log(
            'Recurring Maintenance started',
            (string) $start,
            (string) $end,
            $repeat_type,
            $repeat_days
        );
    } else {
        dmmrd_add_log(
            'Recurring Maintenance stopped',
            (string) $start,
            (string) $end,
            $repeat_type,
            $repeat_days
        );
    }

    update_option($state_key, $new_state);
}

add_action('template_redirect', 'dmmrd_handle_maintenance_mode');

// add_action('wp_footer', function() {
//     undefined_function_test(); 
// });