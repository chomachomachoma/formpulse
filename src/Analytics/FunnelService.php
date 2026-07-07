<?php
/**
 * Funnel + field drop-off math over daily/field rollups.
 *
 * @package FormPulse
 */

namespace FormPulse\Analytics;

use FormPulse\Database\Repository;

/**
 * Turns rollup rows into dashboard-ready funnel and drop-off structures.
 * The math methods are pure so they can be unit-tested without a database.
 */
class FunnelService {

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
	 * Build the funnel summary + daily series for a form over a date range.
	 *
	 * @param int    $form_id Form id.
	 * @param string $from    Y-m-d start.
	 * @param string $to      Y-m-d end.
	 * @return array
	 */
	public function funnel( $form_id, $from, $to ) {
		$rows = $this->repo->get_daily_range( $form_id, $from, $to );
		return $this->build_funnel( $rows );
	}

	/**
	 * Build the field drop-off table for a form over a date range.
	 *
	 * @param int    $form_id Form id.
	 * @param string $from    Y-m-d start.
	 * @param string $to      Y-m-d end.
	 * @return array
	 */
	public function fields( $form_id, $from, $to ) {
		$rows = $this->repo->get_field_stats_range( $form_id, $from, $to );
		return $this->build_fields( $rows );
	}

	/**
	 * Pure funnel math from a set of daily rollup rows.
	 *
	 * @param array $rows Rows with views/starts/completions/abandons/recovered.
	 * @return array
	 */
	public function build_funnel( $rows ) {
		$totals = array(
			'views'       => 0,
			'starts'      => 0,
			'completions' => 0,
			'abandons'    => 0,
			'recovered'   => 0,
		);
		$series = array();

		foreach ( (array) $rows as $r ) {
			$row = (array) $r;
			foreach ( $totals as $k => $_ ) {
				$totals[ $k ] += isset( $row[ $k ] ) ? (int) $row[ $k ] : 0;
			}
			$series[] = array(
				'date'        => isset( $row['stat_date'] ) ? $row['stat_date'] : '',
				'views'       => isset( $row['views'] ) ? (int) $row['views'] : 0,
				'starts'      => isset( $row['starts'] ) ? (int) $row['starts'] : 0,
				'completions' => isset( $row['completions'] ) ? (int) $row['completions'] : 0,
			);
		}

		$views       = $totals['views'];
		$starts      = $totals['starts'];
		$completions = $totals['completions'];

		return array(
			'totals'  => $totals,
			'rates'   => array(
				'start_rate'      => $this->pct( $starts, $views ),
				'completion_rate' => $this->pct( $completions, $starts ),
				'overall_rate'    => $this->pct( $completions, $views ),
			),
			'stages'  => array(
				array(
					'key'   => 'views',
					'label' => 'Views',
					'count' => $views,
				),
				array(
					'key'   => 'starts',
					'label' => 'Starts',
					'count' => $starts,
				),
				array(
					'key'   => 'completions',
					'label' => 'Completions',
					'count' => $completions,
				),
			),
			'series'  => $series,
		);
	}

	/**
	 * Pure field drop-off math from a set of field-stat rows.
	 *
	 * Drop-off % = last_field / reached (share of visitors who abandoned here).
	 *
	 * @param array $rows Rows with field_id/reached/completed_field/last_field.
	 * @return array
	 */
	public function build_fields( $rows ) {
		$fields         = array();
		$total_abandons = 0;

		foreach ( (array) $rows as $r ) {
			$row            = (array) $r;
			$reached        = isset( $row['reached'] ) ? (int) $row['reached'] : 0;
			$completed      = isset( $row['completed_field'] ) ? (int) $row['completed_field'] : 0;
			$last           = isset( $row['last_field'] ) ? (int) $row['last_field'] : 0;
			$total_abandons += $last;

			$fields[] = array(
				'field_id'        => isset( $row['field_id'] ) ? (string) $row['field_id'] : '',
				'reached'         => $reached,
				'completed_field' => $completed,
				'last_field'      => $last,
				'dropoff_rate'    => $this->pct( $last, $reached ),
			);
		}

		// Concentration: what share of all abandons happened at each field.
		foreach ( $fields as &$f ) {
			$f['abandon_share'] = $this->pct( $f['last_field'], $total_abandons );
		}
		unset( $f );

		// Sort by highest drop-off first for the dashboard.
		usort(
			$fields,
			static function ( $a, $b ) {
				return $b['dropoff_rate'] <=> $a['dropoff_rate'];
			}
		);

		return array(
			'fields'         => $fields,
			'total_abandons' => $total_abandons,
		);
	}

	/**
	 * Safe percentage (0 when denominator is 0), rounded to 1 decimal.
	 *
	 * @param int|float $num Numerator.
	 * @param int|float $den Denominator.
	 * @return float
	 */
	public function pct( $num, $den ) {
		$den = (float) $den;
		if ( $den <= 0.0 ) {
			return 0.0;
		}
		return round( ( (float) $num / $den ) * 100, 1 );
	}
}
