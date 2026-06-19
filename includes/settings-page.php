<?php
/**
 * Dynamic Maintenance Mode Settings Page (Full Optimized Code)
 */

defined('ABSPATH') || exit;


add_action('admin_menu', function () {
    add_menu_page(
        'Maintenance Mode Settings',
        'Maintenance Mode',
        'manage_options',
        'dmmrd-settings',
        'dmmrd_settings_page_html',
        'dashicons-admin-generic',
        90
    );
});

add_action('admin_enqueue_scripts', function($hook) {
    if ($hook !== 'toplevel_page_dmmrd-settings') return;
    wp_enqueue_media();
});


add_action('admin_init', function() {
    $settings = [
        'dmmrd_enable_mode', 'dmmrd_mode_scope', 'dmmrd_custom_page_id', 
        'dmmrd_maintenance_type', 'dmmrd_target_type', 'dmmrd_url_keyword', 
        'dmmrd_start_time', 'dmmrd_end_time', 'dmmrd_advanced_mode', 'dmmrd_custom_message', 
        'dmmrd_custom_image','dmmrd_repeat_type', 'dmmrd_repeat_days', 'dmmrd_schedule_enable',
         'dmmrd_daily_start', 'dmmrd_daily_end','dmmrd_repeat_enable','dmmrd_enable_custom_msg',
         'dmmrd_enable_custom_page', 'dmmrd_custom_display_page','dmmrd_auto_maintenance_on_error',
    ];

    foreach ($settings as $setting) {
        register_setting(
            'dmmrd_settings_group',
            $setting,
            [
                'sanitize_callback' => function($value) use ($setting) {
                    return dmmrd_sanitize_settings($value, $setting);
                },
            ]
        );
    }
});

function dmmrd_sanitize_settings($value, $setting = '') {
    $checkbox_fields = [
        'dmmrd_enable_mode',
        'dmmrd_schedule_enable',
        'dmmrd_repeat_enable',
        'dmmrd_enable_custom_msg',
        'dmmrd_enable_custom_page',
        'dmmrd_advanced_mode',
        'dmmrd_auto_maintenance_on_error',
    ];

    if (in_array($setting, $checkbox_fields, true)) {
        return empty($value) ? '0' : '1';
    }

    if ('dmmrd_repeat_days' === $setting) {
        if (!is_array($value)) {
            return [];
        }

        $allowed_days = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];
        $clean_days = [];
        foreach ($value as $day) {
            $day = strtolower(sanitize_text_field((string) $day));
            if (in_array($day, $allowed_days, true)) {
                $clean_days[] = $day;
            }
        }

        return array_values(array_unique($clean_days));
    }

    if ('dmmrd_custom_message' === $setting) {
        return wp_kses_post((string) $value);
    }

    if ('dmmrd_custom_image' === $setting) {
        return esc_url_raw((string) $value);
    }

    if (is_array($value)) {
        return array_map('sanitize_text_field', $value);
    }

    return sanitize_text_field($value);
}


function dmmrd_settings_page_html() {
    
if (isset($_POST['dmmrd_clear_logs'])) {

    $nonce = '';

    if (isset($_POST['_wpnonce'])) {
        $nonce = sanitize_text_field(
            wp_unslash($_POST['_wpnonce'])
        );
    }

    if (!wp_verify_nonce($nonce, 'dmmrd_clear_logs_action')) {
        return;
    }

    update_option('dmmrd_logs', []);
}

    ?>
    <style>
        .dmmrd-card { background: #fff; border: 1px solid #ccd0d4; padding: 20px; margin-top: 20px; box-shadow: 0 1px 1px rgba(0,0,0,.04); border-radius: 4px; }
        .nav-tab-wrapper { margin-bottom: 0; }
        .form-table th { width: 220px; font-weight: 600; }
        .tab-content { display: none; margin-top: 20px; }
        .tab-content.active { display: block; }
        .sub-tab-content { display: none; }
        .sub-tab-content.active { display: block; }
        #dmmrd-image-preview { max-width: 200px; height: auto; border: 1px solid #ccc; padding: 5px; margin-bottom: 10px; border-radius: 4px; }
   
   </style>

    <div class="wrap">
        <h1>Maintenance Mode Settings</h1>

            <?php
        $settings_updated = false;

        if (isset($_GET['settings-updated'])) {
            $settings_updated = sanitize_text_field(
                wp_unslash($_GET['settings-updated'])
            );
        }

        if ($settings_updated):
        ?>
    <div class="notice notice-success is-dismissible">
        <p><strong>Settings saved successfully!</strong></p>
    </div>
<?php endif; ?>

        <h2 class="nav-tab-wrapper main-tabs">
            <a href="#settings-section" class="nav-tab nav-tab-active">Configuration</a>
            <a href="#logs-section" class="nav-tab">Activity Logs</a>
        </h2>

        <div id="logs-section" class="tab-content">
            <div class="dmmrd-card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h2 style="margin:0;">Recent Activities</h2>
                    <form method="post" action="" onsubmit="return confirm('Clear all logs?');">
                        <?php wp_nonce_field('dmmrd_clear_logs_action'); ?>
                        <input type="submit" name="dmmrd_clear_logs" class="button button-secondary" value="Clear All Logs">
                    </form>
                </div>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>Date & Time</th>
                            <th>Activity</th>
                            <th>Schedule</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $logs = get_option('dmmrd_logs', []);
                        if (empty($logs)) : ?>
                            <tr><td colspan="3" style="text-align:center;">No logs found.</td></tr>
                        <?php else : 
                            foreach (array_slice(array_reverse($logs), 0, 20) as $log) : ?>
                            <tr>
                                <td><?php echo esc_html(isset($log['time']) ? $log['time'] : ''); ?></td>
                                <td><strong><?php echo esc_html(isset($log['message']) ? $log['message'] : ''); ?></strong></td>
                                <td><?php echo esc_html(dmmrd_format_log_schedule_for_display($log)); ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div id="settings-section" class="tab-content active">
            <form method="post" action="options.php">
                <?php settings_fields('dmmrd_settings_group'); ?>

                <h2 class="nav-tab-wrapper sub-tabs" style="border-bottom:none; margin-top:10px;">
                    <a href="#general-tab" class="nav-tab nav-tab-active">General</a>
                    <a href="#advanced-tab" class="nav-tab">Advanced & Schedule</a>
                </h2>

                <div id="general-tab" class="sub-tab-content active">
                    <div class="dmmrd-card">
                        <h2>Maintenance Controls</h2>
                        <table class="form-table">
                            <tr>
                                <th scope="row">Master Switch</th>
                                <td>
                                    <label>
                                        <input type="hidden" name="dmmrd_enable_mode" value="0">
                                        <input type="checkbox" id="dmmrd_toggle_status" name="dmmrd_enable_mode" value="1" <?php checked(get_option('dmmrd_enable_mode'), '1'); ?>>
                                        <strong>Enable Maintenance Mode</strong>
                                    </label>
                                </td>
                            </tr>
                            <tbody id="dmmrd-logic-rows">
                                <tr>
                                    <th scope="row">Who sees maintenance?</th>
                                    <td>
                                        <select name="dmmrd_mode_scope" class="regular-text">
                                            <option value="all" <?php selected(get_option('dmmrd_mode_scope'), 'all'); ?>>Everyone</option>
                                            <option value="loggedin" <?php selected(get_option('dmmrd_mode_scope'), 'loggedin'); ?>>Logged-In Only</option>
                                            <option value="loggedout" <?php selected(get_option('dmmrd_mode_scope'), 'loggedout'); ?>>Logged-Out Only</option>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">Where to apply?</th>
                                    <td>
                                        <label><input type="radio" name="dmmrd_target_type" value="site" <?php checked(get_option('dmmrd_target_type', 'site'), 'site'); ?>> Entire Website</label><br>
                                        <label><input type="radio" name="dmmrd_target_type" value="page" <?php checked(get_option('dmmrd_target_type'), 'page'); ?>> Specific Page</label><br>
                                        <label><input type="radio" name="dmmrd_target_type" value="url" <?php checked(get_option('dmmrd_target_type'), 'url'); ?>> URL Keyword</label>
                                    </td>
                                </tr>
                                <tr class="target-field page-field">
                                    <th scope="row">Select Target Page</th>
                                    <td>
                                    <?php 
                                    wp_dropdown_pages([
                                        'name' => 'dmmrd_custom_page_id',
                                        'selected' => esc_attr(get_option('dmmrd_custom_page_id')),
                                        'show_option_none' => '-- Select Page --'
                                    ]); 
                                    ?>
                                    </td>                
                                </tr>
                               <tr class="target-field url-field">
                                <th scope="row">URL Keyword</th>
                                <td>
                                    <input type="text" name="dmmrd_url_keyword" 
                                    value="<?php echo esc_attr(get_option('dmmrd_url_keyword')); ?>" 
                                    class="regular-text" placeholder="e.g. checkout">

                                    <p class="description" style="margin-top:5px;">
                                        Example: <code>checkout</code> → works on <code>yourwebsite.com/checkout</code><br>
                                        Example: <code>cart</code> → works on <code>yourwebsite.com/cart</code>
                                    </p>
                                </td>
                            </tr>
                            </tbody>
                        </table>
                    </div>

                    <div id="content-settings-card" class="dmmrd-card">
                        <table class="form-table">
                            <tr>
                            <th scope="row">Enable Custom Message</th>
                            <td>
                                <label>
                                    <input type="hidden" name="dmmrd_enable_custom_msg" value="0">
                                    <input type="checkbox" id="dmmrd_enable_custom_msg" name="dmmrd_enable_custom_msg" value="1"
                                    <?php checked(get_option('dmmrd_enable_custom_msg'), 1); ?>>
                                    Enable Custom Content
                                </label>
                            </td>
                        </tr>
                           <tr class="dmmrd-custom-message-row">
                                <th scope="row">Custom Message</th>
                                <td>
                                    <?php
                                    $content = wp_kses_post(get_option('dmmrd_custom_message'));

                                    wp_editor(
                                        $content,
                                        'dmmrd_custom_message',
                                        array(
                                            'textarea_name' => 'dmmrd_custom_message',
                                            'media_buttons' => true,
                                            'textarea_rows' => 8,
                                            'teeny'         => false,
                                            'quicktags'     => true,
                                        )
                                    );
                                    ?>
                                </td>
                            </tr>
                            
                            <tr>
                            <th scope="row">Enable Custom Page</th>
                            <td>
                                <label>
                                    <input type="hidden" name="dmmrd_enable_custom_page" value="0">
                                    <input type="checkbox" id="dmmrd_enable_custom_page" name="dmmrd_enable_custom_page" value="1"
                                    <?php checked(get_option('dmmrd_enable_custom_page'), 1); ?>>
                                    Enable Custom Page Display
                                </label>
                            </td>
                        </tr>

                        <tr class="dmmrd-custom-page-row">
                            <th scope="row">Select Page to Show</th>
                            <td>
                                <?php 
                                wp_dropdown_pages([
                                    'name' => 'dmmrd_custom_display_page',
                                    'selected' => esc_attr(get_option('dmmrd_custom_display_page')),
                                    'show_option_none' => '-- Select Page --'
                                ]); 
                                ?>
                                <p class="description">
                                    Maintenance mode ke time ye page frontend par show hoga.
                                </p>
                            </td>
                        </tr>
                        </table>
                        
                    </div>
                    
                </div>

                <div id="advanced-tab" class="sub-tab-content">
                    <div class="dmmrd-card">
                        <h2>Scheduling</h2>
                        <table class="form-table">
                             
                            <tr>
                                <th scope="row">Enable Scheduling</th>
                                <td>
                                    <label>
                                        <input type="hidden" name="dmmrd_schedule_enable" value="0">
                                        <input type="checkbox" id="dmmrd_schedule_enable" name="dmmrd_schedule_enable" value="1"
                                        <?php checked(get_option('dmmrd_schedule_enable'), 1); ?>>
                                        Enable Schedule System
                                    </label>
                                </td>
                            </tr>
                            <tbody class="schedule-wrapper">
                            <tr>
                                <th scope="row">Activation Type</th>
                                <td>
                                    <label><input type="radio" name="dmmrd_maintenance_type" value="alltime" <?php checked(get_option('dmmrd_maintenance_type', 'alltime'), 'alltime'); ?>> Always ON</label> &nbsp;
                                    <label><input type="radio" name="dmmrd_maintenance_type" value="schedule" <?php checked(get_option('dmmrd_maintenance_type'), 'schedule'); ?>> Timed Schedule</label>
                                </td>
                            </tr>
                            <tr class="schedule-fields">
                                <th scope="row">Start Date/Time</th>
                                <td><input type="datetime-local" name="dmmrd_start_time" value="<?php echo esc_attr(get_option('dmmrd_start_time')); ?>" class="regular-text"></td>
                            </tr>
                            <tr class="schedule-fields">
                                <th scope="row">End Date/Time</th>
                                <td><input type="datetime-local" name="dmmrd_end_time" value="<?php echo esc_attr(get_option('dmmrd_end_time')); ?>" class="regular-text"></td>
                            </tr>
                                
                          </tbody>
                              <tr>
                                <th scope="row">Enable Repeat Mode</th>
                                <td>
                                    <label>
                                        <input type="hidden" name="dmmrd_repeat_enable" value="0">
                                        <input type="checkbox" id="dmmrd_repeat_enable" name="dmmrd_repeat_enable" value="1"
                                        <?php checked(get_option('dmmrd_repeat_enable'), 1); ?>>
                                        Enable Recurring Schedule
                                    </label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Repeat Mode</th>
                                <td>
                                    <select name="dmmrd_repeat_type" id="dmmrd_repeat_type">
                                        <option value="">None</option>
                                        <option value="daily" <?php selected(get_option('dmmrd_repeat_type'),'daily'); ?>>Everyday</option>
                                        <option value="weekend" <?php selected(get_option('dmmrd_repeat_type'),'weekend'); ?>>Weekend</option>
                                        <option value="custom" <?php selected(get_option('dmmrd_repeat_type'),'custom'); ?>>Custom Days</option>
                                    </select>
                                </td>
                            </tr>

                        <tr class="repeat-days" style="display:none;">
                            <th>Select Days</th>
                            <td>
                                <?php 
                                $days = ['sun','mon','tue','wed','thu','fri','sat'];
                                $saved = (array)get_option('dmmrd_repeat_days');
                                foreach($days as $day){ ?>
                                    <label style="margin-right:10px;">
                                        <input type="checkbox" name="dmmrd_repeat_days[]" value="<?php echo esc_attr($day); ?>"
                                        <?php checked(in_array($day,$saved)); ?>>
                                        <?php echo esc_html(ucfirst($day)); ?>
                                    </label>
                                <?php } ?>
                            </td>
                        </tr>

                        <tr class="repeat-time" style="display:none;">
                            <th>Daily Time</th>
                            <td>
                                <input type="time" name="dmmrd_daily_start"  value="<?php echo esc_attr(get_option('dmmrd_daily_start')); ?>">

                                to

                                <input type="time" name="dmmrd_daily_end"  value="<?php echo esc_attr(get_option('dmmrd_daily_end')); ?>">
                            </td>
                        </tr>
                        
                        </table>
                    </div>
                <div class="dmmrd-card">
                    <h2>Advanced Settings</h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row">Advanced Mode</th>
                            <td>
                                <label>
                                    <input type="hidden" name="dmmrd_advanced_mode" value="0">
                                    <input type="checkbox" name="dmmrd_advanced_mode" value="1" <?php checked(get_option('dmmrd_advanced_mode', 1), 1); ?>>
                                    <strong>Enable Error Logging</strong>
                                </label>
                                <p class="description">If enabled, errors will be recorded in Activity Logs.</p>
                            </td>
                        </tr>

                        <tr>
                <th scope="row">Auto Maintenance on Error</th>
                <td>
                    <label>
                        <input type="hidden" name="dmmrd_auto_maintenance_on_error" value="0">
                        <input type="checkbox" name="dmmrd_auto_maintenance_on_error" value="1"
                        <?php checked(get_option('dmmrd_auto_maintenance_on_error'), 1); ?>>
                        <strong>Enable Auto Maintenance on Critical Error</strong>
                    </label>
                    <p class="description">
                        Agar site me fatal error aaye to automatically maintenance mode ON ho jayega.
                    </p>
                </td>
            </tr>
                    </table>
                </div>
            </div>
                <div style="margin-top:20px;">
                    <?php submit_button('Save All Settings', 'primary large'); ?>
                </div>
            </form>
        </div>
    </div>

  <script type="text/javascript">
jQuery(document).ready(function($) {

    $('.nav-tab-wrapper a').on('click', function(e) {
        e.preventDefault();
        var target = $(this).attr('href');
        $(this).addClass('nav-tab-active').siblings().removeClass('nav-tab-active');
        
        if($(this).parent().hasClass('main-tabs')) {
            $('.tab-content').removeClass('active').hide();
            $(target).addClass('active').fadeIn();
        } else {
            $('.sub-tab-content').removeClass('active').hide();
            $(target).addClass('active').fadeIn();
        }
    });

    function refreshUI() {

        var isEnabled = $('#dmmrd_toggle_status').is(':checked');
        $('#dmmrd-logic-rows, #content-settings-card').toggle(isEnabled);

        
        var target = $('input[name="dmmrd_target_type"]:checked').val();
        $('.target-field').hide();
        if(target === 'page') $('.page-field').show();
        if(target === 'url') $('.url-field').show();

        var customMsgEnabled = $('#dmmrd_enable_custom_msg').is(':checked');
        $('.dmmrd-custom-message-row').toggle(customMsgEnabled);

        var mType = $('input[name="dmmrd_maintenance_type"]:checked').val();
        $('.schedule-fields').toggle(mType === 'schedule');
            var scheduleEnabled = $('#dmmrd_schedule_enable').is(':checked');

            $('.schedule-wrapper').toggle(scheduleEnabled);
        
       var repeatEnabled = $('#dmmrd_repeat_enable').is(':checked');
        var repeatType = $('#dmmrd_repeat_type').val();

        $('#dmmrd_repeat_type').closest('tr').toggle(repeatEnabled);

        $('#dmmrd_repeat_type').prop('disabled', !repeatEnabled);

        var customPageEnabled = $('#dmmrd_enable_custom_page').is(':checked');
        $('.dmmrd-custom-page-row').toggle(customPageEnabled);
        
        $('.repeat-days').hide();
        $('.repeat-time').hide();
        
        if (repeatEnabled) {

            if (repeatType === 'daily' || repeatType === 'weekend') {
                $('.repeat-time').fadeIn(150);
            }

            if (repeatType === 'custom') {
                $('.repeat-days').fadeIn(150);
                $('.repeat-time').fadeIn(150);
            }
        }
    }

    $('#dmmrd_toggle_status').on('change', refreshUI);
    $('input[name="dmmrd_target_type"]').on('change', refreshUI);
    $('input[name="dmmrd_maintenance_type"]').on('change', refreshUI);
    $('#dmmrd_repeat_type').on('change', refreshUI);
    $('#dmmrd_repeat_enable').on('change', refreshUI); 
    $('#dmmrd_schedule_enable').on('change', refreshUI);
    $('#dmmrd_enable_custom_msg').on('change', refreshUI);
    $('#dmmrd_enable_custom_page').on('change', refreshUI);
    refreshUI();

    var frame;
    $('#upload_img_btn').on('click', function(e) {
        e.preventDefault();
        if (frame) { frame.open(); return; }

        frame = wp.media({
            title: 'Select Image',
            multiple: false
        });

        frame.on('select', function() {
            var attachment = frame.state().get('selection').first().toJSON();
            $('#dmmrd_custom_image_url').val(attachment.url);
            $('#dmmrd-image-preview').attr('src', attachment.url).show();
        });

        frame.open();
    });

    $('#remove_img_btn').on('click', function() {
        $('#dmmrd_custom_image_url').val('');
        $('#dmmrd-image-preview').hide();
    });

});

</script>
    <?php
}