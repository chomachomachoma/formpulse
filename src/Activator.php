<?php
/**
 * Activation: create tables, seed default options, schedule cron.
 *
 * @package FormPulse
 */

namespace FormPulse;

use FormPulse\Database\Schema;

/**
 * Runs on register_activation_hook. Must be self-contained (autoloader is
 * available, but GF may not be — keep this free of GF calls).
 */
class Activator {

	/**
	 * Cron hook: roll raw events into aggregates + prune. Hourly.
	 */
	const CRON_AGGREGATE = 'formpulse_aggregate_daily';

	/**
	 * Cron hook: scan for abandoned partials + send recovery emails. Every 15 min.
	 */
	const CRON_SCAN = 'formpulse_scan_abandoned';

	/**
	 * Option key for plugin settings.
	 */
	const OPT_SETTINGS = 'formpulse_settings';

	/**
	 * Option key for the stored schema version.
	 */
	const OPT_VERSION = 'formpulse_version';

	/**
	 * Perform activation.
	 *
	 * @return void
	 */
	public static function activate() {
		Schema::create_all();
		self::seed_options();
		self::schedule_cron();

		update_option( self::OPT_VERSION, FORMPULSE_VERSION );
	}

	/**
	 * Default settings, only written if absent (preserves user config on reactivation).
	 *
	 * @return void
	 */
	public static function seed_options() {
		if ( false === get_option( self::OPT_SETTINGS ) ) {
			add_option(
				self::OPT_SETTINGS,
				array(
					'retention_days'         => 90,
					'abandon_threshold_min'  => 30,
					'recovery_enabled'       => 1,
					'excluded_field_types'   => array( 'password', 'creditcard', 'fileupload' ),
					'ip_salt'                => self::generate_salt(),
				)
			);
		}
	}

	/**
	 * Schedule the two recurring cron events if not already scheduled.
	 *
	 * @return void
	 */
	public static function schedule_cron() {
		// The custom 15-minute interval may not yet be registered via the
		// cron_schedules filter at activation time, so ensure it is present.
		add_filter(
			'cron_schedules',
			function ( $schedules ) {
				if ( ! isset( $schedules['formpulse_fifteen_min'] ) ) {
					$schedules['formpulse_fifteen_min'] = array(
						'interval' => 15 * MINUTE_IN_SECONDS,
						'display'  => 'Every 15 Minutes (FormPulse)',
					);
				}
				return $schedules;
			}
		);

		if ( ! wp_next_scheduled( self::CRON_AGGREGATE ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON_AGGREGATE );
		}
		if ( ! wp_next_scheduled( self::CRON_SCAN ) ) {
			wp_schedule_event( time() + 300, 'formpulse_fifteen_min', self::CRON_SCAN );
		}
	}

	/**
	 * Generate a random salt for IP hashing.
	 *
	 * @return string
	 */
	private static function generate_salt() {
		if ( function_exists( 'wp_generate_password' ) ) {
			return wp_generate_password( 32, false );
		}
		return substr( hash( 'sha256', uniqid( 'formpulse', true ) ), 0, 32 );
	}
}
