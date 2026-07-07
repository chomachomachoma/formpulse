<?php
/**
 * Unit tests for the pure funnel/drop-off math.
 *
 * @package FormPulse
 */

namespace FormPulse\Tests;

use FormPulse\Analytics\FunnelService;
use PHPUnit\Framework\TestCase;

class FunnelServiceTest extends TestCase {

	private function service() {
		// FunnelService only uses the repo for DB-backed methods; the pure
		// build_* / pct methods need no repository, so a bare stub is fine.
		$repo = $this->getMockBuilder( \FormPulse\Database\Repository::class )
			->disableOriginalConstructor()
			->getMock();
		return new FunnelService( $repo );
	}

	public function test_pct_handles_zero_denominator() {
		$svc = $this->service();
		$this->assertSame( 0.0, $svc->pct( 5, 0 ) );
		$this->assertSame( 0.0, $svc->pct( 0, 0 ) );
	}

	public function test_pct_rounds_to_one_decimal() {
		$svc = $this->service();
		$this->assertSame( 66.7, $svc->pct( 2, 3 ) );
		$this->assertSame( 50.0, $svc->pct( 1, 2 ) );
		$this->assertSame( 100.0, $svc->pct( 4, 4 ) );
	}

	public function test_build_funnel_totals_and_rates() {
		$svc  = $this->service();
		$rows = array(
			(object) array(
				'stat_date'   => '2026-07-01',
				'views'       => 100,
				'starts'      => 60,
				'completions' => 30,
				'abandons'    => 30,
				'recovered'   => 5,
			),
			(object) array(
				'stat_date'   => '2026-07-02',
				'views'       => 100,
				'starts'      => 40,
				'completions' => 20,
				'abandons'    => 20,
				'recovered'   => 3,
			),
		);

		$out = $svc->build_funnel( $rows );

		$this->assertSame( 200, $out['totals']['views'] );
		$this->assertSame( 100, $out['totals']['starts'] );
		$this->assertSame( 50, $out['totals']['completions'] );
		$this->assertSame( 8, $out['totals']['recovered'] );

		// starts/views, completions/starts, completions/views.
		$this->assertSame( 50.0, $out['rates']['start_rate'] );
		$this->assertSame( 50.0, $out['rates']['completion_rate'] );
		$this->assertSame( 25.0, $out['rates']['overall_rate'] );

		// Funnel stage ordering is views -> starts -> completions.
		$this->assertSame( 'views', $out['stages'][0]['key'] );
		$this->assertSame( 'starts', $out['stages'][1]['key'] );
		$this->assertSame( 'completions', $out['stages'][2]['key'] );
		$this->assertCount( 2, $out['series'] );
	}

	public function test_build_funnel_empty_is_safe() {
		$out = $this->service()->build_funnel( array() );
		$this->assertSame( 0, $out['totals']['views'] );
		$this->assertSame( 0.0, $out['rates']['overall_rate'] );
	}

	public function test_build_fields_dropoff_and_sorting() {
		$svc  = $this->service();
		$rows = array(
			(object) array(
				'field_id'        => '1',
				'reached'         => 100,
				'completed_field' => 95,
				'last_field'      => 5,
			),
			(object) array(
				'field_id'        => '2',
				'reached'         => 90,
				'completed_field' => 45,
				'last_field'      => 45,
			),
		);

		$out = $svc->build_fields( $rows );

		$this->assertSame( 50, $out['total_abandons'] );

		// Highest drop-off should sort first (field 2: 45/90 = 50%).
		$this->assertSame( '2', $out['fields'][0]['field_id'] );
		$this->assertSame( 50.0, $out['fields'][0]['dropoff_rate'] );
		$this->assertSame( '1', $out['fields'][1]['field_id'] );
		$this->assertSame( 5.0, $out['fields'][1]['dropoff_rate'] );

		// Abandon concentration: field 2 accounts for 45/50 = 90% of abandons.
		$this->assertSame( 90.0, $out['fields'][0]['abandon_share'] );
	}
}
