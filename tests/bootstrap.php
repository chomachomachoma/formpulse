<?php
/**
 * PHPUnit bootstrap for FormPulse.
 *
 * Loads the Composer autoloader and defines the minimal set of WordPress
 * function/constant stubs the unit-tested classes touch. The plugin's main
 * file is intentionally NOT loaded (no WordPress runtime here).
 *
 * @package FormPulse
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

// Plugin path constant used by a couple of classes.
if ( ! defined( 'FORMPULSE_PATH' ) ) {
	define( 'FORMPULSE_PATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'FORMPULSE_VERSION' ) ) {
	define( 'FORMPULSE_VERSION', 'test' );
}

// Common WP time constants.
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

// Test-controllable option store.
$GLOBALS['fp_test_options'] = array();

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key, $default = false ) {
		return array_key_exists( $key, $GLOBALS['fp_test_options'] ) ? $GLOBALS['fp_test_options'][ $key ] : $default;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type = 'mysql' ) {
		if ( 'mysql' === $type ) {
			return gmdate( 'Y-m-d H:i:s' );
		}
		return gmdate( $type );
	}
}

if ( ! function_exists( 'wp_generate_password' ) ) {
	function wp_generate_password( $length = 12, $special_chars = true, $extra = false ) {
		$chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
		$out   = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$out .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
		}
		return $out;
	}
}

if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $email ) {
		return trim( (string) $email );
	}
}

if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) {
		return (bool) filter_var( $email, FILTER_VALIDATE_EMAIL );
	}
}

/**
 * Minimal $wpdb stand-in exposing just the properties Schema needs.
 */
if ( ! class_exists( 'FP_Test_WPDB' ) ) {
	class FP_Test_WPDB {
		public $prefix = 'wp_';

		public function get_charset_collate() {
			return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci';
		}
	}
}

if ( ! isset( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb'] = new FP_Test_WPDB();
}
