<?php
/**
 * @wordpress-plugin
 * Plugin Name:       FormPulse
 * Plugin URI:        https://github.com/chomachomachoma/formpulse
 * Description:       Gravity Forms Analytics & Abandonment Recovery Suite — funnel analytics, field-level drop-off, and one-click abandonment recovery emails.
 * Version:           1.0.0
 * Requires at least: 6.8
 * Requires PHP:      8.1
 * Author:            Christopher Choma
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       formpulse
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Plugin constants.
define( 'FORMPULSE_VERSION', '1.0.0' );
define( 'FORMPULSE_FILE', __FILE__ );
define( 'FORMPULSE_PATH', plugin_dir_path( __FILE__ ) );
define( 'FORMPULSE_URL', plugin_dir_url( __FILE__ ) );

// Setup autoloader.
if ( file_exists( FORMPULSE_PATH . 'vendor/autoload.php' ) ) {
	require_once FORMPULSE_PATH . 'vendor/autoload.php';
} else {
	// Manual autoloading if Composer is not available.
	spl_autoload_register(
		function ( $class ) {
			// Check if the class is in our namespace.
			if ( strpos( $class, 'FormPulse\\' ) !== 0 ) {
				return;
			}

			// Remove namespace prefix.
			$class = str_replace( 'FormPulse\\', '', $class );

			// Convert namespace separator to directory separator.
			$class = str_replace( '\\', DIRECTORY_SEPARATOR, $class );

			// Build the file path.
			$file = FORMPULSE_PATH . 'src' . DIRECTORY_SEPARATOR . $class . '.php';

			// Include the file if it exists.
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	);
}

// Activation / deactivation hooks (must be registered at file scope).
register_activation_hook( __FILE__, array( 'FormPulse\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'FormPulse\\Deactivator', 'deactivate' ) );

/**
 * Bootstrap the plugin once all plugins are loaded.
 *
 * All Gravity Forms integration is guarded behind class_exists( 'GFForms' )
 * so the plugin fails gracefully if GF is inactive.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'GFForms' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-warning"><p>';
					echo esc_html__( 'FormPulse requires Gravity Forms to be installed and active.', 'formpulse' );
					echo '</p></div>';
				}
			);
			return;
		}

		( new FormPulse\Plugin() )->register();
	}
);
