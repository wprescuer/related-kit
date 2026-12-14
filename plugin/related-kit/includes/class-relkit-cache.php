<?php
/**
 * Relevance cache: one table with an index on both sides of each pair, so a
 * post's own list and every list that contains it can be cleared cheaply.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cache table access.
 */
class RelKit_Cache {

	const DB_VERSION = '1';
	const GROUP      = 'relkit';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'relkit_cache';
	}

	/**
	 * Create or upgrade the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
reference_id bigint(20) unsigned NOT NULL default '0',
related_id bigint(20) unsigned NOT NULL default '0',
score float unsigned NOT NULL default '0',
computed datetime NOT NULL default '1970-01-01 00:00:00',
PRIMARY KEY  (reference_id,related_id),
KEY related_id (related_id)
) {$charset};"
		);
		update_option( 'relkit_db_version', self::DB_VERSION, true );
	}

	/**
	 * Install when the stored schema version differs.
	 */
	public static function maybe_install() {
		if ( get_option( 'relkit_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Object-cache key for a reference post.
	 *
	 * @param int $reference_id Post ID.
	 * @return string
	 */
	private static function key( $reference_id ) {
		return 'list:' . (int) $reference_id . ':' . wp_cache_get_last_changed( self::GROUP );
	}

	/**
	 * Maximum age of a stored list in seconds (0 = no limit).
	 *
	 * @return int
	 */
	public static function max_age() {
		return (int) apply_filters( 'relkit_cache_max_age', 30 * DAY_IN_SECONDS );
	}

	/**
	 * Stored list for a reference post.
	 *
	 * @param int $reference_id Post ID.
	 * @return array|null Ordered array of array( 'ID' => int, 'score' => string ), empty array when
	 *                    the post has no related posts, null when nothing (fresh) is stored.
	 */
	public static function get( $reference_id ) {
		$reference_id = (int) $reference_id;
		$found        = false;
		$cached       = wp_cache_get( self::key( $reference_id ), self::GROUP, false, $found );
		if ( $found && is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, result goes into the object cache below.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT related_id, score, computed FROM %i WHERE reference_id = %d ORDER BY score DESC, related_id ASC', self::table(), $reference_id ), ARRAY_A );
		if ( $wpdb->last_error || ! $rows ) {
			return null;
		}
		$max_age = self::max_age();
		if ( $max_age > 0 ) {
			$computed = strtotime( $rows[0]['computed'] . ' UTC' );
			if ( $computed && $computed < time() - $max_age ) {
				return null;
			}
		}
		$list = array();
		foreach ( $rows as $row ) {
			if ( 0 === (int) $row['related_id'] ) {
				continue;
			}
			$list[] = array(
				'ID'    => (int) $row['related_id'],
				'score' => $row['score'],
			);
		}
		wp_cache_set( self::key( $reference_id ), $list, self::GROUP, HOUR_IN_SECONDS );
		return $list;
	}

	/**
	 * Store a list (replaces the old one). An empty list stores a "none" marker.
	 *
	 * @param int   $reference_id Post ID.
	 * @param array $list         Array of array( 'ID' => int, 'score' => float ).
	 */
	public static function set( $reference_id, array $list ) {
		global $wpdb;
		$reference_id = (int) $reference_id;
		$now          = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table write.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE reference_id = %d', self::table(), $reference_id ) );
		if ( ! $list ) {
			$list = array(
				array(
					'ID'    => 0,
					'score' => 0,
				),
			);
		}
		$values = array();
		foreach ( $list as $row ) {
			$values[] = $wpdb->prepare( '(%d, %d, %f, %s)', $reference_id, (int) $row['ID'], max( 0, (float) $row['score'] ), $now );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- every value tuple is prepared above.
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (reference_id, related_id, score, computed) VALUES ', self::table() ) . implode( ',', $values ) );
		wp_cache_delete( self::key( $reference_id ), self::GROUP );
	}

	/**
	 * Clear the stored lists of some reference posts.
	 *
	 * @param int[] $reference_ids Post IDs.
	 */
	public static function clear( $reference_ids ) {
		global $wpdb;
		$ids = array_values( array_filter( wp_parse_id_list( $reference_ids ) ) );
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$ph = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $ph is a list of %d placeholders.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE reference_id IN ($ph)", array_merge( array( self::table() ), $chunk ) ) );
			foreach ( $chunk as $id ) {
				wp_cache_delete( self::key( $id ), self::GROUP );
			}
		}
	}

	/**
	 * Reference posts whose stored list contains a post.
	 *
	 * @param int $post_id Post ID.
	 * @return int[]
	 */
	public static function listing( $post_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reverse lookup on an indexed column, must be fresh.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT reference_id FROM %i WHERE related_id = %d', self::table(), (int) $post_id ) ) );
	}

	/**
	 * Empty the whole cache.
	 */
	public static function flush() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- emptying our own cache table.
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::table() ) );
		wp_cache_set_last_changed( self::GROUP );
	}

	/**
	 * Numbers for the Tools tab.
	 *
	 * @return array
	 */
	public static function stats() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin statistics.
		$refs = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT reference_id) FROM %i', self::table() ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin statistics.
		$pairs = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE related_id <> 0', self::table() ) );
		return array(
			'references' => $refs,
			'pairs'      => $pairs,
		);
	}

	/**
	 * Published posts of the given types that have no stored list yet.
	 *
	 * @param string[] $types Post types.
	 * @param int      $limit Max IDs.
	 * @return int[]
	 */
	public static function uncached( array $types, $limit ) {
		global $wpdb;
		if ( ! $types ) {
			return array();
		}
		$ph = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $ph holds one %s per post type and the replacements array matches it; admin batch tool.
		$sql = $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} AS p LEFT JOIN %i AS c ON c.reference_id = p.ID WHERE p.post_status = 'publish' AND p.post_type IN ($ph) AND c.reference_id IS NULL ORDER BY p.ID DESC LIMIT %d", array_merge( array( self::table() ), $types, array( (int) $limit ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		return array_map( 'intval', (array) $wpdb->get_col( $sql ) );
	}

	/**
	 * Drop the table (uninstall).
	 */
	public static function drop() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall removes our own table.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) );
		delete_option( 'relkit_db_version' );
	}
}
