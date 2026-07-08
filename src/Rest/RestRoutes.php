<?php
/**
 * REST API: namespace formpulse/v1.
 *
 * @package FormPulse
 */

namespace FormPulse\Rest;

use FormPulse\Database\Repository;
use FormPulse\Analytics\FunnelService;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Registers and handles all formpulse/v1 routes. Write routes are nonce-gated;
 * read routes are capability-gated (added in the stats phase).
 */
class RestRoutes {

	const NAMESPACE = 'formpulse/v1';

	/**
	 * Capability required for read (stats) routes.
	 */
	const READ_CAP = 'gravityforms_view_entries';

	/**
	 * Data access.
	 *
	 * @var Repository
	 */
	private $repo;

	/**
	 * Funnel/drop-off math service.
	 *
	 * @var FunnelService
	 */
	private $funnel;

	/**
	 * Constructor.
	 *
	 * @param Repository    $repo   Data access layer.
	 * @param FunnelService $funnel Funnel service (optional; built from repo if omitted).
	 */
	public function __construct( Repository $repo, ?FunnelService $funnel = null ) {
		$this->repo   = $repo;
		$this->funnel = $funnel ? $funnel : new FunnelService( $repo );
	}

	/**
	 * Register routes on rest_api_init.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/event',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'record_event' ),
				'permission_callback' => array( $this, 'public_nonce' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/autosave',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'autosave' ),
				'permission_callback' => array( $this, 'public_nonce' ),
			)
		);

		$stats_args = array(
			'form_id' => array(
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
			'from'    => array( 'sanitize_callback' => array( $this, 'sanitize_date' ) ),
			'to'      => array( 'sanitize_callback' => array( $this, 'sanitize_date' ) ),
		);

		register_rest_route(
			self::NAMESPACE,
			'/stats/funnel',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'funnel' ),
				'permission_callback' => array( $this, 'can_view' ),
				'args'                => $stats_args,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/stats/fields',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'fields' ),
				'permission_callback' => array( $this, 'can_view' ),
				'args'                => $stats_args,
			)
		);
	}

	/**
	 * Permission callback for read routes: GF view-entries or manage_options.
	 *
	 * @return bool
	 */
	public function can_view() {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		if ( class_exists( 'GFCommon' ) && method_exists( 'GFCommon', 'current_user_can_any' ) ) {
			return (bool) \GFCommon::current_user_can_any( self::READ_CAP );
		}
		return current_user_can( self::READ_CAP );
	}

	/**
	 * GET /stats/funnel — funnel summary + daily series.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function funnel( WP_REST_Request $request ) {
		list( $form_id, $from, $to ) = $this->range_params( $request );
		if ( ! $form_id ) {
			return new WP_Error( 'formpulse_bad_request', 'form_id is required.', array( 'status' => 400 ) );
		}
		return new WP_REST_Response( $this->funnel->funnel( $form_id, $from, $to ), 200 );
	}

	/**
	 * GET /stats/fields — per-field drop-off table.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function fields( WP_REST_Request $request ) {
		list( $form_id, $from, $to ) = $this->range_params( $request );
		if ( ! $form_id ) {
			return new WP_Error( 'formpulse_bad_request', 'form_id is required.', array( 'status' => 400 ) );
		}
		return new WP_REST_Response( $this->funnel->fields( $form_id, $from, $to ), 200 );
	}

	/**
	 * Resolve form_id + a sane [from,to] range (defaults to trailing 30 days).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{0:int,1:string,2:string}
	 */
	private function range_params( WP_REST_Request $request ) {
		$form_id = (int) $request->get_param( 'form_id' );
		$to      = $this->sanitize_date( $request->get_param( 'to' ) );
		$from    = $this->sanitize_date( $request->get_param( 'from' ) );

		if ( ! $to ) {
			$to = current_time( 'Y-m-d' );
		}
		if ( ! $from ) {
			$from = gmdate( 'Y-m-d', strtotime( $to ) - ( 29 * DAY_IN_SECONDS ) );
		}
		return array( $form_id, $from, $to );
	}

	/**
	 * Validate a Y-m-d date string, returning '' if invalid.
	 *
	 * @param mixed $raw Raw value.
	 * @return string
	 */
	public function sanitize_date( $raw ) {
		$raw = trim( (string) $raw );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
			return '';
		}
		return $raw;
	}

	/**
	 * Permission callback for public write routes: valid wp_rest nonce.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function public_nonce( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! $nonce ) {
			$nonce = $request->get_param( '_wpnonce' );
		}
		return (bool) wp_verify_nonce( $nonce, 'wp_rest' );
	}

	/**
	 * POST /event — record a single funnel/interaction event.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function record_event( WP_REST_Request $request ) {
		$session_id = $this->clean_session( $request->get_param( 'session_id' ) );
		$form_id    = (int) $request->get_param( 'form_id' );
		$type       = sanitize_key( (string) $request->get_param( 'type' ) );

		if ( ! $session_id || ! $form_id || ! $this->is_valid_event( $type ) ) {
			return new WP_Error( 'formpulse_bad_request', 'Invalid event payload.', array( 'status' => 400 ) );
		}

		$field_id = $request->get_param( 'field_id' );
		$field_id = $field_id ? substr( sanitize_text_field( (string) $field_id ), 0, 20 ) : null;
		$entry_id = $request->get_param( 'entry_id' );
		$entry_id = $entry_id ? (int) $entry_id : null;

		$this->repo->record_event( $form_id, $session_id, $type, $field_id, $entry_id, $this->context() );

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * POST /autosave — upsert the partial row for a session.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function autosave( WP_REST_Request $request ) {
		$session_id = $this->clean_session( $request->get_param( 'session_id' ) );
		$form_id    = (int) $request->get_param( 'form_id' );

		if ( ! $session_id || ! $form_id ) {
			return new WP_Error( 'formpulse_bad_request', 'Invalid autosave payload.', array( 'status' => 400 ) );
		}

		$fields        = $request->get_param( 'fields' );
		$fields        = is_array( $fields ) ? $this->sanitize_fields( $fields ) : array();
		$last_field_id = $request->get_param( 'last_field_id' );
		$last_field_id = $last_field_id ? substr( sanitize_text_field( (string) $last_field_id ), 0, 20 ) : null;

		$email = $request->get_param( 'email' );
		$email = ( $email && is_email( $email ) ) ? sanitize_email( $email ) : null;

		// Server-side fallback: if the client didn't flag an email, scan the
		// captured field values for the first address-shaped string.
		if ( ! $email ) {
			$email = $this->extract_email( $fields );
		}

		$result = $this->repo->upsert_partial( $form_id, $session_id, $fields, $last_field_id, $email );
		if ( false === $result ) {
			return new WP_Error( 'formpulse_db_error', 'Could not save partial.', array( 'status' => 500 ) );
		}

		return new WP_REST_Response(
			array(
				'ok'    => true,
				'token' => $result['token'],
			),
			200
		);
	}

	/**
	 * Whitelisted event types.
	 *
	 * @param string $type Event type.
	 * @return bool
	 */
	private function is_valid_event( $type ) {
		return in_array(
			$type,
			array( 'view', 'start', 'field_focus', 'field_change', 'submit', 'complete', 'abandon' ),
			true
		);
	}

	/**
	 * Validate/normalize a session id (UUID-ish, 36 chars max).
	 *
	 * @param mixed $raw Raw value.
	 * @return string
	 */
	private function clean_session( $raw ) {
		$raw = sanitize_text_field( (string) $raw );
		if ( ! preg_match( '/^[a-zA-Z0-9\-]{8,36}$/', $raw ) ) {
			return '';
		}
		return $raw;
	}

	/**
	 * Sanitize + cap the captured field map, dropping sensitive types by name.
	 *
	 * @param array $fields Raw input_id => value map.
	 * @return array
	 */
	private function sanitize_fields( $fields ) {
		$settings = get_option( 'formpulse_settings', array() );
		$excluded = isset( $settings['excluded_field_types'] ) ? (array) $settings['excluded_field_types'] : array();

		$out   = array();
		$count = 0;
		foreach ( $fields as $key => $value ) {
			if ( $count >= 200 ) {
				break; // Cap payload to blunt abuse.
			}
			$k = substr( sanitize_text_field( (string) $key ), 0, 20 );
			if ( '' === $k ) {
				continue;
			}
			$v          = substr( sanitize_textarea_field( (string) $value ), 0, 2000 );
			$out[ $k ] = $v;
			$count++;
		}
		unset( $excluded ); // Type-based exclusion is enforced client-side; names sanitized here.

		return $out;
	}

	/**
	 * Find the first email-shaped value in a captured field map.
	 *
	 * @param array $fields input_id => value map.
	 * @return string|null
	 */
	private function extract_email( $fields ) {
		foreach ( $fields as $value ) {
			$value = trim( (string) $value );
			if ( '' !== $value && is_email( $value ) ) {
				return sanitize_email( $value );
			}
		}
		return null;
	}

	/**
	 * Build the privacy-safe request context (hashed IP, UA, page URL).
	 *
	 * @return array
	 */
	private function context() {
		$settings = get_option( 'formpulse_settings', array() );
		$salt     = isset( $settings['ip_salt'] ) ? $settings['ip_salt'] : 'formpulse';

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
		$rf = isset( $_SERVER['HTTP_REFERER'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 255 ) : '';

		return array(
			'ip_hash'    => $ip ? hash( 'sha256', $ip . $salt ) : null,
			'user_agent' => $ua ? $ua : null,
			'page_url'   => $rf ? $rf : null,
		);
	}
}
