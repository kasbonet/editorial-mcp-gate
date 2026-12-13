<?php
/**
 * Site-local persistence.
 *
 * @package EditorialMCPGate
 */

namespace EditorialMCPGate;

defined( 'ABSPATH' ) || exit;

final class Store {
	const SCHEMA = 1;

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'emg_' . $name;
	}

	public static function ready(): bool {
		return self::SCHEMA === (int) get_option( 'emg_schema' );
	}

	public static function install(): void {
		global $wpdb;
		if ( self::ready() ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$schemas = array(
			'connections' => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				label varchar(100) NOT NULL,
				user_id bigint unsigned NOT NULL,
				digest char(64) NOT NULL,
				tools text NOT NULL,
				can_write tinyint unsigned NOT NULL DEFAULT 0,
				expires bigint unsigned NOT NULL,
				PRIMARY KEY  (id),
				KEY expires (expires)',
			'activity'    => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				occurred bigint unsigned NOT NULL,
				connection_id bigint unsigned NOT NULL,
				actor_id bigint unsigned NOT NULL,
				event varchar(100) NOT NULL,
				outcome varchar(40) NOT NULL,
				PRIMARY KEY  (id),
				KEY occurred (occurred)',
			'limits'      => 'bucket_key char(64) NOT NULL,
				window_start bigint unsigned NOT NULL,
				hits int unsigned NOT NULL,
				PRIMARY KEY  (bucket_key,window_start),
				KEY window_start (window_start)',
			'approvals'   => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				connection_id bigint unsigned NOT NULL,
				tool varchar(80) NOT NULL,
				payload mediumtext NOT NULL,
				expires bigint unsigned NOT NULL,
				PRIMARY KEY  (id),
				KEY expires (expires)',
		);
		foreach ( $schemas as $name => $columns ) {
			$table = self::table( $name );
			dbDelta( "CREATE TABLE $table ($columns) ENGINE=InnoDB $charset;" );
			if ( $wpdb->last_error || $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return;
			}
		}
		update_option( 'emg_schema', self::SCHEMA, false );
		if ( ! wp_next_scheduled( 'editorial_mcp_gate_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'editorial_mcp_gate_cleanup' );
		}
	}

	public static function issue( string $label, int $user, array $tools, bool $write ): ?string {
		global $wpdb;
		$secret = bin2hex( random_bytes( 32 ) );
		$ok     = $wpdb->insert(
			self::table( 'connections' ),
			array(
				'label'     => $label,
				'user_id'   => $user,
				'digest'    => self::digest( $secret ),
				'tools'     => wp_json_encode( $tools ),
				'can_write' => (int) $write,
				'expires'   => time() + 30 * DAY_IN_SECONDS,
			)
		);
		if ( ! $ok ) {
			return null;
		}
		$id = (int) $wpdb->insert_id;
		self::audit( $id, get_current_user_id(), 'connection', 'created' );
		return "emg_{$id}_{$secret}";
	}

	private static function digest( string $secret ): string {
		return hash_hmac( 'sha256', $secret, wp_salt( 'auth' ) );
	}

	public static function authenticate( string $header ): ?object {
		if ( ! preg_match( '/^Bearer emg_([1-9][0-9]{0,17})_([a-f0-9]{64})$/Di', $header, $match ) ) {
			return null;
		}
		$connection = self::connection( (int) $match[1] );
		if ( ! $connection || ! hash_equals( $connection->digest, self::digest( $match[2] ) ) ) {
			return null;
		}
		return $connection;
	}

	public static function connection( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND expires > %d', self::table( 'connections' ), $id, time() )
		);
	}

	public static function revoke( int $id ): bool {
		global $wpdb;
		if ( 1 !== $wpdb->delete( self::table( 'connections' ), array( 'id' => $id ), array( '%d' ) ) ) {
			return false;
		}
		$wpdb->delete( self::table( 'approvals' ), array( 'connection_id' => $id ), array( '%d' ) );
		self::audit( $id, get_current_user_id(), 'connection', 'revoked' );
		return true;
	}

	public static function member( int $id ): bool {
		$user = get_user_by( 'id', $id );
		return $user && ! $user->spam && ! $user->deleted
			&& ( ! is_multisite() || ( is_user_member_of_blog( $id ) && ! is_super_admin( $id ) ) )
			&& user_can( $user, 'read' );
	}

	public static function limit( string $key, int $limit ): bool {
		global $wpdb;
		$bucket = hash_hmac( 'sha256', $key, wp_salt( 'nonce' ) );
		$start  = intdiv( time(), MINUTE_IN_SECONDS ) * MINUTE_IN_SECONDS;
		$table  = self::table( 'limits' );
		// The unique index and row lock prevent concurrent workers from consuming one slot twice.
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (bucket_key, window_start, hits) VALUES (%s, %d, 0)',
				$table,
				$bucket,
				$start
			)
		);
		return false !== $result && 1 === $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET hits = hits + 1 WHERE bucket_key = %s AND window_start = %d AND hits < %d',
				$table,
				$bucket,
				$start,
				$limit
			)
		);
	}

	public static function audit( int $connection, int $actor, string $event, string $outcome ): bool {
		global $wpdb;
		return 1 === $wpdb->insert(
			self::table( 'activity' ),
			array(
				'occurred'      => time(),
				'connection_id' => $connection,
				'actor_id'      => $actor,
				'event'         => $event,
				'outcome'       => $outcome,
			)
		);
	}

	public static function queue( int $connection, string $tool, array $args ): int {
		global $wpdb;
		$ok = $wpdb->insert(
			self::table( 'approvals' ),
			array(
				'connection_id' => $connection,
				'tool'          => $tool,
				'payload'       => wp_json_encode( $args ),
				'expires'       => time() + 15 * MINUTE_IN_SECONDS,
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public static function claim( int $id ): ?object {
		global $wpdb;
		$table = self::table( 'approvals' );
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND expires > %d', $table, $id, time() ) );
		if ( ! $row ) {
			return null;
		}
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d AND expires > %d', $table, $id, time() ) );
		return 1 === $deleted ? $row : null;
	}

	public static function cleanup(): void {
		global $wpdb;
		foreach ( array( 'connections', 'approvals', 'activity', 'limits' ) as $name ) {
			$column = array(
				'activity' => 'occurred',
				'limits'   => 'window_start',
			)[ $name ] ?? 'expires';
			$age    = array(
				'activity' => 7 * DAY_IN_SECONDS,
				'limits'   => HOUR_IN_SECONDS,
			)[ $name ] ?? 0;
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i <= %d', self::table( $name ), $column, time() - $age ) );
		}
	}
}
