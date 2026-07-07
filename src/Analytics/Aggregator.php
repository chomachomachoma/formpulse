<?php
/**
 * Cron aggregator: roll raw events into daily + field_stats, prune old data.
 *
 * @package FormPulse
 */

namespace FormPulse\Analytics;

use FormPulse\Database\Schema;

/**
 * Runs on the hourly `formpulse_aggregate_daily` cron. Recompute is idempotent
 * (ON DUPLICATE KEY UPDATE) over a short trailing window so late events are caught.
 */
class Aggregator {

	/**
	 * How many trailing days to recompute each run.
	 */
	const WINDOW_DAYS = 3;

	/**
	 * Entry point for the cron hook.
	 *
	 * @return void
	 */
	public function run() {
		$this->expire_stale_partials();
		$this->rollup_daily();
		$this->rollup_field_stats();
		$this->prune_old_events();
	}

	/**
	 * Trailing-window cutoff as a site-local mysql datetime.
	 *
	 * @return string
	 */
	private function window_cutoff() {
		$ts = strtotime( current_time( 'mysql' ) ) - ( self::WINDOW_DAYS * DAY_IN_SECONDS );
		return gmdate( 'Y-m-d H:i:s', $ts );
	}

	/**
	 * Flip long-inactive active partials to 'expired' (they represent abandons).
	 *
	 * @return void
	 */
	private function expire_stale_partials() {
		global $wpdb;
		$settings  = get_option( 'formpulse_settings', array() );
		$threshold = isset( $settings['abandon_threshold_min'] ) ? (int) $settings['abandon_threshold_min'] : 30;
		// Give recovery a chance: only expire well past the abandon threshold.
		$ts     = strtotime( current_time( 'mysql' ) ) - ( max( $threshold, 60 ) * MINUTE_IN_SECONDS );
		$cutoff = gmdate( 'Y-m-d H:i:s', $ts );
		$table  = Schema::table( Schema::PARTIAL );

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'expired'
				WHERE status = 'active' AND updated_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$cutoff
			)
		);
	}

	/**
	 * Recompute the daily funnel rollup over the trailing window.
	 *
	 * @return void
	 */
	private function rollup_daily() {
		global $wpdb;
		$events  = Schema::table( Schema::EVENTS );
		$partial = Schema::table( Schema::PARTIAL );
		$daily   = Schema::table( Schema::DAILY );
		$cutoff  = $this->window_cutoff();

		// Views / starts / completions from raw events (distinct sessions).
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$daily} (form_id, stat_date, views, starts, completions)
				SELECT form_id, DATE(created_at),
					COUNT(DISTINCT CASE WHEN event_type = 'view' THEN session_id END),
					COUNT(DISTINCT CASE WHEN event_type = 'start' THEN session_id END),
					COUNT(DISTINCT CASE WHEN event_type = 'complete' THEN session_id END)
				FROM {$events}
				WHERE created_at >= %s
				GROUP BY form_id, DATE(created_at)
				ON DUPLICATE KEY UPDATE
					views = VALUES(views),
					starts = VALUES(starts),
					completions = VALUES(completions)", // phpcs:ignore WordPress.DB.PreparedSQL
				$cutoff
			)
		);

		// Abandons from partials that ended without completing.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$daily} (form_id, stat_date, abandons)
				SELECT form_id, DATE(updated_at), COUNT(*)
				FROM {$partial}
				WHERE status IN ('active','expired') AND updated_at >= %s
				GROUP BY form_id, DATE(updated_at)
				ON DUPLICATE KEY UPDATE abandons = VALUES(abandons)", // phpcs:ignore WordPress.DB.PreparedSQL
				$cutoff
			)
		);

		// Recovered from partials recovered within the window.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$daily} (form_id, stat_date, recovered)
				SELECT form_id, DATE(recovered_at), COUNT(*)
				FROM {$partial}
				WHERE status = 'recovered' AND recovered_at IS NOT NULL AND recovered_at >= %s
				GROUP BY form_id, DATE(recovered_at)
				ON DUPLICATE KEY UPDATE recovered = VALUES(recovered)", // phpcs:ignore WordPress.DB.PreparedSQL
				$cutoff
			)
		);
	}

	/**
	 * Recompute per-field drop-off stats over the trailing window.
	 *
	 * @return void
	 */
	private function rollup_field_stats() {
		global $wpdb;
		$events  = Schema::table( Schema::EVENTS );
		$partial = Schema::table( Schema::PARTIAL );
		$stats   = Schema::table( Schema::FIELD_STATS );
		$cutoff  = $this->window_cutoff();

		// reached (any field event) + completed_field (field_change) from events.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$stats} (form_id, field_id, stat_date, reached, completed_field)
				SELECT form_id, field_id, DATE(created_at),
					COUNT(DISTINCT session_id),
					COUNT(DISTINCT CASE WHEN event_type = 'field_change' THEN session_id END)
				FROM {$events}
				WHERE field_id IS NOT NULL AND field_id <> ''
					AND event_type IN ('field_focus','field_change')
					AND created_at >= %s
				GROUP BY form_id, field_id, DATE(created_at)
				ON DUPLICATE KEY UPDATE
					reached = VALUES(reached),
					completed_field = VALUES(completed_field)", // phpcs:ignore WordPress.DB.PreparedSQL
				$cutoff
			)
		);

		// last_field: sessions whose deepest field was this one and abandoned.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$stats} (form_id, field_id, stat_date, last_field)
				SELECT form_id, last_field_id, DATE(updated_at), COUNT(*)
				FROM {$partial}
				WHERE last_field_id IS NOT NULL AND last_field_id <> ''
					AND status IN ('active','expired')
					AND updated_at >= %s
				GROUP BY form_id, last_field_id, DATE(updated_at)
				ON DUPLICATE KEY UPDATE last_field = VALUES(last_field)", // phpcs:ignore WordPress.DB.PreparedSQL
				$cutoff
			)
		);
	}

	/**
	 * Delete raw events older than the configured retention window.
	 *
	 * @return void
	 */
	private function prune_old_events() {
		global $wpdb;
		$settings  = get_option( 'formpulse_settings', array() );
		$retention = isset( $settings['retention_days'] ) ? (int) $settings['retention_days'] : 90;
		if ( $retention < 1 ) {
			return;
		}
		$ts     = strtotime( current_time( 'mysql' ) ) - ( $retention * DAY_IN_SECONDS );
		$cutoff = gmdate( 'Y-m-d H:i:s', $ts );
		$events = Schema::table( Schema::EVENTS );

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$events} WHERE created_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$cutoff
			)
		);
	}
}
