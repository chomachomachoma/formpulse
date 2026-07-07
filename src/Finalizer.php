<?php
/**
 * Links a completed GF entry back to its analytics session.
 *
 * @package FormPulse
 */

namespace FormPulse;

use FormPulse\Database\Repository;

/**
 * Hooks `gform_entry_created` (verified 2 args: $entry, $form) — the first
 * point where the entry id exists. Records a `complete` event and flips the
 * partial to completed/recovered.
 */
class Finalizer {

	/**
	 * Data access.
	 *
	 * @var Repository
	 */
	private $repo;

	/**
	 * Constructor.
	 *
	 * @param Repository $repo Data access layer.
	 */
	public function __construct( Repository $repo ) {
		$this->repo = $repo;
	}

	/**
	 * Finalize an entry.
	 *
	 * @param array $entry GF entry.
	 * @param array $form  GF form.
	 * @return void
	 */
	public function finalize( $entry, $form ) {
		$session_id = $this->clean_session( rgpost( 'formpulse_session' ) );
		if ( '' === $session_id ) {
			return;
		}

		$form_id  = isset( $form['id'] ) ? (int) $form['id'] : 0;
		$entry_id = isset( $entry['id'] ) ? (int) $entry['id'] : 0;

		$this->repo->record_event( $form_id, $session_id, 'complete', null, $entry_id );

		// A completion reached via a recovery link carries ?fp_token.
		$recovered = ! empty( $_GET['fp_token'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$this->repo->complete_partial( $session_id, $entry_id, $recovered );

		if ( $recovered && $form_id ) {
			$this->repo->bump_daily_recovered( $form_id, current_time( 'Y-m-d' ) );
		}
	}

	/**
	 * Validate/normalize a posted session id.
	 *
	 * @param mixed $raw Raw value.
	 * @return string
	 */
	private function clean_session( $raw ) {
		$raw = sanitize_text_field( (string) $raw );
		return preg_match( '/^[a-zA-Z0-9\-]{8,36}$/', $raw ) ? $raw : '';
	}
}
