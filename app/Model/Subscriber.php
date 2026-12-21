<?php
namespace NiroRoadmap\Model;

defined( 'ABSPATH' ) || exit;

use WP_Error;

/**
 * People who asked to hear about an item: email (+ user ID) only, and only confirmed rows are mailed.
 */
class Subscriber {

	const SCHEMA_VERSION = '1';

	const SCHEMA_OPTION = 'niroroadmap_subscribers_schema';

	/**
	 * Days an unconfirmed address is kept.
	 */
	const UNCONFIRMED_DAYS = 7;

	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'niroroadmap_subscribers';
	}

	/**
	 * Whether subscriptions are turned on in Settings.
	 */
	public static function enabled() {
		return (bool) niroroadmap_get_setting( 'notify_enabled' );
	}

	/**
	 * Create or update the table. Does nothing once it is up to date.
	 */
	public static function maybe_create_table() {
		if ( self::SCHEMA_VERSION === get_option( self::SCHEMA_OPTION ) ) {
			return;
		}

		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// `last_log` is the status log row this subscriber was last told about.
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				item_id bigint(20) unsigned NOT NULL,
				email varchar(100) NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				token char(32) NOT NULL,
				last_log bigint(20) unsigned NOT NULL DEFAULT 0,
				confirmed_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY item_email (item_id,email),
				KEY email (email)
			) {$charset};"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check.
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );
		}
	}

	/**
	 * Subscribe an address to an item, or return the subscription it already has.
	 *
	 * @param int    $item_id   Item ID.
	 * @param string $email     Email address.
	 * @param int    $user_id   Logged-in subscriber, or 0 for a guest.
	 * @param bool   $confirmed Whether the address needs no confirmation (a logged-in user's own).
	 * @return object|WP_Error The row.
	 */
	public static function subscribe( $item_id, $email, $user_id = 0, $confirmed = false ) {
		global $wpdb;

		$email = strtolower( sanitize_email( $email ) );

		if ( ! is_email( $email ) || strlen( $email ) > 100 ) {
			return new WP_Error( 'subscribe_email', __( 'Please enter a valid email address.', 'niroroadmap' ), array( 'status' => 400 ) );
		}

		self::purge_unconfirmed();

		$now = gmdate( 'Y-m-d H:i:s' );

		// Changes made before subscribing are never mailed.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table; the unique index decides who is first.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . self::table() . ' ( item_id, email, user_id, token, last_log, confirmed_at, created_at ) VALUES ( %d, %s, %d, %s, %d, ' . ( $confirmed ? '%s' : 'NULL' ) . ', %s )',
				array_merge(
					array( (int) $item_id, $email, (int) $user_id, bin2hex( random_bytes( 16 ) ), self::latest_log( $item_id ) ),
					$confirmed ? array( $now ) : array(),
					array( $now )
				)
			)
		);

		$row = self::find_by_email( $item_id, $email );

		if ( ! $row ) {
			return new WP_Error( 'subscribe_failed', __( 'You could not be subscribed. Please try again.', 'niroroadmap' ), array( 'status' => 500 ) );
		}

		if ( $confirmed && ( ! $row->confirmed_at || (int) $row->user_id !== (int) $user_id ) ) {
			self::confirm( $row, $user_id );
			$row = self::find( $row->id );
		}

		return $row;
	}

	/**
	 * A subscription by ID.
	 *
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) );
	}

	/**
	 * A subscription by ID, only when the token from the email link matches.
	 *
	 * @param int    $id    Subscription ID.
	 * @param string $token Token from the link.
	 * @return object|null
	 */
	public static function verify( $id, $token ) {
		$row = self::find( (int) $id );

		return $row && is_string( $token ) && hash_equals( $row->token, $token ) ? $row : null;
	}

	public static function find_by_email( $item_id, $email ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE item_id = %d AND email = %s', $item_id, strtolower( $email ) ) );
	}

	/**
	 * The confirmed subscription of a logged-in user, by user ID or by their account email.
	 *
	 * @return object|null
	 */
	public static function for_user( $item_id, $user_id ) {
		global $wpdb;

		$user = get_userdata( (int) $user_id );

		if ( ! $user ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE item_id = %d AND confirmed_at IS NOT NULL AND ( user_id = %d OR email = %s ) LIMIT 1', $item_id, $user->ID, strtolower( $user->user_email ) ) );
	}

	/**
	 * Mark a subscription confirmed. Confirming again changes nothing.
	 */
	public static function confirm( $row, $user_id = 0 ) {
		global $wpdb;

		$data = array( 'confirmed_at' => $row->confirmed_at ? $row->confirmed_at : gmdate( 'Y-m-d H:i:s' ) );

		if ( $user_id ) {
			$data['user_id'] = (int) $user_id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$wpdb->update( self::table(), $data, array( 'id' => (int) $row->id ) );
	}

	public static function delete( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Remove every subscription of an address.
	 *
	 * @return int Rows removed.
	 */
	public static function delete_email( $email ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		return (int) $wpdb->delete( self::table(), array( 'email' => strtolower( $email ) ), array( '%s' ) );
	}

	public static function delete_for_item( $item_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cleanup.
		$wpdb->delete( self::table(), array( 'item_id' => (int) $item_id ), array( '%d' ) );
	}

	/**
	 * Every subscription of an address, for the personal data tools.
	 *
	 * @return object[]
	 */
	public static function for_email( $email ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE email = %s ORDER BY id ASC', strtolower( $email ) ) );
	}

	/**
	 * Every subscription of an item, newest first, for the admin.
	 *
	 * @return object[]
	 */
	public static function for_item( $item_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE item_id = %d ORDER BY id DESC', $item_id ) );
	}

	/**
	 * Confirmed subscribers of an item.
	 */
	public static function count( $item_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE item_id = %d AND confirmed_at IS NOT NULL', $item_id ) );
	}

	/**
	 * Confirmed subscribers not yet told about a status log row.
	 *
	 * @param int $item_id Item ID.
	 * @param int $log_id  Status log row.
	 * @param int $limit   Most rows to return.
	 * @return object[]
	 */
	public static function due( $item_id, $log_id, $limit ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE item_id = %d AND confirmed_at IS NOT NULL AND last_log < %d ORDER BY id ASC LIMIT %d', $item_id, $log_id, max( 1, (int) $limit ) ) );
	}

	/**
	 * Confirmed subscribers of an item after a given row ID, for batches that have no log row.
	 *
	 * @return object[]
	 */
	public static function confirmed_after( $item_id, $after, $limit ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE item_id = %d AND confirmed_at IS NOT NULL AND id > %d ORDER BY id ASC LIMIT %d', $item_id, $after, max( 1, (int) $limit ) ) );
	}

	/**
	 * Take a subscriber's turn for a status log row. Only one caller ever gets true, so no change is mailed twice.
	 */
	public static function claim( $id, $log_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET last_log = %d WHERE id = %d AND last_log < %d', $log_id, $id, $log_id ) );
	}

	/**
	 * The newest status log row of an item, or 0.
	 */
	public static function latest_log( $item_id ) {
		$rows = Status_Log::for_item( $item_id, 'DESC', 1 );

		return $rows ? (int) $rows[0]->id : 0;
	}

	/**
	 * Forget addresses that were never confirmed.
	 */
	private static function purge_unconfirmed() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE confirmed_at IS NULL AND created_at < %s', gmdate( 'Y-m-d H:i:s', time() - self::UNCONFIRMED_DAYS * DAY_IN_SECONDS ) ) );
	}
}
