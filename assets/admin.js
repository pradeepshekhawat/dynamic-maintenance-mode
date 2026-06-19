jQuery(document).ready(function ($) {

    
    function dmmrd_toggle_settings_fields() {
    
        var targetType = $('input[name="dmmrd_target_type"]:checked').val();
        
      
        $('.page-field, .url-keyword-field').hide();
        
        
        if (targetType === 'page') {
            $('.page-field').show();
        } else if (targetType === 'url') {
            $('.url-keyword-field').show();
        }

        
        var maintenanceType = $('input[name="dmmrd_maintenance_type"]:checked').val();
        
        
        if (maintenanceType === 'schedule') {
            $('.schedule-fields').show();
        } else {
            $('.schedule-fields').hide();
        }
    }

    dmmrd_toggle_settings_fields();

    $('input[name="dmmrd_target_type"], input[name="dmmrd_maintenance_type"]').on('change', function() {
        dmmrd_toggle_settings_fields();
    });

});