<?php
/**
 * Admin analytics page under Forms → Analytics.
 *
 * @package FormPulse
 */

namespace FormPulse\Admin;

/**
 * Registers the FormPulse menu item via `gform_addon_navigation` and renders
 * the dashboard container that dashboard.js hydrates from the REST API.
 */
class DashboardPage {

	/**
	 * GF menu slug for this page.
	 */
	const SLUG = 'formpulse';

	/**
	 * Capability required to view analytics.
	 */
	const CAP = 'gravityforms_view_entries';

	/**
	 * Add our item to the Gravity Forms "Forms" navigation.
	 *
	 * @param array $menus Existing GF add-on nav items.
	 * @return array
	 */
	public function add_menu( $menus ) {
		$menus[] = array(
			'name'       => self::SLUG,
			'label'      => __( 'Analytics', 'formpulse' ),
			'callback'   => array( $this, 'render' ),
			'permission' => self::CAP,
		);
		return $menus;
	}

	/**
	 * Whether the current admin request is our page (used to scope assets).
	 *
	 * @return bool
	 */
	public function is_current_page() {
		if ( ! is_admin() ) {
			return false;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return 'gf_edit_forms' === $page || self::SLUG === $view || self::SLUG === $page;
	}

	/**
	 * Render the dashboard shell.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view analytics.', 'formpulse' ) );
		}

		$forms = $this->get_forms();
		$to    = current_time( 'Y-m-d' );
		$from  = gmdate( 'Y-m-d', strtotime( $to ) - ( 29 * DAY_IN_SECONDS ) );
		?>
		<div class="wrap formpulse-wrap">
			<h1><?php esc_html_e( 'FormPulse Analytics', 'formpulse' ); ?></h1>

			<div class="formpulse-controls">
				<label for="formpulse-form">
					<?php esc_html_e( 'Form', 'formpulse' ); ?>
					<select id="formpulse-form">
						<?php foreach ( $forms as $f ) : ?>
							<option value="<?php echo esc_attr( $f['id'] ); ?>">
								<?php echo esc_html( $f['title'] ); ?>
							</option>
						<?php endforeach; ?>
						<?php if ( empty( $forms ) ) : ?>
							<option value=""><?php esc_html_e( 'No forms found', 'formpulse' ); ?></option>
						<?php endif; ?>
					</select>
				</label>
				<label for="formpulse-from">
					<?php esc_html_e( 'From', 'formpulse' ); ?>
					<input type="date" id="formpulse-from" value="<?php echo esc_attr( $from ); ?>" />
				</label>
				<label for="formpulse-to">
					<?php esc_html_e( 'To', 'formpulse' ); ?>
					<input type="date" id="formpulse-to" value="<?php echo esc_attr( $to ); ?>" />
				</label>
				<button type="button" class="button button-primary" id="formpulse-refresh">
					<?php esc_html_e( 'Refresh', 'formpulse' ); ?>
				</button>
			</div>

			<div class="formpulse-summary" id="formpulse-summary"></div>

			<div class="formpulse-grid">
				<div class="formpulse-card">
					<h2><?php esc_html_e( 'Conversion Funnel', 'formpulse' ); ?></h2>
					<canvas id="formpulse-funnel"></canvas>
				</div>
				<div class="formpulse-card">
					<h2><?php esc_html_e( 'Field Drop-off', 'formpulse' ); ?></h2>
					<canvas id="formpulse-fields"></canvas>
				</div>
			</div>

			<div class="formpulse-card">
				<h2><?php esc_html_e( 'Field Detail', 'formpulse' ); ?></h2>
				<table class="widefat striped" id="formpulse-fields-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Field', 'formpulse' ); ?></th>
							<th><?php esc_html_e( 'Reached', 'formpulse' ); ?></th>
							<th><?php esc_html_e( 'Completed', 'formpulse' ); ?></th>
							<th><?php esc_html_e( 'Abandoned Here', 'formpulse' ); ?></th>
							<th><?php esc_html_e( 'Drop-off %', 'formpulse' ); ?></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
			</div>

			<p class="formpulse-empty" id="formpulse-empty" style="display:none;">
				<?php esc_html_e( 'No analytics data for this form and date range yet.', 'formpulse' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Fetch available GF forms (id + title) for the selector.
	 *
	 * @return array<int,array{id:int,title:string}>
	 */
	private function get_forms() {
		$out = array();
		if ( ! class_exists( 'GFAPI' ) ) {
			return $out;
		}
		$forms = \GFAPI::get_forms();
		foreach ( (array) $forms as $form ) {
			$out[] = array(
				'id'    => (int) $form['id'],
				'title' => isset( $form['title'] ) ? $form['title'] : ( '#' . $form['id'] ),
			);
		}
		return $out;
	}
}
