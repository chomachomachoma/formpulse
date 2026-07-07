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

		// Custom cron cadence used by the abandonment scanner.
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );

		$repo = new \FormPulse\Database\Repository();

		// Frontend tracking injection.
		$tracker = new \FormPulse\Tracking\Tracker();
		add_filter( 'gform_pre_render', array( $tracker, 'maybe_enqueue' ) );

		// Recovery: repopulate from ?fp_token on render.
		$repopulator = new \FormPulse\Recovery\RePopulator( $repo );
		add_filter( 'gform_pre_render', array( $repopulator, 'maybe_repopulate' ) );

		// Finalize: link created entries back to their session.
		$finalizer = new \FormPulse\Finalizer( $repo );
		add_action( 'gform_entry_created', array( $finalizer, 'finalize' ), 10, 2 );

		// Abandonment recovery cron.
		$abandonment = new \FormPulse\Recovery\AbandonmentService( $repo, new \FormPulse\Recovery\Mailer( $repo ) );
		add_action( \FormPulse\Activator::CRON_SCAN, array( $abandonment, 'run' ) );

		// REST API (ingest + stats).
		$rest = new \FormPulse\Rest\RestRoutes( $repo, new \FormPulse\Analytics\FunnelService( $repo ) );
		add_action( 'rest_api_init', array( $rest, 'register_routes' ) );

		// Aggregation cron: roll raw events into daily/field rollups + prune.
		$aggregator = new \FormPulse\Analytics\Aggregator();
		add_action( \FormPulse\Activator::CRON_AGGREGATE, array( $aggregator, 'run' ) );

		// Admin dashboard under Forms → Analytics.
		if ( is_admin() ) {
			$dashboard = new \FormPulse\Admin\DashboardPage();
			add_filter( 'gform_addon_navigation', array( $dashboard, 'add_menu' ) );

			$assets = new \FormPulse\Admin\Assets( $dashboard );
			add_action( 'admin_enqueue_scripts', array( $assets, 'enqueue' ) );
		}

		// Subsystems are wired here as each phase is built.
	}

	/**
	 * Register the 15-minute cron interval used by the abandonment scan.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function add_cron_schedules( $schedules ) {
		if ( ! isset( $schedules['formpulse_fifteen_min'] ) ) {
			$schedules['formpulse_fifteen_min'] = array(
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every 15 Minutes (FormPulse)', 'formpulse' ),
			);
		}
		return $schedules;
	}
}
