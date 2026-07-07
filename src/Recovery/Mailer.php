<?php
/**
 * Renders and sends abandonment-recovery emails.
 *
 * @package FormPulse
 */

namespace FormPulse\Recovery;

use FormPulse\Database\Repository;

/**
 * Builds a tokenized recovery URL and dispatches an HTML email via wp_mail.
 */
class Mailer {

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
	 * Send one recovery email for a partial row.
	 *
	 * @param object $partial Partial row (needs email, token, session_id, form_id).
	 * @return bool Whether wp_mail accepted the message.
	 */
	public function send( $partial ) {
		if ( empty( $partial->email ) || ! is_email( $partial->email ) ) {
			return false;
		}

		$recovery_url = $this->build_url( $partial );
		$form_title   = $this->form_title( (int) $partial->form_id );

		$subject = sprintf(
			/* translators: %s: form title */
			__( 'You left something unfinished: %s', 'formpulse' ),
			$form_title
		);

		$body = $this->render(
			array(
				'form_title'   => $form_title,
				'recovery_url' => $recovery_url,
				'site_name'    => get_bloginfo( 'name' ),
			)
		);

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		/**
		 * Filter the recovery email arguments before sending.
		 *
		 * @param array  $args    { to, subject, body, headers }.
		 * @param object $partial Partial row.
		 */
		$args = apply_filters(
			'formpulse_recovery_email',
			array(
				'to'      => $partial->email,
				'subject' => $subject,
				'body'    => $body,
				'headers' => $headers,
			),
			$partial
		);

		return (bool) wp_mail( $args['to'], $args['subject'], $args['body'], $args['headers'] );
	}

	/**
	 * Build the tokenized recovery URL for a partial.
	 *
	 * @param object $partial Partial row.
	 * @return string
	 */
	public function build_url( $partial ) {
		$base = $this->repo->get_session_page_url( $partial->session_id );
		if ( ! $base ) {
			$base = home_url( '/' );
		}
		return add_query_arg( 'fp_token', rawurlencode( $partial->token ), $base );
	}

	/**
	 * Resolve a form's title.
	 *
	 * @param int $form_id Form id.
	 * @return string
	 */
	private function form_title( $form_id ) {
		if ( class_exists( 'GFAPI' ) ) {
			$form = \GFAPI::get_form( $form_id );
			if ( $form && ! empty( $form['title'] ) ) {
				return $form['title'];
			}
		}
		return sprintf( '#%d', $form_id );
	}

	/**
	 * Render the recovery email template to a string.
	 *
	 * @param array $vars Template variables.
	 * @return string
	 */
	private function render( $vars ) {
		$template = FORMPULSE_PATH . 'templates/emails/recovery.php';

		/**
		 * Filter the recovery email template path.
		 *
		 * @param string $template Absolute path.
		 */
		$template = apply_filters( 'formpulse_recovery_template', $template );

		if ( ! file_exists( $template ) ) {
			return '<p>' . esc_html( $vars['recovery_url'] ) . '</p>';
		}

		ob_start();
		// Expose $vars keys to the template scope.
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
		include $template;
		return (string) ob_get_clean();
	}
}
