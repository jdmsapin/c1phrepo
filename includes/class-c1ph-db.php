<?php
/**
 * Database table for registrations.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class C1PH_DB {

	const DB_VERSION        = '1.2.0';
	const DB_VERSION_OPTION = 'c1ph_reg_db_version';

	const ATTENDANCE_ONSITE  = 'onsite';
	const ATTENDANCE_VIRTUAL = 'virtual';

	const STATUS_PENDING  = 'pending';
	const STATUS_VERIFIED = 'verified';
	const STATUS_REJECTED = 'rejected';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'c1ph_registrations';
	}

	public static function install() {
		global $wpdb;

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			reg_code CHAR(32) NULL DEFAULT NULL,
			eid VARCHAR(64) NOT NULL,
			email VARCHAR(191) NOT NULL,
			first_name VARCHAR(100) NOT NULL,
			last_name VARCHAR(100) NOT NULL,
			attendance VARCHAR(20) NOT NULL,
			consent TINYINT(1) NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			ip_address VARCHAR(45) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			ticket_sent_at DATETIME NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY reg_code (reg_code),
			UNIQUE KEY eid (eid),
			UNIQUE KEY email (email),
			KEY attendance (attendance),
			KEY status (status)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		self::backfill_codes();

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * A random, unguessable code for each registration: 128 bits from the
	 * system's secure random source, as 32 lowercase hex characters.
	 * This is what the onsite QR code should carry.
	 */
	public static function new_code() {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Give a code to any registration saved before codes existed.
	 */
	private static function backfill_codes() {
		global $wpdb;
		$table = self::table();
		$ids   = $wpdb->get_col( "SELECT id FROM {$table} WHERE reg_code IS NULL OR reg_code = ''" );
		foreach ( (array) $ids as $id ) {
			for ( $try = 0; $try < 5; $try++ ) {
				if ( false !== $wpdb->update( $table, array( 'reg_code' => self::new_code() ), array( 'id' => (int) $id ), array( '%s' ), array( '%d' ) ) ) {
					break;
				}
			}
		}
	}

	public static function find_by_code( $code ) {
		global $wpdb;
		$code = strtolower( trim( (string) $code ) );
		if ( ! preg_match( '/^[0-9a-f]{32}$/', $code ) ) {
			return null;
		}
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE reg_code = %s LIMIT 1", $code ), ARRAY_A );
	}

	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function attendance_labels() {
		return array(
			self::ATTENDANCE_ONSITE  => __( 'Onsite at Marriott Grand Ballroom', 'c1ph-registration' ),
			self::ATTENDANCE_VIRTUAL => __( 'Virtual via Zoom', 'c1ph-registration' ),
		);
	}

	public static function status_labels() {
		return array(
			self::STATUS_PENDING  => __( 'Pending', 'c1ph-registration' ),
			self::STATUS_VERIFIED => __( 'Verified', 'c1ph-registration' ),
			self::STATUS_REJECTED => __( 'Rejected', 'c1ph-registration' ),
		);
	}

	public static function eid_exists( $eid ) {
		global $wpdb;
		$table = self::table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE eid = %s LIMIT 1", $eid ) );
	}

	public static function email_exists( $email ) {
		global $wpdb;
		$table = self::table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE email = %s LIMIT 1", $email ) );
	}

	/**
	 * @return int|false Insert id, or false on failure (including a duplicate key race).
	 */
	public static function insert( array $data ) {
		global $wpdb;

		$ok = $wpdb->insert(
			self::table(),
			array(
				'reg_code'   => $data['reg_code'],
				'eid'        => $data['eid'],
				'email'      => $data['email'],
				'first_name' => $data['first_name'],
				'last_name'  => $data['last_name'],
				'attendance' => $data['attendance'],
				'consent'    => 1,
				'status'     => self::STATUS_PENDING,
				'ip_address' => $data['ip_address'],
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * @param array $args search, attendance, status, orderby, order, per_page, page. per_page 0 = all.
	 * @return array{rows: array, total: int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$table = self::table();

		$args = wp_parse_args(
			$args,
			array(
				'search'     => '',
				'attendance' => '',
				'status'     => '',
				'orderby'    => 'created_at',
				'order'      => 'DESC',
				'per_page'   => 50,
				'page'       => 1,
			)
		);

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(eid LIKE %s OR email LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR reg_code LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if ( array_key_exists( $args['attendance'], self::attendance_labels() ) ) {
			$where[]  = 'attendance = %s';
			$params[] = $args['attendance'];
		}
		if ( array_key_exists( $args['status'], self::status_labels() ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}

		$allowed_orderby = array( 'id', 'eid', 'email', 'first_name', 'last_name', 'attendance', 'status', 'created_at' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'created_at';
		$order           = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$where_sql = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );

		$sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order}";
		if ( (int) $args['per_page'] > 0 ) {
			$per_page = (int) $args['per_page'];
			$offset   = max( 0, ( (int) $args['page'] - 1 ) * $per_page );
			$sql     .= " LIMIT {$per_page} OFFSET {$offset}";
		}

		$rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );

		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	public static function counts() {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( "SELECT attendance, COUNT(*) AS n FROM {$table} GROUP BY attendance", ARRAY_A );

		$counts = array(
			'total'                  => 0,
			self::ATTENDANCE_ONSITE  => 0,
			self::ATTENDANCE_VIRTUAL => 0,
		);
		foreach ( (array) $rows as $row ) {
			$counts[ $row['attendance'] ] = (int) $row['n'];
			$counts['total']             += (int) $row['n'];
		}
		return $counts;
	}

	public static function set_status( array $ids, $status ) {
		global $wpdb;
		if ( ! $ids || ! array_key_exists( $status, self::status_labels() ) ) {
			return 0;
		}
		$ids          = array_map( 'absint', $ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$table        = self::table();
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %s WHERE id IN ({$placeholders})", array_merge( array( $status ), $ids ) ) );
	}

	public static function get_by_ids( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$table        = self::table();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id IN ({$placeholders})", $ids ), ARRAY_A );
	}

	public static function mark_ticket_sent( $id ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'ticket_sent_at' => current_time( 'mysql' ) ), array( 'id' => (int) $id ), array( '%s' ), array( '%d' ) );
	}

	public static function delete( array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return 0;
		}
		$ids          = array_map( 'absint', $ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$table        = self::table();
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", $ids ) );
	}
}
