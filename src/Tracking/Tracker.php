<?php
/**
 * Frontend tracking: enqueue tracker.js and hand it the runtime config.
 *
 * @package FormPulse
 */

namespace FormPulse\Tracking;

/**
 * Hooks `gform_pre_render` to enqueue the beacon/autosave script and
 * localize per-form config (REST base, nonce, form id, autosave interval).
 */
class Tracker {

	/**
	 * Autosave / heartbeat interval in milliseconds.
	 */
	const INTERVAL_MS = 30000;

	/**
	 * Guard so we enqueue the shared script once per request but still push
	 * config for every rendered form.
	 *
	 * @var bool
	 */
	private $enqueued = false;

	/**
	 * Forms already configured this request (avoids duplicate inline config).
	 *
	 * @var array<int,bool>
	 */
	private $configured = array();

	/**
	 * Filter callback for gform_pre_render — enqueue + configure, return form unchanged.
	 *
	 * @param array $form GF form object.
	 * @return array
	 */
	public function maybe_enqueue( $form ) {
		if ( is_admin() || empty( $form['id'] ) ) {
			return $form;
		}

		$form_id = (int) $form['id'];
		if ( isset( $this->configured[ $form_id ] ) ) {
			return $form;
		}
		$this->configured[ $form_id ] = true;

		if ( ! $this->enqueued ) {
			wp_enqueue_script(
				'formpulse-tracker',
				FORMPULSE_URL . 'assets/js/tracker.js',
				array(),
				FORMPULSE_VERSION,
				true
			);
			wp_localize_script(
				'formpulse-tracker',
				'FormPulseConfig',
				array(
					'rest'     => esc_url_raw( rest_url( 'formpulse/v1' ) ),
					'nonce'    => wp_create_nonce( 'wp_rest' ),
					'interval' => self::INTERVAL_MS,
					'forms'    => array(),
				)
			);
			$this->enqueued = true;
		}

		// Push this form id into the config array consumed by tracker.js.
		wp_add_inline_script(
			'formpulse-tracker',
			'window.FormPulseConfig=window.FormPulseConfig||{forms:[]};window.FormPulseConfig.forms.push(' . $form_id . ');',
			'before'
		);

		return $form;
	}
}
