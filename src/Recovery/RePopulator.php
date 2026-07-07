<?php
/**
 * Repopulates a form from a recovery token via gform_pre_render.
 *
 * @package FormPulse
 */

namespace FormPulse\Recovery;

use FormPulse\Database\Repository;

/**
 * When a visitor arrives with ?fp_token=…, this restores their saved field
 * values by setting each field's defaultValue (and allowsPrepopulate) on the
 * in-memory Form Object. No `gform_pre_populate` hook exists — GF prepopulates
 * by mutating the form in `gform_pre_render`.
 */
class RePopulator {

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
	 * Filter callback for gform_pre_render.
	 *
	 * @param array $form GF form object.
	 * @return array
	 */
	public function maybe_repopulate( $form ) {
		if ( is_admin() || empty( $form['id'] ) || empty( $form['fields'] ) ) {
			return $form;
		}

		$token = isset( $_GET['fp_token'] ) ? sanitize_text_field( wp_unslash( $_GET['fp_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $token ) {
			return $form;
		}

		$partial = $this->repo->get_partial_by_token( $token );
		if ( ! $partial || (int) $partial->form_id !== (int) $form['id'] ) {
			return $form;
		}

		$data = json_decode( (string) $partial->field_data, true );
		if ( ! is_array( $data ) || empty( $data ) ) {
			return $form;
		}

		foreach ( $form['fields'] as $field ) {
			$value = $this->value_for_field( $field, $data );
			if ( null !== $value ) {
				$field->defaultValue     = $value;
				$field->allowsPrepopulate = true;
			}
		}

		return $form;
	}

	/**
	 * Resolve the saved value for a field (handles multi-input fields like name).
	 *
	 * @param object $field GF field object.
	 * @param array  $data  Saved input_id => value map.
	 * @return string|array|null
	 */
	private function value_for_field( $field, $data ) {
		$id = (string) $field->id;

		// Simple single-input field.
		if ( isset( $data[ $id ] ) ) {
			return $data[ $id ];
		}

		// Composite field: collect any input_id sub-values (e.g. "1.3", "1.6").
		$sub = array();
		foreach ( $data as $key => $val ) {
			if ( 0 === strpos( (string) $key, $id . '.' ) ) {
				$sub[ $key ] = $val;
			}
		}

		return empty( $sub ) ? null : $sub;
	}
}
