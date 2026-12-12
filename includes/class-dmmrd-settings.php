<?php
/**
 * Settings schema, storage and sanitization.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * All plugin settings live in one array option so they can be exported and imported as a unit.
 */
class DMMRD_Settings {

	const OPTION = 'dmmrd_settings';

	/**
	 * Cached merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Field schema: key => type, default, tab and type-specific options.
	 *
	 * Text defaults are empty on purpose; translated fallbacks are applied when the page is rendered,
	 * so this method never calls translation functions (it can run before `init`).
	 *
	 * @return array
	 */
	public static function fields() {
		return array(
			// General.
			'enabled'           => array( 'type' => 'bool', 'default' => 0, 'tab' => 'general' ),
			'audience'          => array( 'type' => 'choice', 'default' => 'all', 'tab' => 'general', 'choices' => array( 'all', 'guests', 'loggedin' ) ),
			'target'            => array( 'type' => 'choice', 'default' => 'site', 'tab' => 'general', 'choices' => array( 'site', 'pages', 'urls' ) ),
			'target_pages'      => array( 'type' => 'ids', 'default' => array(), 'tab' => 'general' ),
			'target_urls'       => array( 'type' => 'lines', 'default' => '', 'tab' => 'general' ),
			'content_source'    => array( 'type' => 'choice', 'default' => 'builtin', 'tab' => 'general', 'choices' => array( 'builtin', 'page' ) ),
			'display_page'      => array( 'type' => 'int', 'default' => 0, 'tab' => 'general', 'min' => 0, 'max' => PHP_INT_MAX ),

			// Schedule.
			'activation'        => array( 'type' => 'choice', 'default' => 'always', 'tab' => 'schedule', 'choices' => array( 'always', 'window', 'recurring' ) ),
			'window_start'      => array( 'type' => 'datetime', 'default' => '', 'tab' => 'schedule' ),
			'window_end'        => array( 'type' => 'datetime', 'default' => '', 'tab' => 'schedule' ),
			'recurring_days'    => array( 'type' => 'days', 'default' => array(), 'tab' => 'schedule' ),
			'recurring_start'   => array( 'type' => 'time', 'default' => '', 'tab' => 'schedule' ),
			'recurring_end'     => array( 'type' => 'time', 'default' => '', 'tab' => 'schedule' ),

			// Access.
			'bypass_roles'      => array( 'type' => 'roles', 'default' => array( 'administrator' ), 'tab' => 'access' ),
			'ip_whitelist'      => array( 'type' => 'ips', 'default' => '', 'tab' => 'access' ),
			'trust_proxy'       => array( 'type' => 'bool', 'default' => 0, 'tab' => 'access' ),
			'preview_enabled'   => array( 'type' => 'bool', 'default' => 0, 'tab' => 'access' ),
			'preview_days'      => array( 'type' => 'int', 'default' => 7, 'tab' => 'access', 'min' => 1, 'max' => 365 ),
			'admin_bar'         => array( 'type' => 'bool', 'default' => 1, 'tab' => 'access' ),

			// Design.
			'layout'            => array( 'type' => 'choice', 'default' => 'centered', 'tab' => 'design', 'choices' => array( 'centered', 'split', 'minimal' ) ),
			'logo'              => array( 'type' => 'url', 'default' => '', 'tab' => 'design' ),
			'logo_width'        => array( 'type' => 'int', 'default' => 160, 'tab' => 'design', 'min' => 40, 'max' => 600 ),
			'heading'           => array( 'type' => 'text', 'default' => '', 'tab' => 'design' ),
			'message'           => array( 'type' => 'html', 'default' => '', 'tab' => 'design' ),
			'image'             => array( 'type' => 'url', 'default' => '', 'tab' => 'design' ),
			'bg_type'           => array( 'type' => 'choice', 'default' => 'gradient', 'tab' => 'design', 'choices' => array( 'color', 'gradient', 'image' ) ),
			'bg_color'          => array( 'type' => 'color', 'default' => '#f0f4ff', 'tab' => 'design' ),
			'bg_color_2'        => array( 'type' => 'color', 'default' => '#dbe4ff', 'tab' => 'design' ),
			'bg_image'          => array( 'type' => 'url', 'default' => '', 'tab' => 'design' ),
			'overlay'           => array( 'type' => 'int', 'default' => 40, 'tab' => 'design', 'min' => 0, 'max' => 90 ),
			'card_color'        => array( 'type' => 'color', 'default' => '#ffffff', 'tab' => 'design' ),
			'text_color'        => array( 'type' => 'color', 'default' => '#50575e', 'tab' => 'design' ),
			'heading_color'     => array( 'type' => 'color', 'default' => '#1d2327', 'tab' => 'design' ),
			'accent_color'      => array( 'type' => 'color', 'default' => '#2271b1', 'tab' => 'design' ),
			'font'              => array( 'type' => 'choice', 'default' => 'system', 'tab' => 'design', 'choices' => array( 'system', 'serif', 'rounded', 'mono' ) ),
			'countdown_enabled' => array( 'type' => 'bool', 'default' => 0, 'tab' => 'design' ),
			'countdown_label'   => array( 'type' => 'text', 'default' => '', 'tab' => 'design' ),
			'countdown_target'  => array( 'type' => 'datetime', 'default' => '', 'tab' => 'design' ),
			'countdown_reload'  => array( 'type' => 'bool', 'default' => 1, 'tab' => 'design' ),
			'custom_css'        => array( 'type' => 'css', 'default' => '', 'tab' => 'design' ),

			// Engagement.
			'signup_enabled'    => array( 'type' => 'bool', 'default' => 0, 'tab' => 'engagement' ),
			'signup_heading'    => array( 'type' => 'text', 'default' => '', 'tab' => 'engagement' ),
			'signup_button'     => array( 'type' => 'text', 'default' => '', 'tab' => 'engagement' ),
			'signup_success'    => array( 'type' => 'text', 'default' => '', 'tab' => 'engagement' ),
			'signup_consent'    => array( 'type' => 'text', 'default' => '', 'tab' => 'engagement' ),
			'social_facebook'   => array( 'type' => 'url', 'default' => '', 'tab' => 'engagement' ),
			'social_x'          => array( 'type' => 'url', 'default' => '', 'tab' => 'engagement' ),
			'social_instagram'  => array( 'type' => 'url', 'default' => '', 'tab' => 'engagement' ),
			'social_linkedin'   => array( 'type' => 'url', 'default' => '', 'tab' => 'engagement' ),
			'social_youtube'    => array( 'type' => 'url', 'default' => '', 'tab' => 'engagement' ),
			'social_pinterest'  => array( 'type' => 'url', 'default' => '', 'tab' => 'engagement' ),
			'social_whatsapp'   => array( 'type' => 'url', 'default' => '', 'tab' => 'engagement' ),
			'social_website'    => array( 'type' => 'url', 'default' => '', 'tab' => 'engagement' ),
			'social_email'      => array( 'type' => 'email', 'default' => '', 'tab' => 'engagement' ),

			// SEO.
			'seo_title'         => array( 'type' => 'text', 'default' => '', 'tab' => 'seo' ),
			'seo_description'   => array( 'type' => 'textarea', 'default' => '', 'tab' => 'seo' ),
			'noindex'           => array( 'type' => 'bool', 'default' => 0, 'tab' => 'seo' ),
			'retry_after'       => array( 'type' => 'int', 'default' => 60, 'tab' => 'seo', 'min' => 1, 'max' => 10080 ),

			// Alerts and error protection.
			'notify_enabled'    => array( 'type' => 'bool', 'default' => 0, 'tab' => 'alerts' ),
			'notify_emails'     => array( 'type' => 'emails', 'default' => '', 'tab' => 'alerts' ),
			'notify_on_change'  => array( 'type' => 'bool', 'default' => 1, 'tab' => 'alerts' ),
			'notify_on_error'   => array( 'type' => 'bool', 'default' => 1, 'tab' => 'alerts' ),
			'log_errors'        => array( 'type' => 'bool', 'default' => 1, 'tab' => 'alerts' ),
			// What visitors see on a fatal error: WordPress's error screen, the maintenance page for that visit, or
			// the maintenance page with the whole site locked in maintenance until an administrator turns it off.
			'error_page'        => array( 'type' => 'choice', 'default' => 'off', 'tab' => 'alerts', 'choices' => array( 'off', 'page', 'lock' ) ),
			// Install wp-content/php-error.php and db-error.php so errors that happen before this plugin loads are covered too.
			'error_dropins'     => array( 'type' => 'bool', 'default' => 1, 'tab' => 'alerts' ),
			'error_heading'     => array( 'type' => 'text', 'default' => '', 'tab' => 'alerts' ),
			'error_message'     => array( 'type' => 'textarea', 'default' => '', 'tab' => 'alerts' ),
		);
	}

	/**
	 * Map settings saved or exported by 3.0.x to the current keys.
	 *
	 * 3.0.x had one on/off option, `auto_on_error`, which always locked the site.
	 *
	 * @param array $values Saved or imported values.
	 * @return array
	 */
	public static function upgrade_legacy( array $values ) {
		if ( array_key_exists( 'auto_on_error', $values ) ) {
			if ( ! array_key_exists( 'error_page', $values ) ) {
				$values['error_page'] = empty( $values['auto_on_error'] ) ? 'off' : 'lock';
			}
			unset( $values['auto_on_error'] );
		}
		return $values;
	}

	/**
	 * Default values for every field.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array();
		foreach ( self::fields() as $key => $field ) {
			$defaults[ $key ] = $field['default'];
		}
		return $defaults;
	}

	/**
	 * Saved settings merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), self::upgrade_legacy( is_array( $saved ) ? $saved : array() ) );
		}
		return self::$cache;
	}

	/**
	 * Single setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Persist an already sanitized settings array.
	 *
	 * @param array $settings Sanitized settings.
	 */
	public static function save( array $settings ) {
		$clean = array_intersect_key( $settings, self::fields() );
		update_option( self::OPTION, $clean, true );
		self::$cache = null;
	}

	/**
	 * Update a few keys at once (values are sanitized).
	 *
	 * @param array $changes Key => raw value.
	 */
	public static function update( array $changes ) {
		$settings = self::all();
		foreach ( $changes as $key => $value ) {
			if ( isset( self::fields()[ $key ] ) ) {
				$settings[ $key ] = self::sanitize_value( $key, $value, $settings[ $key ] );
			}
		}
		self::save( $settings );
	}

	/**
	 * Sanitize raw input into a complete settings array.
	 *
	 * When $tab is given (a settings form submit), only the fields of that tab are taken from $input and a
	 * missing checkbox or multi-select means "nothing selected". Without $tab (import, migration), keys missing
	 * from $input keep their current value.
	 *
	 * @param array       $input Raw input.
	 * @param string|null $tab   Settings tab that was submitted.
	 * @return array
	 */
	public static function sanitize( array $input, $tab = null ) {
		$current = self::all();
		$output  = $current;
		$input   = self::upgrade_legacy( $input ); // Settings files exported by 3.0.x.

		foreach ( self::fields() as $key => $field ) {
			if ( $tab && $field['tab'] !== $tab ) {
				continue;
			}

			if ( array_key_exists( $key, $input ) ) {
				$output[ $key ] = self::sanitize_value( $key, $input[ $key ], $current[ $key ] );
			} elseif ( $tab && in_array( $field['type'], array( 'bool', 'ids', 'days', 'roles' ), true ) ) {
				$output[ $key ] = 'bool' === $field['type'] ? 0 : array();
			}
		}

		return $output;
	}

	/**
	 * Sanitize one value according to its field type.
	 *
	 * @param string $key     Field key.
	 * @param mixed  $value   Raw value.
	 * @param mixed  $current Current value, used where a value cannot be accepted.
	 * @return mixed
	 */
	public static function sanitize_value( $key, $value, $current = null ) {
		$fields = self::fields();
		if ( ! isset( $fields[ $key ] ) ) {
			return null;
		}
		$field = $fields[ $key ];

		switch ( $field['type'] ) {
			case 'bool':
				return empty( $value ) ? 0 : 1;

			case 'choice':
				$value = is_scalar( $value ) ? (string) $value : '';
				return in_array( $value, $field['choices'], true ) ? $value : $field['default'];

			case 'int':
				$value = is_numeric( $value ) ? (int) $value : (int) $field['default'];
				return max( $field['min'], min( $field['max'], $value ) );

			case 'ids':
				$ids = array_filter( array_map( 'absint', (array) $value ) );
				return array_values( array_unique( $ids ) );

			case 'days':
				$allowed = array( 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' );
				$days    = array_map( 'strtolower', array_map( 'strval', (array) $value ) );
				return array_values( array_intersect( $allowed, $days ) );

			case 'roles':
				$roles = function_exists( 'wp_roles' ) ? array_keys( wp_roles()->roles ) : array( 'administrator' );
				return array_values( array_intersect( array_map( 'strval', (array) $value ), $roles ) );

			case 'datetime':
				$value = is_scalar( $value ) ? trim( (string) $value ) : '';
				// Browsers may submit seconds; keep minutes only.
				if ( preg_match( '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2})(:\d{2})?$/', $value, $m ) ) {
					return $m[1];
				}
				return '';

			case 'time':
				$value = is_scalar( $value ) ? trim( (string) $value ) : '';
				if ( preg_match( '/^([01]\d|2[0-3]):([0-5]\d)/', $value, $m ) ) {
					return $m[1] . ':' . $m[2];
				}
				return '';

			case 'lines':
				return self::clean_lines( $value );

			case 'ips':
				$lines = array_filter(
					explode( "\n", self::clean_lines( $value ) ),
					array( 'DMMRD_Access', 'is_valid_ip_rule' )
				);
				return implode( "\n", $lines );

			case 'url':
				return esc_url_raw( is_scalar( $value ) ? trim( (string) $value ) : '' );

			case 'email':
				$email = sanitize_email( is_scalar( $value ) ? (string) $value : '' );
				return is_email( $email ) ? $email : '';

			case 'emails':
				$parts  = preg_split( '/[\s,;]+/', is_scalar( $value ) ? (string) $value : '' );
				$emails = array();
				foreach ( (array) $parts as $part ) {
					$email = sanitize_email( $part );
					if ( $email && is_email( $email ) ) {
						$emails[] = $email;
					}
				}
				return implode( ', ', array_unique( $emails ) );

			case 'color':
				$color = sanitize_hex_color( is_scalar( $value ) ? trim( (string) $value ) : '' );
				return $color ? $color : $field['default'];

			case 'html':
				return wp_kses_post( is_scalar( $value ) ? (string) $value : '' );

			case 'css':
				// Only users who may post unfiltered HTML can change custom CSS.
				if ( ! current_user_can( 'unfiltered_html' ) ) {
					return null === $current ? '' : $current;
				}
				return trim( wp_strip_all_tags( is_scalar( $value ) ? (string) $value : '' ) );

			case 'textarea':
				return sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' );

			case 'text':
			default:
				return sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		}
	}

	/**
	 * Normalize a multi-line text value: trimmed, no empty lines, no duplicates.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function clean_lines( $value ) {
		$value = sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' );
		$lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $value ) ), 'strlen' );
		return implode( "\n", array_unique( $lines ) );
	}

	/**
	 * Settings that are safe to export (everything in the schema).
	 *
	 * @return array
	 */
	public static function export() {
		return array_intersect_key( self::all(), self::fields() );
	}

	/**
	 * Clear the in-memory cache (after direct option changes).
	 */
	public static function flush() {
		self::$cache = null;
	}
}
