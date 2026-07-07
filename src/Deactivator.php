<?php
/**
 * Deactivation: clear scheduled cron events. Tables/options are preserved
 * (removed only on uninstall).
 *
 * @package FormPulse
 */

namespace FormPulse;

/**
 * Runs on register_deactivation_hook.
 */
class Deactivator {

	/**
	 * Clear FormPulse cron events.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( Activator::CRON_AGGREGATE );
		wp_clear_scheduled_hook( Activator::CRON_SCAN );
	}
}
