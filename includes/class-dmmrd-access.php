<?php
/**
 * Who can bypass maintenance mode.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * Role, IP and secret-link based access to the live site during maintenance.
 */
class DMMRD_Access {

	const COOKIE       = 'dmmrd_preview';
	const TOKEN_OPTION = 'dmmrd_preview_token';
	const QUERY_ARG    = 'dmmrd_preview';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_handle_preview_link' ), 1 );
	}

	/**
	 * Whether the current visitor may see the live site.
	 *
	 * @param array|null $settings Settings.
	 * @return bool
	 */
	public static function can_bypass( $settings = null ) {
		$settings = $settings ? $settings : DMMRD_Settings::all();
		$allowed  = false;

		if ( is_user_logged_in() ) {
			$user  = wp_get_current_user();
			$roles = (array) $settings['bypass_roles'];
			if ( array_intersect( (array) $user->roles, $roles ) ) {
				$allowed = true;
			} elseif ( is_multisite() && is_super_admin() && in_array( 'administrator', $roles, true ) ) {
				$allowed = true;
			}
		}

		if ( ! $allowed && '' !== $settings['ip_whitelist'] ) {
			$allowed = self::ip_is_whitelisted( self::client_ip( ! empty( $settings['trust_proxy'] ) ), $settings['ip_whitelist'] );
		}

		if ( ! $allowed && ! empty( $settings['preview_enabled'] ) ) {
			$allowed = self::has_valid_preview_cookie();
		}

		/**
		 * Filters whether the current visitor bypasses maintenance mode.
		 *
		 * @param bool  $allowed  Whether the visitor may see the live site.
		 * @param array $settings Plugin settings.
		 */
		return (bool) apply_filters( 'dmmrd_can_bypass', $allowed, $settings );
	}

	/**
	 * The visitor's IP address.
	 *
	 * Proxy headers can be forged by anyone, so they are only read when the site owner says the site sits behind a proxy.
	 *
	 * @param bool $trust_proxy Whether to read proxy headers.
	 * @return string
	 */
	public static function client_ip( $trust_proxy = false ) {
		$candidates = array();

		if ( $trust_proxy ) {
			foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ) as $header ) {
				if ( ! empty( $_SERVER[ $header ] ) ) {
					$value        = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
					$candidates[] = trim( explode( ',', $value )[0] );
				}
			}
		}

		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$candidates[] = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		foreach ( $candidates as $ip ) {
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}

		return '';
	}

	/**
	 * Whether an IP matches any whitelist line.
	 *
	 * @param string $ip        IP address.
	 * @param string $whitelist One rule per line.
	 * @return bool
	 */
	public static function ip_is_whitelisted( $ip, $whitelist ) {
		if ( ! $ip ) {
			return false;
		}
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $whitelist ) as $rule ) {
			if ( self::ip_matches( $ip, $rule ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a whitelist line is valid: an IP, a CIDR range or an IPv4 wildcard. Text after # is a comment.
	 *
	 * @param string $rule Rule.
	 * @return bool
	 */
	public static function is_valid_ip_rule( $rule ) {
		$rule = self::strip_comment( $rule );
		if ( '' === $rule ) {
			return false;
		}
		if ( false !== strpos( $rule, '*' ) ) {
			return (bool) preg_match( '/^(\d{1,3}|\*)(\.(\d{1,3}|\*)){3}$/', $rule );
		}
		if ( false !== strpos( $rule, '/' ) ) {
			list( $subnet, $bits ) = explode( '/', $rule, 2 );
			if ( ! filter_var( $subnet, FILTER_VALIDATE_IP ) || ! ctype_digit( $bits ) ) {
				return false;
			}
			$max = filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? 32 : 128;
			return (int) $bits <= $max;
		}
		return (bool) filter_var( $rule, FILTER_VALIDATE_IP );
	}

	/**
	 * Whether an IP matches one rule.
	 *
	 * @param string $ip   IP address.
	 * @param string $rule IP, CIDR range or IPv4 wildcard.
	 * @return bool
	 */
	public static function ip_matches( $ip, $rule ) {
		$rule = self::strip_comment( $rule );
		if ( ! self::is_valid_ip_rule( $rule ) || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		if ( false !== strpos( $rule, '*' ) ) {
			$pattern = '/^' . str_replace( '\*', '\d{1,3}', preg_quote( $rule, '/' ) ) . '$/';
			return (bool) preg_match( $pattern, $ip );
		}

		if ( false === strpos( $rule, '/' ) ) {
			return inet_pton( $ip ) === inet_pton( $rule );
		}

		list( $subnet, $bits ) = explode( '/', $rule, 2 );
		$ip_bin                = inet_pton( $ip );
		$subnet_bin            = inet_pton( $subnet );
		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}

		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		$rest  = $bits % 8;

		if ( $bytes && substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) ) {
			return false;
		}
		if ( $rest ) {
			$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
			return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $subnet_bin[ $bytes ] ) & $mask );
		}
		return true;
	}

	/**
	 * Remove a trailing "# comment" from a whitelist line.
	 *
	 * @param string $rule Rule.
	 * @return string
	 */
	private static function strip_comment( $rule ) {
		$rule = (string) $rule;
		$hash = strpos( $rule, '#' );
		if ( false !== $hash ) {
			$rule = substr( $rule, 0, $hash );
		}
		return trim( $rule );
	}

	/**
	 * The secret preview token, created on first use.
	 *
	 * @return string
	 */
	public static function token() {
		$token = get_option( self::TOKEN_OPTION );
		if ( ! is_string( $token ) || strlen( $token ) < 20 ) {
			$token = self::regenerate_token();
		}
		return $token;
	}

	/**
	 * Create a new token. Links and cookies made with the old one stop working.
	 *
	 * @return string
	 */
	public static function regenerate_token() {
		$token = wp_generate_password( 24, false, false );
		update_option( self::TOKEN_OPTION, $token, false );
		return $token;
	}

	/**
	 * The shareable preview link.
	 *
	 * @return string
	 */
	public static function preview_url() {
		return add_query_arg( self::QUERY_ARG, self::token(), home_url( '/' ) );
	}

	/**
	 * Cookie value derived from the token, so the token itself is never stored in the browser.
	 *
	 * @return string
	 */
	private static function cookie_value() {
		return hash_hmac( 'sha256', self::token(), wp_salt( 'auth' ) );
	}

	/**
	 * Whether the visitor carries a valid preview cookie.
	 *
	 * @return bool
	 */
	public static function has_valid_preview_cookie() {
		if ( empty( $_COOKIE[ self::COOKIE ] ) ) {
			return false;
		}
		$cookie = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		return hash_equals( self::cookie_value(), $cookie );
	}

	/**
	 * Exchange a valid preview link for a cookie, then redirect to the clean URL.
	 */
	public static function maybe_handle_preview_link() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The secret token is the credential; it is checked below.
		if ( empty( $_GET[ self::QUERY_ARG ] ) ) {
			return;
		}

		$settings = DMMRD_Settings::all();
		if ( empty( $settings['preview_enabled'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above.
		$given = sanitize_text_field( wp_unslash( $_GET[ self::QUERY_ARG ] ) );
		if ( ! hash_equals( self::token(), $given ) ) {
			return;
		}

		$expires = time() + DAY_IN_SECONDS * (int) $settings['preview_days'];
		setcookie( self::COOKIE, self::cookie_value(), $expires, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );

		nocache_headers();
		wp_safe_redirect( remove_query_arg( self::QUERY_ARG ) );
		exit;
	}
}
