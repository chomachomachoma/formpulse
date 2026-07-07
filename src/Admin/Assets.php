<?php
/**
 * Admin asset loader — enqueues Chart.js + dashboard JS/CSS on our page only.
 *
 * @package FormPulse
 */

namespace FormPulse\Admin;

/**
 * Scopes dashboard assets to the FormPulse analytics page.
 */
class Assets {

	/**
	 * Page controller (for is_current_page()).
	 *
	 * @var DashboardPage
	 */
	private $page;

	/**
	 * Constructor.
	 *
	 * @param DashboardPage $page Dashboard page controller.
	 */
	public function __construct( DashboardPage $page ) {
		$this->page = $page;
	}

	/**
	 * Enqueue on admin_enqueue_scripts, only on our page.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		unset( $hook );
		if ( ! $this->page->is_current_page() ) {
			return;
		}

		wp_enqueue_style(
			'formpulse-dashboard',
			FORMPULSE_URL . 'assets/css/dashboard.css',
			array(),
			FORMPULSE_VERSION
		);

		wp_enqueue_script(
			'formpulse-chartjs',
			FORMPULSE_URL . 'assets/vendor/chart.umd.min.js',
			array(),
			'4.4.1',
			true
		);

		wp_enqueue_script(
			'formpulse-dashboard',
			FORMPULSE_URL . 'assets/js/dashboard.js',
			array( 'formpulse-chartjs' ),
			FORMPULSE_VERSION,
			true
		);

		wp_localize_script(
			'formpulse-dashboard',
			'FormPulseDash',
			array(
				'rest'  => esc_url_raw( rest_url( 'formpulse/v1' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			)
		);
	}
}
