<?php
/**
 * Unit tests for the abandonment one-email invariant.
 *
 * @package FormPulse
 */

namespace FormPulse\Tests;

use FormPulse\Recovery\AbandonmentService;
use FormPulse\Recovery\Mailer;
use FormPulse\Database\Repository;
use PHPUnit\Framework\TestCase;

class AbandonmentServiceTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['fp_test_options'] = array();
	}

	private function make( $repo, $mailer ) {
		return new AbandonmentService( $repo, $mailer );
	}

	public function test_disabled_recovery_sends_nothing() {
		$GLOBALS['fp_test_options']['formpulse_settings'] = array( 'recovery_enabled' => 0 );

		$repo = $this->createMock( Repository::class );
		$repo->expects( $this->never() )->method( 'get_abandoned_partials' );

		$mailer = $this->createMock( Mailer::class );
		$mailer->expects( $this->never() )->method( 'send' );

		$this->assertSame( 0, $this->make( $repo, $mailer )->run() );
	}

	public function test_stamps_before_send_to_guarantee_one_email() {
		$GLOBALS['fp_test_options']['formpulse_settings'] = array(
			'recovery_enabled'      => 1,
			'abandon_threshold_min' => 30,
		);

		$partial = (object) array(
			'id'    => 42,
			'email' => 'a@b.com',
			'token' => str_repeat( 'a', 64 ),
		);

		$repo = $this->createMock( Repository::class );
		$repo->method( 'get_abandoned_partials' )->willReturn( array( $partial ) );
		// The invariant: recovery_sent_at is stamped for exactly this row.
		$repo->expects( $this->once() )
			->method( 'mark_recovery_sent' )
			->with( 42 );

		$mailer = $this->createMock( Mailer::class );
		$mailer->expects( $this->once() )
			->method( 'send' )
			->with( $partial )
			->willReturn( true );

		$this->assertSame( 1, $this->make( $repo, $mailer )->run() );
	}

	public function test_failed_send_still_counts_as_stamped() {
		$GLOBALS['fp_test_options']['formpulse_settings'] = array( 'recovery_enabled' => 1 );

		$partial = (object) array(
			'id'    => 7,
			'email' => 'x@y.com',
			'token' => str_repeat( 'b', 64 ),
		);

		$repo = $this->createMock( Repository::class );
		$repo->method( 'get_abandoned_partials' )->willReturn( array( $partial ) );
		// Even if the mail fails, we must never retry (row is stamped).
		$repo->expects( $this->once() )->method( 'mark_recovery_sent' )->with( 7 );

		$mailer = $this->createMock( Mailer::class );
		$mailer->method( 'send' )->willReturn( false );

		// Sent count is 0 (mail failed) but the stamp still happened.
		$this->assertSame( 0, $this->make( $repo, $mailer )->run() );
	}
}
