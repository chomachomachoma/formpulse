<?php
/**
 * Central bootstrap: wires all WordPress + Gravity Forms hooks.
 *
 * @package FormPulse
 */

namespace FormPulse;

/**
 * Main plugin orchestrator. Instantiated on `plugins_loaded` once GF is confirmed active.
 */
class Plugin {

	/**
	 * Register all hooks for the plugin's subsystems.
	 *
	 * @return void
	 */
	public function register() {
		load_plugin_textdomain( 'formpulse', false, dirname( plugin_basename( FORMPULSE_FILE ) ) . '/languages' );

		// Subsystems are wired here as each phase is built.
	}
}
