<?php
/**
 * Database schema: table names, SQL builders, create/drop.
 *
 * @package FormPulse
 */

namespace FormPulse\Database;

/**
 * Owns the four FormPulse tables. All SQL is dbDelta-formatted
 * (two spaces before PRIMARY KEY, one column per line, lowercase types).
 */
class Schema {

	/**
	 * Base name for the events table (without prefix).
	 */
	const EVENTS = 'gf_formpulse_events';

	/**
	 * Base name for the partial-entries table (without prefix).
	 */
	const PARTIAL = 'gf_formpulse_partial';

	/**
	 * Base name for the daily-rollup table (without prefix).
	 */
	const DAILY = 'gf_formpulse_daily';

	/**
	 * Base name for the per-field stats table (without prefix).
	 */
	const FIELD_STATS = 'gf_formpulse_field_stats';

	/**
	 * Return the fully-prefixed table name for a base name.
	 *
	 * @param string $base One of the class constants.
	 * @return string
	 */
	public static function table( $base ) {
		global $wpdb;
		return $wpdb->prefix . $base;
	}

	/**
	 * All fully-prefixed table names.
	 *
	 * @return string[]
	 */
	public static function all_tables() {
		return array(
			self::table( self::EVENTS ),
			self::table( self::PARTIAL ),
			self::table( self::DAILY ),
			self::table( self::FIELD_STATS ),
		);
	}

	/**
	 * Create (or upgrade) all tables via dbDelta.
	 *
	 * @return void
	 */
	public static function create_all() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		foreach ( self::statements( $charset_collate ) as $sql ) {
			dbDelta( $sql );
		}
	}

	/**
	 * Drop all tables (used by uninstall).
	 *
	 * @return void
	 */
	public static function drop_all() {
		global $wpdb;
		foreach ( self::all_tables() as $table ) {
			// Table name is built from a hard-coded constant + prefix; safe to interpolate.
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
	}

	/**
	 * The CREATE TABLE statements, keyed for readability.
	 *
	 * @param string $charset_collate Result of $wpdb->get_charset_collate().
	 * @return string[]
	 */
	public static function statements( $charset_collate ) {
		$events      = self::table( self::EVENTS );
		$partial     = self::table( self::PARTIAL );
		$daily       = self::table( self::DAILY );
		$field_stats = self::table( self::FIELD_STATS );

		$out = array();

		$out['events'] = "CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  session_id char(36) NOT NULL,
  event_type varchar(20) NOT NULL,
  field_id varchar(20) DEFAULT NULL,
  entry_id bigint(20) unsigned DEFAULT NULL,
  ip_hash char(64) DEFAULT NULL,
  user_agent varchar(255) DEFAULT NULL,
  page_url varchar(255) DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY form_event_time (form_id,event_type,created_at),
  KEY session_id (session_id),
  KEY created_at (created_at)
) {$charset_collate};";

		$out['partial'] = "CREATE TABLE {$partial} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  session_id char(36) NOT NULL,
  token char(64) NOT NULL,
  field_data longtext DEFAULT NULL,
  last_field_id varchar(20) DEFAULT NULL,
  email varchar(190) DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  recovery_sent_at datetime DEFAULT NULL,
  recovered_at datetime DEFAULT NULL,
  entry_id bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY session_id (session_id),
  UNIQUE KEY token (token),
  KEY form_id (form_id),
  KEY status_updated (status,updated_at),
  KEY email (email)
) {$charset_collate};";

		$out['daily'] = "CREATE TABLE {$daily} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  stat_date date NOT NULL,
  views int(10) unsigned NOT NULL DEFAULT 0,
  starts int(10) unsigned NOT NULL DEFAULT 0,
  completions int(10) unsigned NOT NULL DEFAULT 0,
  abandons int(10) unsigned NOT NULL DEFAULT 0,
  recovered int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY form_date (form_id,stat_date),
  KEY stat_date (stat_date)
) {$charset_collate};";

		$out['field_stats'] = "CREATE TABLE {$field_stats} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  field_id varchar(20) NOT NULL,
  stat_date date NOT NULL,
  reached int(10) unsigned NOT NULL DEFAULT 0,
  completed_field int(10) unsigned NOT NULL DEFAULT 0,
  last_field int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY form_field_date (form_id,field_id,stat_date),
  KEY form_date (form_id,stat_date)
) {$charset_collate};";

		return $out;
	}
}
