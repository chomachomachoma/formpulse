<?php
/**
 * Cron: detect abandoned partials and send exactly one recovery email each.
 *
 * @package FormPulse
 */

namespace FormPulse\Recovery;

use FormPulse\Database\Repository;

/**
 * Runs on the `formpulse_scan_abandoned` cron (every 15 min). The one-email
 * invariant is enforced by stamping recovery_sent_at before/at send time and
 * by the repository query excluding rows that already have it set.
 */
class AbandonmentService {

	/**
	 * Data access.
	 *
	 * @var Repository
	 */
	private $repo;

	/**
	 * Mailer.
	 *
	 * @var Mailer
	 */
	private $mailer;

	/**
	 * Constructor.
	 *
	 * @param Repository $repo   Data access layer.
	 * @param Mailer     $mailer Recovery mailer.
	 */
	public function __construct( Repository $repo, Mailer $mailer ) {
		$this->repo   = $repo;
		$this->mailer = $mailer;
	}

	/**
	 * Cron entry point.
	 *
	 * @return int Number of recovery emails sent.
	 */
	public function run() {
		$settings = get_option( 'formpulse_settings', array() );

		if ( empty( $settings['recovery_enabled'] ) ) {
			return 0;
		}

		$threshold = isset( $settings['abandon_threshold_min'] ) ? (int) $settings['abandon_threshold_min'] : 30;
		$partials  = $this->repo->get_abandoned_partials( $threshold );

		$sent = 0;
		foreach ( (array) $partials as $partial ) {
			// Stamp first so a failure/second-run can never double-send.
			$this->repo->mark_recovery_sent( $partial->id );

			if ( $this->mailer->send( $partial ) ) {
				$sent++;
			}
		}

		return $sent;
	}
}
