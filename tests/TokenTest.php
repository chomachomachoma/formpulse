<?php
/**
 * Unit tests for recovery-token generation.
 *
 * @package FormPulse
 */

namespace FormPulse\Tests;

use FormPulse\Database\Repository;
use PHPUnit\Framework\TestCase;

class TokenTest extends TestCase {

	private function repo() {
		return new Repository();
	}

	public function test_token_is_64_char_hex() {
		$token = $this->repo()->generate_token();
		$this->assertSame( 64, strlen( $token ) );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/', $token );
	}

	public function test_tokens_are_unique() {
		$repo   = $this->repo();
		$tokens = array();
		for ( $i = 0; $i < 200; $i++ ) {
			$tokens[] = $repo->generate_token();
		}
		$this->assertCount( 200, array_unique( $tokens ) );
	}
}
