<?php
/**
 * Data access layer: writes events/partials, reads rollups.
 *
 * @package FormPulse
 */

namespace FormPulse\Database;

/**
 * All FormPulse SQL lives here. Uses $wpdb with prepared statements; table
 * names come from Schema (hard-coded + prefix, never user input).
 */
class Repository {

	/**
	 * Record a raw funnel/interaction event.
	 *
	 * @param int         $form_id    Form id.
	 * @param string      $session_id Session UUID.
	 * @param string      $event_type view|start|field_focus|field_change|submit|complete|abandon.
	 * @param string|null $field_id   GF input id for field-level events.
	 * @param int|null    $entry_id   GF entry id (set on complete).
	 * @param array       $context    Optional { ip_hash, user_agent, page_url }.
	 * @return int|false Inserted row id or false on failure.
	 */
	public function record_event( $form_id, $session_id, $event_type, $field_id = null, $entry_id = null, $context = array() ) {
		global $wpdb;
		$table = Schema::table( Schema::EVENTS );

		$ok = $wpdb->insert(
			$table,
			array(
				'form_id'    => (int) $form_id,
				'session_id' => $session_id,
				'event_type' => $event_type,
				'field_id'   => $field_id ? (string) $field_id : null,
				'entry_id'   => $entry_id ? (int) $entry_id : null,
				'ip_hash'    => isset( $context['ip_hash'] ) ? $context['ip_hash'] : null,
				'user_agent' => isset( $context['user_agent'] ) ? $context['user_agent'] : null,
				'page_url'   => isset( $context['page_url'] ) ? $context['page_url'] : null,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Insert or update the single partial row for a session.
	 *
	 * On first write a recovery token is generated. Field data is stored as
	 * JSON; caller is responsible for excluding sensitive field types.
	 *
	 * @param int         $form_id       Form id.
	 * @param string      $session_id    Session UUID.
	 * @param array       $fields        Map of input_id => value.
	 * @param string|null $last_field_id Deepest field reached.
	 * @param string|null $email         Extracted email (for recovery), if any.
	 * @return array{token:string,new:bool}|false
	 */
	public function upsert_partial( $form_id, $session_id, $fields, $last_field_id = null, $email = null ) {
		global $wpdb;
		$table = Schema::table( Schema::PARTIAL );
		$now   = current_time( 'mysql' );

		$existing = $this->get_partial_by_session( $session_id );

		$field_json = wp_json_encode( $fields ? $fields : array() );

		if ( $existing ) {
			// Don't clobber a finished session.
			if ( in_array( $existing->status, array( 'completed', 'recovered' ), true ) ) {
				return array(
					'token' => $existing->token,
					'new'   => false,
				);
			}

			$data    = array(
				'field_data'    => $field_json,
				'last_field_id' => $last_field_id ? (string) $last_field_id : $existing->last_field_id,
				'updated_at'    => $now,
			);
			$formats = array( '%s', '%s', '%s' );

			if ( ! empty( $email ) ) {
				$data['email'] = sanitize_email( $email );
				$formats[]     = '%s';
			}

			$wpdb->update( $table, $data, array( 'session_id' => $session_id ), $formats, array( '%s' ) );

			return array(
				'token' => $existing->token,
				'new'   => false,
			);
		}

		$token = $this->generate_token();
		$ok    = $wpdb->insert(
			$table,
			array(
				'form_id'       => (int) $form_id,
				'session_id'    => $session_id,
				'token'         => $token,
				'field_data'    => $field_json,
				'last_field_id' => $last_field_id ? (string) $last_field_id : null,
				'email'         => $email ? sanitize_email( $email ) : null,
				'status'        => 'active',
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $ok ) {
			return false;
		}

		return array(
			'token' => $token,
			'new'   => true,
		);
	}

	/**
	 * Fetch a partial row by its session id.
	 *
	 * @param string $session_id Session UUID.
	 * @return object|null
	 */
	public function get_partial_by_session( $session_id ) {
		global $wpdb;
		$table = Schema::table( Schema::PARTIAL );
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE session_id = %s", $session_id ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
	}

	/**
	 * Fetch a partial row by its recovery token (only if still recoverable).
	 *
	 * @param string $token Recovery token.
	 * @return object|null
	 */
	public function get_partial_by_token( $token ) {
		global $wpdb;
		$table = Schema::table( Schema::PARTIAL );
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE token = %s AND status IN ('active','recovered')", // phpcs:ignore WordPress.DB.PreparedSQL
				$token
			)
		);
	}

	/**
	 * Mark a session's partial as completed (or recovered) and link the entry.
	 *
	 * @param string $session_id Session UUID.
	 * @param int    $entry_id   GF entry id.
	 * @param bool   $recovered  Whether this completion came via a recovery link.
	 * @return bool
	 */
	public function complete_partial( $session_id, $entry_id, $recovered = false ) {
		global $wpdb;
		$table = Schema::table( Schema::PARTIAL );
		$now   = current_time( 'mysql' );

		$data = array(
			'status'     => $recovered ? 'recovered' : 'completed',
			'entry_id'   => (int) $entry_id,
			'updated_at' => $now,
		);
		if ( $recovered ) {
			$data['recovered_at'] = $now;
		}

		return (bool) $wpdb->update(
			$table,
			$data,
			array( 'session_id' => $session_id ),
			null,
			array( '%s' )
		);
	}

	/**
	 * Find abandoned partials eligible for exactly one recovery email.
	 *
	 * @param int $threshold_minutes Minutes of inactivity before a session counts as abandoned.
	 * @param int $limit             Max rows per sweep.
	 * @return object[]
	 */
	public function get_abandoned_partials( $threshold_minutes, $limit = 50 ) {
		global $wpdb;
		$table = Schema::table( Schema::PARTIAL );

		// Compare against site-local time to match stored current_time('mysql').
		$cutoff_ts    = strtotime( current_time( 'mysql' ) ) - ( (int) $threshold_minutes * MINUTE_IN_SECONDS );
		$cutoff_local = gmdate( 'Y-m-d H:i:s', $cutoff_ts );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE status = 'active'
				AND recovery_sent_at IS NULL
				AND email IS NOT NULL AND email <> ''
				AND updated_at < %s
				ORDER BY updated_at ASC
				LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
				$cutoff_local,
				$limit
			)
		);
	}

	/**
	 * Stamp recovery_sent_at so exactly one email is ever sent per session.
	 *
	 * @param int $partial_id Partial row id.
	 * @return bool
	 */
	public function mark_recovery_sent( $partial_id ) {
		global $wpdb;
		$table = Schema::table( Schema::PARTIAL );
		return (bool) $wpdb->update(
			$table,
			array( 'recovery_sent_at' => current_time( 'mysql' ) ),
			array( 'id' => (int) $partial_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Increment the daily rollup 'recovered' counter for a form on a date.
	 *
	 * @param int    $form_id   Form id.
	 * @param string $stat_date Y-m-d date.
	 * @return void
	 */
	public function bump_daily_recovered( $form_id, $stat_date ) {
		global $wpdb;
		$table = Schema::table( Schema::DAILY );
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (form_id, stat_date, recovered) VALUES (%d, %s, 1)
				ON DUPLICATE KEY UPDATE recovered = recovered + 1", // phpcs:ignore WordPress.DB.PreparedSQL
				(int) $form_id,
				$stat_date
			)
		);
	}

	/**
	 * Read daily rollup rows for a form over an inclusive date range.
	 *
	 * @param int    $form_id Form id.
	 * @param string $from    Y-m-d start.
	 * @param string $to      Y-m-d end.
	 * @return object[]
	 */
	public function get_daily_range( $form_id, $from, $to ) {
		global $wpdb;
		$table = Schema::table( Schema::DAILY );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT stat_date, views, starts, completions, abandons, recovered
				FROM {$table}
				WHERE form_id = %d AND stat_date BETWEEN %s AND %s
				ORDER BY stat_date ASC", // phpcs:ignore WordPress.DB.PreparedSQL
				(int) $form_id,
				$from,
				$to
			)
		);
	}

	/**
	 * Read per-field stats for a form over a date range, summed per field.
	 *
	 * @param int    $form_id Form id.
	 * @param string $from    Y-m-d start.
	 * @param string $to      Y-m-d end.
	 * @return object[]
	 */
	public function get_field_stats_range( $form_id, $from, $to ) {
		global $wpdb;
		$table = Schema::table( Schema::FIELD_STATS );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT field_id,
					SUM(reached) AS reached,
					SUM(completed_field) AS completed_field,
					SUM(last_field) AS last_field
				FROM {$table}
				WHERE form_id = %d AND stat_date BETWEEN %s AND %s
				GROUP BY field_id", // phpcs:ignore WordPress.DB.PreparedSQL
				(int) $form_id,
				$from,
				$to
			)
		);
	}

	/**
	 * Best-effort page URL where a session's form was rendered (for recovery links).
	 *
	 * @param string $session_id Session UUID.
	 * @return string
	 */
	public function get_session_page_url( $session_id ) {
		global $wpdb;
		$table = Schema::table( Schema::EVENTS );
		$url   = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT page_url FROM {$table}
				WHERE session_id = %s AND page_url IS NOT NULL AND page_url <> ''
				ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
				$session_id
			)
		);
		return $url ? $url : '';
	}

	/**
	 * Generate a unique 64-char hex recovery token.
	 *
	 * @return string
	 */
	public function generate_token() {
		if ( function_exists( 'wp_generate_password' ) ) {
			$seed = wp_generate_password( 64, true, true );
		} else {
			$seed = uniqid( 'fp', true ) . mt_rand();
		}
		return hash( 'sha256', $seed . microtime( true ) );
	}
}
