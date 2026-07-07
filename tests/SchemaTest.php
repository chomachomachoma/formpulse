<?php
/**
 * Unit tests asserting the schema SQL is dbDelta-valid.
 *
 * @package FormPulse
 */

namespace FormPulse\Tests;

use FormPulse\Database\Schema;
use PHPUnit\Framework\TestCase;

class SchemaTest extends TestCase {

	private function statements() {
		return Schema::statements( 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci' );
	}

	public function test_builds_four_tables() {
		$this->assertCount( 4, $this->statements() );
	}

	public function test_all_tables_prefixed() {
		// The test $wpdb (bootstrap) uses the 'wp_' prefix.
		$this->assertSame( 'wp_gf_formpulse_events', Schema::table( Schema::EVENTS ) );
		$this->assertCount( 4, Schema::all_tables() );
	}

	public function test_dbdelta_formatting_rules() {
		foreach ( $this->statements() as $name => $sql ) {
			// dbDelta requires exactly two spaces before PRIMARY KEY.
			$this->assertStringContainsString( 'PRIMARY KEY  (', $sql, "PRIMARY KEY spacing in {$name}" );
			// Charset/collate must be present.
			$this->assertStringContainsString( 'utf8mb4', $sql, "charset in {$name}" );
			// Lowercase column types (dbDelta is picky).
			$this->assertStringContainsString( 'bigint(20) unsigned', $sql, "lowercase type in {$name}" );
			// Well-formed CREATE TABLE.
			$this->assertStringStartsWith( 'CREATE TABLE', $sql );
		}
	}

	public function test_partial_table_has_unique_token_and_session() {
		$sql = $this->statements()['partial'];
		$this->assertStringContainsString( 'UNIQUE KEY session_id (session_id)', $sql );
		$this->assertStringContainsString( 'UNIQUE KEY token (token)', $sql );
	}

	public function test_daily_table_has_unique_form_date() {
		$sql = $this->statements()['daily'];
		$this->assertStringContainsString( 'UNIQUE KEY form_date (form_id,stat_date)', $sql );
	}
}
