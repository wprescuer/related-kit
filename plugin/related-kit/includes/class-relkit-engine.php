<?php
/**
 * Relevance engine.
 *
 * The score is the one YARPP 5.30.11 computes, so lists do not change when
 * switching. It is the sum of:
 *
 *   MATCH(post_content) AGAINST(body keywords)  * body weight
 * + MATCH(post_title)   AGAINST(title keywords) * title weight
 * + number of shared terms in each taxonomy      * that taxonomy's weight
 *
 * The total is rounded to 4 decimals and kept when it is at least the threshold.
 *
 * Unlike YARPP, which scores every row of the posts table, only candidates
 * found through indexes are scored. Candidates are posts that share a weighted
 * term (term_relationships, by term_taxonomy_id) or that match the keywords
 * (MATCH ... AGAINST in a WHERE clause, which uses the FULLTEXT index). With
 * non-negative weights and a threshold of at least 0.1, any post that can
 * reach the threshold is a candidate, so the result is identical.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Scoring, keywords and cache maintenance.
 */
class RelKit_Engine {

	/**
	 * Options that, when passed with a value other than the setting, bypass the cache.
	 *
	 * @var string[]
	 */
	private static $magic = array( 'limit', 'threshold', 'show_pass_post', 'past_only', 'weight', 'exclude', 'require_tax', 'recent' );

	/**
	 * Options with an rss_ variant.
	 *
	 * @var string[]
	 */
	private static $rss_variants = array( 'limit', 'template', 'excerpt_length', 'before_title', 'after_title', 'before_post', 'after_post', 'before_related', 'after_related', 'no_results', 'order', 'thumbnails_heading', 'thumbnails_default', 'show_excerpt' );

	/**
	 * True while the reference post's content is being filtered for keywords.
	 *
	 * @var bool
	 */
	public static $discovering = false;

	/**
	 * Post IDs whose neighbourhood must be refreshed at shutdown.
	 *
	 * @var int[]
	 */
	private static $queue = array();

	/**
	 * Last SQL statement (debugging and tests).
	 *
	 * @var string
	 */
	public static $last_sql = '';

	/**
	 * Merge call arguments with the settings (YARPP::parse_args semantics).
	 *
	 * @param array    $args Arguments.
	 * @param string[] $keys Keys wanted.
	 * @return array
	 */
	public static function parse_args( $args, $keys ) {
		$args = is_array( $args ) ? $args : array();
		if ( ! isset( $args['domain'] ) ) {
			$args['domain'] = 'website';
		}
		if ( isset( $args['limit'] ) && $args['limit'] ) {
			if ( false !== filter_var( $args['limit'], FILTER_VALIDATE_INT ) ) {
				$args['limit'] = (int) $args['limit'];
			} else {
				unset( $args['limit'] );
			}
		}
		$out = array();
		foreach ( $keys as $key ) {
			if ( 'rss' === $args['domain'] && in_array( $key, self::$rss_variants, true ) ) {
				$default = RelKit_Settings::get( 'rss_' . $key );
			} else {
				$default = RelKit_Settings::get( $key );
			}
			$out[ $key ] = ( isset( $args[ $key ] ) && $args[ $key ] !== $default ) ? $args[ $key ] : $default;
			if ( 'weight' === $key && ! isset( $out[ $key ]['tax'] ) ) {
				$out[ $key ]          = (array) $out[ $key ];
				$out[ $key ]['tax'] = array();
			}
		}
		return $out;
	}

	/**
	 * Decode JSON passed for array options (shortcode attributes).
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public static function normalize_args( $args ) {
		$args = is_array( $args ) ? $args : array();
		foreach ( array( 'weight', 'require_tax' ) as $key ) {
			if ( isset( $args[ $key ] ) && is_string( $args[ $key ] ) && '' !== $args[ $key ] ) {
				$decoded = json_decode( $args[ $key ], true );
				$args[ $key ] = is_array( $decoded ) ? $decoded : null;
				if ( null === $args[ $key ] ) {
					unset( $args[ $key ] );
				}
			}
		}
		return $args;
	}

	/**
	 * Whether these arguments can use the stored lists.
	 *
	 * @param array $args Arguments.
	 * @return bool
	 */
	public static function can_use_cache( $args ) {
		$settings = RelKit_Settings::get();
		foreach ( self::$magic as $key ) {
			if ( ! isset( $args[ $key ] ) ) {
				continue;
			}
			if ( 'limit' === $key ) {
				if ( (int) $args['limit'] <= self::cache_size() ) {
					continue;
				}
				return false;
			}
			if ( $args[ $key ] !== $settings[ $key ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * How many related posts are stored per post.
	 *
	 * @return int
	 */
	public static function cache_size() {
		return max( (int) RelKit_Settings::get( 'limit' ), (int) RelKit_Settings::get( 'rss_limit' ) );
	}

	/**
	 * Related posts for a reference post, best first.
	 *
	 * @param int   $reference_id Post ID.
	 * @param array $args         Arguments.
	 * @return array Array of array( 'ID' => int, 'score' => string|float ).
	 */
	public static function related_ids( $reference_id, $args = array() ) {
		$reference_id = (int) $reference_id;
		$parent       = wp_is_post_revision( $reference_id );
		if ( $parent ) {
			$reference_id = (int) $parent;
		}
		if ( $reference_id <= 0 || self::$discovering ) {
			return array();
		}
		$args = self::normalize_args( $args );
		if ( self::can_use_cache( $args ) ) {
			$list = RelKit_Cache::get( $reference_id );
			if ( null === $list ) {
				$list = self::compute( $reference_id, array(), self::cache_size() );
				RelKit_Cache::set( $reference_id, $list );
				$list = RelKit_Cache::get( $reference_id );
				$list = null === $list ? array() : $list;
			}
			return $list;
		}
		$p = self::parse_args( $args, array( 'limit' ) );
		return self::compute( $reference_id, $args, max( (int) $p['limit'], (int) RelKit_Settings::get( 'rss_limit' ) ) );
	}

	/**
	 * Post types to relate for a reference post (YARPP::get_query_post_types).
	 *
	 * @param WP_Post|int|null $reference Reference post.
	 * @param array            $args      Arguments.
	 * @return string[]
	 */
	public static function query_post_types( $reference, $args = array() ) {
		$include = wp_parse_list( (string) RelKit_Settings::get( 'include_post_type' ) );
		if ( isset( $args['post_type'] ) ) {
			$types = wp_parse_list( $args['post_type'] );
		} elseif ( ! RelKit_Settings::get( 'cross_relate' ) ) {
			$current = get_post_type( $reference );
			$types   = in_array( $current, $include, true ) ? array( $current ) : array( '' );
		} elseif ( ! empty( $include ) ) {
			$types = $include;
		} else {
			$types = array_keys( RelKit_Settings::post_types() );
		}
		$domain = isset( $args['domain'] ) ? $args['domain'] : null;
		$types  = apply_filters( 'relkit_map_post_types', $types, $domain );
		if ( RelKit_Plugin::compat() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter, kept for themes switching from YARPP.
			$types = apply_filters( 'yarpp_map_post_types', $types, $domain );
		}
		return array_map( 'strval', (array) $types );
	}

	/**
	 * Which FULLTEXT indexes exist on the posts table.
	 *
	 * @param bool $refresh Re-read from the database.
	 * @return array array( 'title' => index name|'', 'body' => index name|'' )
	 */
	public static function fulltext( $refresh = false ) {
		$stored = get_option( 'relkit_fulltext' );
		if ( ! $refresh && is_array( $stored ) && isset( $stored['title'], $stored['body'] ) ) {
			return $stored;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check; the result is stored in an option.
		$rows    = (array) $wpdb->get_results( "SHOW INDEX FROM {$wpdb->posts} WHERE Index_type = 'FULLTEXT'", ARRAY_A );
		$columns = array();
		foreach ( $rows as $row ) {
			$columns[ $row['Key_name'] ][] = $row['Column_name'];
		}
		$out = array(
			'title' => '',
			'body'  => '',
		);
		foreach ( $columns as $name => $cols ) {
			if ( array( 'post_title' ) === $cols && ( '' === $out['title'] || 0 === strpos( $name, 'relkit_' ) ) ) {
				$out['title'] = $name;
			}
			if ( array( 'post_content' ) === $cols && ( '' === $out['body'] || 0 === strpos( $name, 'relkit_' ) ) ) {
				$out['body'] = $name;
			}
		}
		update_option( 'relkit_fulltext', $out, true );
		return $out;
	}

	/**
	 * Create the FULLTEXT indexes that are missing (explicit admin action).
	 *
	 * @return bool True when both exist afterwards.
	 */
	public static function create_indexes() {
		global $wpdb;
		$have    = self::fulltext( true );
		$created = (array) get_option( 'relkit_created_indexes', array() );
		$hide    = $wpdb->hide_errors();
		if ( '' === $have['title'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- explicit admin action: adds a FULLTEXT index for title matching.
			if ( false !== $wpdb->query( "ALTER TABLE {$wpdb->posts} ADD FULLTEXT relkit_title (post_title)" ) ) {
				$created[] = 'relkit_title';
			}
		}
		if ( '' === $have['body'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- explicit admin action: adds a FULLTEXT index for content matching.
			if ( false !== $wpdb->query( "ALTER TABLE {$wpdb->posts} ADD FULLTEXT relkit_content (post_content)" ) ) {
				$created[] = 'relkit_content';
			}
		}
		$wpdb->show_errors( $hide );
		update_option( 'relkit_created_indexes', array_values( array_unique( $created ) ), false );
		$now = self::fulltext( true );
		RelKit_Cache::flush();
		return '' !== $now['title'] && '' !== $now['body'];
	}

	/**
	 * Drop the indexes Related Kit created (uninstall with data removal).
	 */
	public static function drop_own_indexes() {
		global $wpdb;
		$have = self::fulltext( true );
		foreach ( (array) get_option( 'relkit_created_indexes', array() ) as $name ) {
			if ( in_array( $name, array( 'relkit_title', 'relkit_content' ), true ) && in_array( $name, $have, true ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall removes only our own index; $name is one of two fixed names.
				$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX %i', $wpdb->posts, $name ) );
			}
		}
		delete_option( 'relkit_created_indexes' );
		delete_option( 'relkit_fulltext' );
	}

	/**
	 * Weights with title/body removed when their index is missing.
	 *
	 * @param array $weight Weights.
	 * @return array
	 */
	public static function effective_weight( $weight ) {
		$weight = is_array( $weight ) ? $weight : array();
		$ft     = self::fulltext();
		if ( '' === $ft['title'] ) {
			unset( $weight['title'] );
		}
		if ( '' === $ft['body'] ) {
			unset( $weight['body'] );
		}
		return $weight;
	}

	/**
	 * Run the relevance query.
	 *
	 * @param int   $reference_id Post ID.
	 * @param array $args         Arguments.
	 * @param int   $limit        Rows wanted.
	 * @return array
	 */
	public static function compute( $reference_id, $args, $limit ) {
		global $wpdb;
		$reference = get_post( $reference_id );
		if ( ! $reference instanceof WP_Post ) {
			return array();
		}
		$o = self::parse_args( $args, array( 'threshold', 'show_pass_post', 'past_only', 'weight', 'require_tax', 'exclude', 'recent', 'include_sticky_posts' ) );

		$weight  = self::effective_weight( $o['weight'] );
		$tax_w   = isset( $weight['tax'] ) && is_array( $weight['tax'] ) ? $weight['tax'] : array();
		$require = is_array( $o['require_tax'] ) ? $o['require_tax'] : array();
		$w_body  = isset( $weight['body'] ) ? (int) $weight['body'] : 0;
		$w_title = isset( $weight['title'] ) ? (int) $weight['title'] : 0;
		if ( ! $w_body && ! $w_title && ! $tax_w && ! $require ) {
			return array();
		}

		$keywords = array(
			'body'  => $w_body ? self::body_keywords( $reference->ID ) : '',
			'title' => $w_title ? self::title_keywords( $reference->ID ) : '',
		);

		$score  = 'ROUND(0';
		$sources = array();
		$restrict = true;
		if ( $w_body ) {
			$score .= $wpdb->prepare( ' + (MATCH (p.post_content) AGAINST (%s)) * %d', $keywords['body'], $w_body );
			$restrict = $restrict && $w_body > 0;
			if ( '' !== trim( $keywords['body'] ) ) {
				$sources[] = $wpdb->prepare( "SELECT ID AS cid FROM {$wpdb->posts} WHERE MATCH (post_content) AGAINST (%s)", $keywords['body'] );
			}
		}
		if ( $w_title ) {
			$score .= $wpdb->prepare( ' + (MATCH (p.post_title) AGAINST (%s)) * %d', $keywords['title'], $w_title );
			$restrict = $restrict && $w_title > 0;
			if ( '' !== trim( $keywords['title'] ) ) {
				$sources[] = $wpdb->prepare( "SELECT ID AS cid FROM {$wpdb->posts} WHERE MATCH (post_title) AGAINST (%s)", $keywords['title'] );
			}
		}
		$weighted_tt = array();
		foreach ( $tax_w as $tax => $w ) {
			$tt     = self::term_tt_ids( $reference->ID, $tax );
			$score .= ' + ' . self::tax_criteria( $tt ) . ' * ' . (int) $w;
			if ( (int) $w > 0 ) {
				$weighted_tt = array_merge( $weighted_tt, $tt );
			} elseif ( (int) $w < 0 ) {
				$restrict = false;
			}
		}
		$score .= ',4)';
		if ( $weighted_tt ) {
			$sources[] = "SELECT object_id AS cid FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN (" . implode( ',', array_map( 'absint', array_unique( $weighted_tt ) ) ) . ')';
		}
		if ( $restrict && ! $sources ) {
			// Nothing can score above zero.
			return array();
		}

		$exclude_tt = wp_parse_id_list( $o['exclude'] );
		$need_terms = $exclude_tt || $tax_w || $require;

		$sql  = $wpdb->prepare( 'SELECT %d AS reference_id, p.ID, ', $reference->ID ) . $score . ' AS score';
		$sql .= $restrict
			? ' FROM (' . implode( ' UNION ', $sources ) . ") AS relkit_c INNER JOIN {$wpdb->posts} AS p ON p.ID = relkit_c.cid"
			: " FROM {$wpdb->posts} AS p";
		if ( $need_terms ) {
			$sql .= " LEFT JOIN {$wpdb->term_relationships} AS terms ON ( terms.object_id = p.ID )";
		}
		$sql .= " WHERE p.post_status IN ( 'publish', 'static' )";
		if ( $o['past_only'] ) {
			$sql .= $wpdb->prepare( ' AND p.post_date <= %s', $reference->post_date );
		}
		if ( ! $o['show_pass_post'] ) {
			$sql .= " AND p.post_password = ''";
		}
		$recent = RelKit_Settings::parse_recent( $o['recent'] );
		if ( $recent ) {
			if ( 'month' === $recent[1] ) {
				$sql .= $wpdb->prepare( ' AND p.post_date > DATE_SUB( NOW(), INTERVAL %d MONTH )', $recent[0] );
			} elseif ( 'week' === $recent[1] ) {
				$sql .= $wpdb->prepare( ' AND p.post_date > DATE_SUB( NOW(), INTERVAL %d WEEK )', $recent[0] );
			} else {
				$sql .= $wpdb->prepare( ' AND p.post_date > DATE_SUB( NOW(), INTERVAL %d DAY )', $recent[0] );
			}
		}
		$types = self::query_post_types( $reference, $args );
		$sql  .= ' AND p.post_type IN (' . implode( ',', array_map( array( __CLASS__, 'quote' ), $types ) ) . ')';

		$not_in = array( (int) $reference->ID );
		$sticky = isset( $args['show_sticky_posts'] ) ? $args['show_sticky_posts'] : $o['include_sticky_posts'];
		if ( ! $sticky ) {
			$not_in = array_merge( $not_in, wp_parse_id_list( get_option( 'sticky_posts', array() ) ) );
		}
		$not_in = apply_filters( 'relkit_post_ids_to_exclude', $not_in, $reference->ID );
		if ( RelKit_Plugin::compat() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter, kept for themes switching from YARPP.
			$not_in = apply_filters( 'yarpp_post_ids_to_exclude', $not_in, $reference->ID );
		}
		$sql .= ' AND p.ID NOT IN (' . implode( ',', array_map( 'absint', (array) $not_in ) ) . ')';
		$sql .= ' GROUP BY p.ID';
		$sql .= $wpdb->prepare( ' HAVING score >= %f AND p.ID != 0', (float) number_format( max( (float) $o['threshold'], 0.1 ), 2, '.', '' ) );
		if ( $exclude_tt ) {
			$sql .= ' AND BIT_OR( terms.term_taxonomy_id IN (' . implode( ',', $exclude_tt ) . ') ) = 0';
		}
		$ref_taxes = get_object_taxonomies( $reference->post_type, 'names' );
		foreach ( $require as $tax => $number ) {
			if ( in_array( $tax, $ref_taxes, true ) ) {
				$sql .= ' AND ' . self::tax_criteria( self::term_tt_ids( $reference->ID, $tax ) ) . $wpdb->prepare( ' >= %d', (int) $number );
			}
		}
		$sql .= $wpdb->prepare( ' ORDER BY score DESC, p.ID ASC LIMIT %d', max( 1, (int) $limit ) );

		self::$last_sql = $sql;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- every fragment is passed through $wpdb->prepare(), absint(), quote() or is a fixed string (quote() is $wpdb->prepare( %s )); results are stored in the relevance cache.
		$rows = (array) $wpdb->get_results( $sql, ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'ID'    => (int) $row['ID'],
				'score' => $row['score'],
			);
		}
		return $out;
	}

	/**
	 * Quote a string for SQL.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function quote( $value ) {
		global $wpdb;
		return $wpdb->prepare( '%s', $value );
	}

	/**
	 * Term taxonomy IDs of a post in a taxonomy.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function term_tt_ids( $post_id, $taxonomy ) {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return array();
		}
		return array_map( 'absint', wp_list_pluck( $terms, 'term_taxonomy_id' ) );
	}

	/**
	 * SQL counting shared terms.
	 *
	 * @param int[] $tt_ids Term taxonomy IDs.
	 * @return string
	 */
	private static function tax_criteria( $tt_ids ) {
		if ( ! $tt_ids ) {
			return '(1 = 0)';
		}
		return 'COUNT(DISTINCT IF( terms.term_taxonomy_id IN (' . implode( ',', array_map( 'absint', $tt_ids ) ) . '), terms.term_taxonomy_id, NULL ))';
	}

	/**
	 * Title keywords.
	 *
	 * @param int $id  Post ID.
	 * @param int $max Max words.
	 * @return string
	 */
	public static function title_keywords( $id, $max = 20 ) {
		$kw = self::extract_keywords( get_the_title( $id ), $max, $id );
		$kw = apply_filters( 'relkit_title_keywords', $kw, $max, $id );
		if ( RelKit_Plugin::compat() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter, kept for themes switching from YARPP.
			$kw = apply_filters( 'yarpp_title_keywords', $kw, $max, $id );
		}
		return (string) $kw;
	}

	/**
	 * Body keywords (from the filtered content, as YARPP does).
	 *
	 * @param int $id  Post ID.
	 * @param int $max Max words.
	 * @return string
	 */
	public static function body_keywords( $id, $max = 20 ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return '';
		}
		$was               = self::$discovering;
		self::$discovering = true;
		$content           = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		self::$discovering = $was;
		$kw                = self::extract_keywords( $content, $max, $id );
		$kw                = apply_filters( 'relkit_body_keywords', $kw, $max, $id );
		if ( RelKit_Plugin::compat() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter, kept for themes switching from YARPP.
			$kw = apply_filters( 'yarpp_body_keywords', $kw, $max, $id );
		}
		return (string) $kw;
	}

	/**
	 * Stop words for the configured language.
	 *
	 * @return string[]
	 */
	private static function stopwords() {
		static $words = null;
		if ( null !== $words ) {
			return $words;
		}
		// Same choice as YARPP: the legacy WPLANG constant, else English.
		$map    = array(
			'de' => 'de_DE',
			'it' => 'it_IT',
			'pl' => 'pl_PL',
			'bg' => 'bg_BG',
			'fr' => 'fr_FR',
			'cs' => 'cs_CZ',
			'nl' => 'nl_NL',
		);
		$lang   = defined( 'WPLANG' ) ? substr( (string) constant( 'WPLANG' ), 0, 2 ) : '';
		$locale = isset( $map[ $lang ] ) ? $map[ $lang ] : 'en_US';
		$locale = (string) apply_filters( 'relkit_stopwords_locale', $locale );
		$file   = RELKIT_DIR . '/includes/stopwords/words-' . preg_replace( '/[^A-Za-z_]/', '', $locale ) . '.php';
		$words  = file_exists( $file ) ? (array) include $file : array();
		$words  = (array) apply_filters( 'relkit_stopwords', $words, $locale );
		if ( RelKit_Plugin::compat() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter, kept for themes switching from YARPP.
			$words = (array) apply_filters( 'yarpp_keywords_overused_words', $words );
		}
		return $words;
	}

	/**
	 * The 20 most frequent words of an HTML string, minus stop words (YARPP algorithm).
	 *
	 * @param string $html HTML.
	 * @param int    $max  Max words.
	 * @param int    $id   Post ID.
	 * @return string
	 */
	public static function extract_keywords( $html, $max = 20, $id = 0 ) {
		$pre = apply_filters( 'relkit_extract_keywords', false, $html, $max, $id );
		if ( ! $pre && RelKit_Plugin::compat() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter, kept for themes switching from YARPP.
			$pre = apply_filters( 'yarpp_extract_keywords', false, $html, $max, $id );
		}
		if ( $pre ) {
			return (string) $pre;
		}
		// strip_tags() rather than wp_strip_all_tags(): the same words as YARPP must be kept.
		$text = preg_replace( '/&(#x[0-9a-f]+|#[0-9]+|[a-zA-Z]+);/', '', strip_tags( (string) $html ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- keyword parity with YARPP.
		$text = str_replace( html_entity_decode( '&#173;', ENT_NOQUOTES, 'UTF-8' ), '', $text );

		$charset = get_option( 'blog_charset' );
		if ( function_exists( 'mb_split' ) && ! empty( $charset ) ) {
			mb_regex_encoding( $charset );
			$list = mb_split( '\s*\W+\s*', mb_strtolower( $text, $charset ) );
		} else {
			$list = preg_split( '%\s*\W+\s*%', strtolower( $text ) );
		}
		$tokens = array_count_values( (array) $list );
		foreach ( self::stopwords() as $word ) {
			unset( $tokens[ $word ] );
		}
		foreach ( array_keys( $tokens ) as $word ) {
			if ( function_exists( 'mb_strlen' ) ) {
				if ( mb_strlen( (string) $word ) < 2 ) {
					unset( $tokens[ $word ] );
				}
			} elseif ( strlen( (string) $word ) < 2 ) {
				unset( $tokens[ $word ] );
			}
		}
		arsort( $tokens, SORT_NUMERIC );
		$types = array_keys( $tokens );
		if ( count( $types ) > $max ) {
			$types = array_slice( $types, 0, $max );
		}
		return implode( ' ', $types );
	}

	/*
	 * ------------------------------------------------------------------
	 * Cache maintenance.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Register invalidation hooks.
	 */
	public static function register_hooks() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_action( 'set_object_terms', array( __CLASS__, 'on_terms' ), 10, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ), 10, 1 );
		add_action( 'shutdown', array( __CLASS__, 'process_queue' ), 5 );
	}

	/**
	 * Post status change or update.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function on_transition( $new_status, $old_status, $post ) {
		if ( ! $post instanceof WP_Post || 'revision' === $post->post_type || 'nav_menu_item' === $post->post_type ) {
			return;
		}
		if ( 'publish' === $new_status || 'publish' === $old_status ) {
			self::touch( $post->ID );
		}
	}

	/**
	 * Terms of a post changed.
	 *
	 * @param int $object_id Object ID.
	 */
	public static function on_terms( $object_id ) {
		if ( 'publish' === get_post_status( $object_id ) ) {
			self::touch( (int) $object_id );
		}
	}

	/**
	 * Post deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete( $post_id ) {
		RelKit_Cache::clear( array_merge( array( (int) $post_id ), RelKit_Cache::listing( $post_id ) ) );
	}

	/**
	 * Clear lists that contain or concern a post now; refresh its neighbourhood at shutdown.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function touch( $post_id ) {
		$post_id = (int) $post_id;
		RelKit_Cache::clear( array_merge( array( $post_id ), RelKit_Cache::listing( $post_id ) ) );
		self::$queue[ $post_id ] = $post_id;
	}

	/**
	 * For each changed published post, clear the lists of the posts it now relates to,
	 * so new or re-tagged posts show up in older posts' lists.
	 */
	public static function process_queue() {
		if ( ! self::$queue ) {
			return;
		}
		$queue       = self::$queue;
		self::$queue = array();
		$size        = (int) apply_filters( 'relkit_neighbourhood_size', self::cache_size() * 3 );
		foreach ( $queue as $post_id ) {
			if ( 'publish' !== get_post_status( $post_id ) ) {
				continue;
			}
			$list  = self::compute( $post_id, array(), $size );
			$peers = wp_list_pluck( $list, 'ID' );
			if ( $peers ) {
				RelKit_Cache::clear( $peers );
			}
		}
	}

	/**
	 * Build lists for posts without one (Tools tab).
	 *
	 * @param int $batch Posts per run.
	 * @return int Number built.
	 */
	public static function build_batch( $batch = 50 ) {
		$types = wp_parse_list( (string) RelKit_Settings::get( 'include_post_type' ) );
		$types = array_values( array_intersect( $types ? $types : array_keys( RelKit_Settings::post_types() ), array_keys( RelKit_Settings::post_types() ) ) );
		$ids   = RelKit_Cache::uncached( $types, $batch );
		foreach ( $ids as $id ) {
			RelKit_Cache::set( $id, self::compute( $id, array(), self::cache_size() ) );
		}
		return count( $ids );
	}
}
